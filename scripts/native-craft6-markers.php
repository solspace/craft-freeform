#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Counts Yii2 / craft\* / Craft::$app markers in Freeform production PHP.
 *
 * Usage:
 *   php scripts/native-craft6-markers.php
 *   php scripts/native-craft6-markers.php --json
 *   php scripts/native-craft6-markers.php --fail-on-adapter-require
 *
 * Exit 0 always unless --fail-on-adapter-require and composer.json still requires yii2-adapter.
 */

$root = dirname(__DIR__);
$src = $root.'/packages/plugin/src';
$json = in_array('--json', $argv, true);
$failOnAdapter = in_array('--fail-on-adapter-require', $argv, true);

$excludeDirNames = [
    'Tests' => true,
    'Resources' => true,
];

$markers = [
    'Craft::$app' => 'Craft::\$app',
    'use yii\\' => 'use\s+yii\\\\',
    'use craft\\' => 'use\s+craft\\\\',
    'use CraftCms\\' => 'use\s+CraftCms\\\\',
    'Yii::' => '(?<![\\\\A-Za-z0-9_])Yii::',
    'extends ActiveRecord' => 'extends\s+\\\\?craft\\\\db\\\\ActiveRecord|extends\s+ActiveRecord',
    'extends craft\\web\\Controller' => 'extends\s+\\\\?craft\\\\web\\\\Controller',
    'extends craft\\base\\Element' => 'extends\s+\\\\?craft\\\\base\\\\Element',
    'yii\\base\\Event' => 'yii\\\\base\\\\Event',
];

$counts = array_fill_keys(array_keys($markers), 0);
$filesWithAnyLegacy = 0;
$fileCount = 0;

$iterator = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($src, FilesystemIterator::SKIP_DOTS)
);

foreach ($iterator as $file) {
    /** @var SplFileInfo $file */
    if (!$file->isFile() || $file->getExtension() !== 'php') {
        continue;
    }

    $path = $file->getPathname();
    $rel = substr($path, strlen($src) + 1);
    $parts = explode(DIRECTORY_SEPARATOR, $rel);
    if (isset($excludeDirNames[$parts[0]])) {
        continue;
    }

    ++$fileCount;
    $contents = file_get_contents($path);
    if ($contents === false) {
        continue;
    }

    $hitLegacy = false;
    foreach ($markers as $label => $pattern) {
        $n = preg_match_all('/'.$pattern.'/', $contents);
        if ($n) {
            $counts[$label] += $n;
            if (!str_starts_with($label, 'use CraftCms')) {
                $hitLegacy = true;
            }
        }
    }
    if ($hitLegacy) {
        ++$filesWithAnyLegacy;
    }
}

$composer = json_decode((string) file_get_contents($root.'/composer.json'), true, 512, JSON_THROW_ON_ERROR);
$requiresAdapter = isset($composer['require']['craftcms/yii2-adapter']);

$report = [
    'scannedPhpFiles' => $fileCount,
    'filesWithLegacyMarkers' => $filesWithAnyLegacy,
    'counts' => $counts,
    'composerRequiresYii2Adapter' => $requiresAdapter,
];

if ($json) {
    echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n";
} else {
    echo "Freeform native Craft 6 markers\n";
    echo "Scanned PHP files (excl. Tests/Resources): {$fileCount}\n";
    echo "Files with at least one legacy marker: {$filesWithAnyLegacy}\n";
    echo "composer.json requires craftcms/yii2-adapter: ".($requiresAdapter ? 'yes' : 'no')."\n\n";
    foreach ($counts as $label => $n) {
        printf("  %-32s %d\n", $label, $n);
    }
    echo "\nGoal: legacy counts → 0 and composerRequiresYii2Adapter → false (NATIVE-CRAFT-6.md Phase 7).\n";
}

if ($failOnAdapter && $requiresAdapter) {
    fwrite(STDERR, "Still requires craftcms/yii2-adapter (expected until Phase 7).\n");
    exit(1);
}

exit(0);
