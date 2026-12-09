<?php

namespace Solspace\Freeform\Library\Cp;

use CraftCms\Cms\Cp\IconSets;
use CraftCms\Cms\Cp\IconSets\IconSet;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Services\FormIconService;

final class ControlPanelIconSet extends IconSet
{
    public const HANDLE = 'freeform-suggested';
    public const PICKER_SETS = [self::HANDLE, IconSets::FONT_AWESOME];

    private const LOGO = 'freeform-logo';
    private const SUGGESTIONS = [
        'clipboard-list', 'clipboard-check', 'file-pen', 'pen-to-square', 'list-check',
        'file-lines', 'rectangle-list', 'table-list', 'input-text', 'square-check',
    ];

    public function __construct(private readonly FormIconService $formIcons)
    {
        parent::__construct(self::HANDLE, Freeform::t('Suggested'));
    }

    public static function logoSvg(): string
    {
        return file_get_contents(\dirname(__DIR__, 2).'/icon-mask.svg') ?: '';
    }

    public static function normalizeSelection(string $value): string
    {
        $selection = IconSets::parse($value);
        if (self::HANDLE !== ($selection[0] ?? null)) {
            return $value;
        }

        $icon = $selection[1];
        if (self::LOGO === $icon) {
            return '';
        }

        return \in_array($icon, self::SUGGESTIONS, true) ? $icon : $value;
    }

    public function getIcons(): array
    {
        return [self::LOGO, ...self::SUGGESTIONS];
    }

    public function getKeywords(string $icon): array
    {
        return ['form', 'forms', 'field', 'fields', 'survey', 'questionnaire', Freeform::t('Form')];
    }

    public function getSvg(string $icon): ?string
    {
        if (self::LOGO === $icon) {
            return self::logoSvg();
        }

        return \in_array($icon, self::SUGGESTIONS, true) ? $this->formIcons->getSvg($icon) : null;
    }
}
