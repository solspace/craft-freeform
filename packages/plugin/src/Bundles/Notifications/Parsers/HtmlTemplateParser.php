<?php

namespace Solspace\Freeform\Bundles\Notifications\Parsers;

use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Freeform;

class HtmlTemplateParser
{
    public function fromTwig(string $template, ?Form $form = null): string
    {
        $parsedTemplate = $template;

        $replacements = $this->getReplacementTable();

        foreach ($replacements as $replacement) {
            foreach ($replacement['items'] as $item) {
                $token = $item['token'] ?? null;
                $name = $item['name'] ?? null;

                if (!$token || !$name) {
                    continue;
                }

                $legacyToken = str_starts_with($token, 'notification.')
                    ? 'loops.'.substr($token, \strlen('notification.'))
                    : null;

                // Replace {{ token }} with a non-editable <span> token
                $parsedTemplate = preg_replace_callback(
                    '/{{\s*([^}]+)\s*}}/',
                    static function ($matches) use ($name, $token, $legacyToken) {
                        $match = trim($matches[1]);
                        if ($match === $token || $match === $legacyToken) {
                            return \sprintf(
                                '<span contenteditable="false" data-freeform-token="%s">%s</span>',
                                $match,
                                htmlspecialchars(Freeform::t($name), \ENT_NOQUOTES | \ENT_SUBSTITUTE, 'UTF-8'),
                            );
                        }

                        return $matches[0];
                    },
                    $parsedTemplate,
                );
            }
        }

        if (null === $form) {
            return $parsedTemplate;
        }

        // Replace Field tokens: {{ fieldUids['..'] }}
        return preg_replace_callback(
            '/{{\s*fieldUids\[\'([^]\']+)\'\]\s*}}/',
            static function ($matches) use ($form) {
                $fieldUid = trim($matches[1]);
                $fieldLabel = $form->get($fieldUid)?->getLabel() ?? $fieldUid;

                return \sprintf(
                    '<span contenteditable="false" data-freeform-token="fieldUids[\'%s\']">%s</span>',
                    htmlspecialchars($fieldUid, \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8'),
                    htmlspecialchars($fieldLabel, \ENT_NOQUOTES | \ENT_SUBSTITUTE, 'UTF-8'),
                );
            },
            $parsedTemplate,
        );
    }

    public function toTwig(string $template): string
    {
        // Convert any <span.. data-freeform-token="..">..</span> back into {{ token }}
        // - contenteditable="false" may or may not be present
        // - attribute order may vary
        // - inner HTML may include newlines
        return preg_replace_callback(
            '/<span\b[^>]*\bdata-freeform-token="([^"]+)"[^>]*>.*?<\/span>/s',
            static fn ($matches) => \sprintf('{{ %s }}', $matches[1]),
            $template
        );
    }

    private function getReplacementTable(): array
    {
        // Load the map.table.php file and return the array
        $filePath = __DIR__.'/suggestions.table.php';
        if (!file_exists($filePath)) {
            return [];
        }

        $map = include $filePath;
        if (!\is_array($map)) {
            return [];
        }

        return $map;
    }
}
