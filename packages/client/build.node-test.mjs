import assert from "node:assert/strict";
import { execFileSync } from "node:child_process";
import {
  mkdir,
  mkdtemp,
  readdir,
  readFile,
  rm,
  stat,
  utimes,
  writeFile,
} from "node:fs/promises";
import os from "node:os";
import path from "node:path";
import { test } from "node:test";
import { setImmediate } from "node:timers/promises";
import {
  buildClient,
  pruneClientAssets,
  publishClientBuild,
} from "./build.mjs";

async function fixture(t) {
  const root = await mkdtemp(path.join(os.tmpdir(), "freeform-client-build-"));
  t.after(() => rm(root, { recursive: true, force: true }));
  const live = path.join(root, "live");
  await writeBuild(live, "old");
  return { root, live };
}

async function writeBuild(directory, version) {
  await mkdir(path.join(directory, "assets"), { recursive: true });
  await writeFile(
    path.join(directory, `assets/${version}.js`),
    `export default '${version}';`,
  );
  await writeFile(
    path.join(directory, `assets/${version}.css`),
    `.${version}{color:red}`,
  );
  await writeFile(
    path.join(directory, `assets/lazy-${version}.js`),
    `export default '${version} lazy';`,
  );
  const manifest = {
    "src/index.tsx": {
      file: `assets/${version}.js`,
      css: [`assets/${version}.css`],
      dynamicImports: ["src/lazy.tsx"],
    },
    "src/lazy.tsx": { file: `assets/lazy-${version}.js` },
  };
  await writeFile(
    path.join(directory, "manifest.json"),
    JSON.stringify(manifest),
  );
  return manifest;
}

async function assertUsable(directory) {
  const manifest = JSON.parse(
    await readFile(path.join(directory, "manifest.json")),
  );
  for (const chunk of Object.values(manifest)) {
    for (const file of [chunk.file, ...(chunk.css ?? [])]) {
      assert.ok((await readFile(path.join(directory, file))).length);
    }
  }
  return manifest;
}

test("live assets stay usable throughout publication, including old lazy chunks", async (t) => {
  const { root, live } = await fixture(t);
  const staged = path.join(root, "staged");
  const next = await writeBuild(staged, "new");
  let finished = false;
  const publishing = publishClientBuild(staged, live).finally(() => {
    finished = true;
  });
  while (!finished) {
    await assertUsable(live);
    await setImmediate();
  }
  await publishing;
  assert.deepEqual(await assertUsable(live), next);
  assert.equal(
    await readFile(path.join(live, "assets/lazy-old.js"), "utf8"),
    "export default 'old lazy';",
  );
  assert.deepEqual((await readdir(live)).sort(), ["assets", "manifest.json"]);
});

test("failed builds preserve the served build and clean their staging directory", async (t) => {
  const { live } = await fixture(t);
  const before = await assertUsable(live);
  let staging;
  await assert.rejects(
    buildClient(
      [],
      async (directory) => {
        staging = directory;
        await writeFile(path.join(directory, "partial.js"), "incomplete");
        assert.deepEqual(await assertUsable(live), before);
        throw new Error("compilation failed");
      },
      live,
    ),
    /compilation failed/,
  );
  assert.deepEqual(await assertUsable(live), before);
  await assert.rejects(readdir(staging), { code: "ENOENT" });
});

for (const invalid of [
  "missing-file",
  "missing-import",
  "missing-entry",
  "traversal",
]) {
  test(`invalid builds never replace the live manifest: ${invalid}`, async (t) => {
    const { root, live } = await fixture(t);
    const before = await assertUsable(live);
    const staged = path.join(root, "staged");
    const manifest = await writeBuild(staged, "new");
    if (invalid === "missing-file")
      await rm(path.join(staged, "assets/lazy-new.js"));
    if (invalid === "missing-import")
      manifest["src/index.tsx"].imports = ["missing"];
    if (invalid === "missing-entry") delete manifest["src/index.tsx"];
    if (invalid === "traversal")
      manifest["src/index.tsx"].file = "../outside.js";
    await writeFile(
      path.join(staged, "manifest.json"),
      JSON.stringify(manifest),
    );
    await assert.rejects(publishClientBuild(staged, live));
    assert.deepEqual(await assertUsable(live), before);
    assert.deepEqual((await readdir(path.join(live, "assets"))).sort(), [
      "lazy-old.js",
      "old.css",
      "old.js",
    ]);
  });
}

test("a publication error leaves the previous manifest and chunks usable", async (t) => {
  const { root, live } = await fixture(t);
  const before = await assertUsable(live);
  const staged = path.join(root, "staged");
  await writeBuild(staged, "new");
  await mkdir(path.join(live, "assets/new.js"));
  await assert.rejects(publishClientBuild(staged, live));
  assert.deepEqual(await assertUsable(live), before);
});

test("concurrent builds publish complete manifests without removing either build's chunks", async (t) => {
  const { root, live } = await fixture(t);
  const a = path.join(root, "a");
  const b = path.join(root, "b");
  await writeBuild(a, "a");
  await writeBuild(b, "b");
  await Promise.all([publishClientBuild(a, live), publishClientBuild(b, live)]);
  await assertUsable(live);
  for (const version of ["old", "a", "b"]) {
    assert.ok(
      (await readFile(path.join(live, `assets/lazy-${version}.js`))).length,
    );
  }
});

test("prunes old untracked chunks while preserving active, previous, and tracked assets", async (t) => {
  const { root, live } = await fixture(t);
  const previous = await writeBuild(live, "old-12345678");
  const current = await writeBuild(live, "new-12345678");
  execFileSync("git", ["init", "-q"], { cwd: root });
  const stamp = new Date(Date.now() - 60 * 60 * 1000);
  const writeAsset = async (file, time) => {
    const target = path.join(live, "assets", file);
    await writeFile(target, "content");
    await utimes(target, time, time);
    return target;
  };
  const stale = await writeAsset("stale-12345678.js", stamp);
  const tracked = await writeAsset("tracked-12345678.css", stamp);
  const recent = await writeAsset("recent-12345678.js", new Date());
  const custom = await writeAsset("custom.js", stamp);
  execFileSync("git", ["add", "--", tracked], { cwd: root });
  const activeFiles = [...Object.values(current), ...Object.values(previous)]
    .flatMap((chunk) => [chunk.file, ...(chunk.css ?? [])])
    .map((file) => path.join(live, file));
  for (const file of activeFiles) await utimes(file, stamp, stamp);

  const now = Date.now();
  await pruneClientAssets(live, previous, now);

  await assert.rejects(readFile(stale), { code: "ENOENT" });
  for (const file of [...activeFiles, tracked, recent, custom]) {
    assert.ok((await readFile(file)).length, file);
  }
  const retired = path.join(live, previous["src/index.tsx"].file);
  assert.ok((await stat(retired)).mtimeMs >= now - 1000);
});
