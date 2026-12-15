<?php

namespace Solspace\Freeform\Bundles\Backup\Import;

final class TemplatePath
{
    public static function resolve(string $directory, string $name): string
    {
        $root = realpath($directory);
        if (false === $root || !is_dir($root)) {
            throw new \RuntimeException('The template directory does not exist.');
        }

        if (!preg_match('/\.(twig|html)$/iD', $name) || strpbrk($name, "\\:\0") !== false) {
            throw new \RuntimeException('Invalid backup template filename.');
        }

        $path = $root;
        foreach (explode('/', $name) as $part) {
            if (\in_array($part, ['', '.', '..'], true)) {
                throw new \RuntimeException('Invalid backup template filename.');
            }

            $path .= \DIRECTORY_SEPARATOR.$part;
            if (is_link($path)) {
                throw new \RuntimeException('Backup template paths must not traverse symbolic links.');
            }
        }

        return $path;
    }
}
