<?php

namespace Solspace\Freeform\Bundles\Backup\Import;

use CraftCms\Cms\Support\Facades\Path;
use CraftCms\Cms\Support\File;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File as IlluminateFile;
use Solspace\Freeform\Library\Helpers\CryptoHelper;

/**
 * Keeps uploads available between requests. Multi-instance hosts must use a shared Craft cache.
 */
class ImportFileStorage
{
    private const CACHE_PREFIX = 'freeform-import-file-';
    private const CACHE_DURATION = 3600;
    private const CHUNK_SIZE = 524288;
    private const MAX_ENTRIES = 10_000;
    private const MAX_EXPANDED_SIZE = 1_000_000_000;

    public function store(string $token, string $file, ?string $password = null): void
    {
        $zip = $this->openArchive($file);

        try {
            $this->getExpandedSize($zip);
        } finally {
            $zip->close();
        }

        $handle = fopen($file, 'r');
        if (false === $handle) {
            throw new \RuntimeException('Could not read the uploaded import file.');
        }

        $key = self::CACHE_PREFIX.$token;
        $chunks = 0;

        try {
            while (!feof($handle)) {
                $chunk = fread($handle, self::CHUNK_SIZE);
                if (false === $chunk) {
                    throw new \RuntimeException('Could not read the uploaded import file.');
                }

                if ('' === $chunk) {
                    break;
                }

                if (!Cache::put($key.'-'.$chunks, $chunk, self::CACHE_DURATION)) {
                    throw new \RuntimeException('Could not store the import file in the Craft cache.');
                }

                ++$chunks;
            }

            if (!Cache::put($key, [
                'chunks' => $chunks,
                'password' => $password,
                'hash' => hash_file('sha256', $file),
            ], self::CACHE_DURATION)) {
                throw new \RuntimeException('Could not store the import file in the Craft cache.');
            }
        } catch (\Throwable $e) {
            for ($index = 0; $index < $chunks; ++$index) {
                Cache::forget($key.'-'.$index);
            }

            throw $e;
        } finally {
            fclose($handle);
        }
    }

    public function restore(string $token): string
    {
        $key = self::CACHE_PREFIX.$token;
        $metadata = Cache::get($key, false);
        if (!\is_array($metadata)) {
            throw new \RuntimeException('Import file is missing or expired. Please upload it again.');
        }

        // Each request gets its own working directory, even on the same PHP instance.
        $path = Path::temp().'/freeform-import-'.CryptoHelper::getUniqueToken(24);
        File::makeDirectory($path, 0700);
        $archive = $path.'.zip';

        try {
            $handle = fopen($archive, 'w');
            if (false === $handle) {
                throw new \RuntimeException('Could not create the import working file.');
            }

            try {
                for ($index = 0; $index < $metadata['chunks']; ++$index) {
                    $chunk = Cache::get($key.'-'.$index, false);
                    if (!\is_string($chunk)) {
                        throw new \RuntimeException('Import file is incomplete or expired. Please upload it again.');
                    }

                    if (fwrite($handle, $chunk) !== \strlen($chunk)) {
                        throw new \RuntimeException('Could not write the import working file.');
                    }
                }
            } finally {
                fclose($handle);
            }

            if (hash_file('sha256', $archive) !== $metadata['hash']) {
                throw new \RuntimeException('Import file is incomplete or corrupted. Please upload it again.');
            }

            $zip = $this->openArchive($archive);

            try {
                if ($metadata['password']) {
                    $zip->setPassword($metadata['password']);
                }

                $expandedSize = $this->getExpandedSize($zip);
                $freeSpace = @disk_free_space($path);
                if (false !== $freeSpace && $expandedSize > $freeSpace) {
                    throw new \RuntimeException('There is not enough temporary disk space to unpack this backup.');
                }

                $this->extractArchive($zip, $path);
            } finally {
                $zip->close();
            }

            return $path;
        } catch (\Throwable $e) {
            IlluminateFile::deleteDirectory($path);

            throw $e;
        } finally {
            if (is_file($archive)) {
                unlink($archive);
            }
        }
    }

    public function delete(string $token): void
    {
        $key = self::CACHE_PREFIX.$token;
        $metadata = Cache::get($key, false);

        if (\is_array($metadata)) {
            for ($index = 0; $index < $metadata['chunks']; ++$index) {
                Cache::forget($key.'-'.$index);
            }
        }

        Cache::forget($key);
    }

    private function openArchive(string $file): \ZipArchive
    {
        $zip = new \ZipArchive();
        if (true !== $zip->open($file, \ZipArchive::RDONLY)) {
            throw new \RuntimeException('Failed to open ZIP file.');
        }

        return $zip;
    }

    private function getExpandedSize(\ZipArchive $zip): int
    {
        if ($zip->numFiles > self::MAX_ENTRIES) {
            throw new \RuntimeException('This backup exceeds the limit of 10,000 ZIP entries. Export fewer forms or templates and try again.');
        }

        $total = 0;
        for ($index = 0; $index < $zip->numFiles; ++$index) {
            $size = $zip->statIndex($index)['size'] ?? null;
            if (!\is_int($size) || $size < 0) {
                throw new \RuntimeException('Failed to read the expanded size of a ZIP entry.');
            }
            if ($size > self::MAX_EXPANDED_SIZE - $total) {
                throw new \RuntimeException('This backup exceeds the 1 GB unpacked size limit. Export fewer forms or submissions and try again.');
            }
            $total += $size;
        }

        return $total;
    }

    private function extractArchive(\ZipArchive $zip, string $path): void
    {
        for ($index = 0; $index < $zip->numFiles; ++$index) {
            $entry = $zip->statIndex($index);
            $name = $entry['name'];
            if ('' === $name || str_starts_with($name, '/') || false !== strpbrk($name, "\\:\0") || preg_match('~(?:^|/)\.\.[ ]*(?:/|$)~D', $name)) {
                throw new \RuntimeException('The ZIP file contains an invalid entry path.', 403);
            }

            $destination = $path.'/'.$name;
            $isDirectory = str_ends_with($name, '/');
            if (!File::makeDirectory($isDirectory ? $destination : \dirname($destination), 0700)) {
                throw new \RuntimeException('Could not create the import working directory.');
            }
            if ($isDirectory) {
                continue;
            }

            $this->extractFile($zip, $index, $destination, $entry['size']);
        }
    }

    private function extractFile(\ZipArchive $zip, int $index, string $destination, int $size): void
    {
        $input = @$zip->getStreamIndex($index);
        if (false === $input) {
            throw new \RuntimeException('Failed to extract ZIP file: '.$zip->getStatusString(), 403);
        }

        try {
            $output = @fopen($destination, 'w');
            if (false === $output) {
                throw new \RuntimeException('Could not create the extracted import file.');
            }

            try {
                // Preflight verifies the sum. Copy at most the checked size of each entry.
                if ($size !== @stream_copy_to_stream($input, $output, $size) || '' !== @fread($input, 1)) {
                    throw new \RuntimeException('Failed to extract ZIP file. The archive is incomplete or corrupted.', 403);
                }
            } finally {
                fclose($output);
            }
        } finally {
            fclose($input);
        }
    }
}
