<?php

namespace Solspace\Freeform\Library\Templates;

use craft\helpers\App;
use Solspace\Freeform\Freeform;
use Symfony\Component\Finder\Finder;

class NotificationTemplateConfiguration
{
    private ?array $config = null;

    public function resolveSenderReference(string $field, string $reference, ?string $systemValue): ?string
    {
        $settings = Freeform::getInstance()->settings->getSettingsModel();
        $configuredDefault = 'fromEmail' === $field ? $settings->defaultFromEmail : $settings->defaultFromName;
        if ($reference === $configuredDefault || $reference === $systemValue) {
            return trim((string) App::parseEnv($reference));
        }

        $aliases = $this->getConfig()['senderAliases'] ?? [];
        $value = $aliases[$reference] ?? null;
        if (\in_array($reference, array_filter($aliases, 'is_int', \ARRAY_FILTER_USE_KEY), true)) {
            $value = $reference;
        }

        return \is_string($value) ? trim((string) App::parseEnv($value)) : null;
    }

    public function getLayouts(): array
    {
        $layouts = $this->loadLayoutDirectories();
        foreach ($this->getConfig()['layouts'] ?? [] as $name => $filename) {
            $root = null;
            if (\is_int($name) && \is_string($filename)) {
                $name = $filename;
                $root = realpath(\Craft::$app->getPath()->getSiteTemplatesPath());
                if (false === $root) {
                    continue;
                }
                $root = rtrim($root, \DIRECTORY_SEPARATOR).\DIRECTORY_SEPARATOR;
                $filename = $root.$name;
                if (!str_ends_with($filename, '.twig')) {
                    $filename .= '.twig';
                }
            }

            $path = \is_string($filename) ? realpath($filename) : false;
            if (false === $path || (null !== $root && !str_starts_with($path, $root)) || !is_file($path) || !is_readable($path)) {
                continue;
            }

            $source = file_get_contents($path);
            if (false !== $source) {
                $layouts[$name] = $source;
            }
        }

        return $layouts;
    }

    private function loadLayoutDirectories(): array
    {
        $directories = $this->getConfig()['layoutDirectories'] ?? [];
        if (!$directories) {
            return [];
        }
        $sitePath = realpath(\Craft::$app->getPath()->getSiteTemplatesPath());
        if (false === $sitePath) {
            return [];
        }
        $root = rtrim($sitePath, \DIRECTORY_SEPARATOR).\DIRECTORY_SEPARATOR;

        $layouts = [];
        foreach ($directories as $directory) {
            $relative = \is_string($directory) ? trim($directory, '/\\') : '';
            $path = realpath($root.$relative);
            if (false === $path || $sitePath === $path || !str_starts_with($path, $root) || !is_dir($path) || !is_readable($path)) {
                continue;
            }
            $prefix = $path.\DIRECTORY_SEPARATOR;
            $files = (new Finder())->files()->name('*.twig')->ignoreUnreadableDirs()->in($path);
            foreach ($files as $file) {
                $filePath = $file->getRealPath();
                if (false === $filePath || !str_starts_with($filePath, $prefix) || !is_readable($filePath)) {
                    continue;
                }

                $source = file_get_contents($filePath);
                if (false !== $source) {
                    $name = str_replace('\\', '/', $relative.'/'.$file->getRelativePathname());
                    $layouts[$name] = $source;
                    $layouts[substr($name, 0, -5)] = $source;
                }
            }
        }

        return $layouts;
    }

    private function getConfig(): array
    {
        if (null === $this->config) {
            $config = \Craft::$app->getConfig()->getConfigFromFile('freeform');
            $settings = \is_array($config) ? ($config['notificationTemplates'] ?? null) : null;
            $this->config = \is_array($settings) ? $settings : [];
        }

        return $this->config;
    }
}
