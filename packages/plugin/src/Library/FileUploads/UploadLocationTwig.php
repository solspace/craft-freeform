<?php

namespace Solspace\Freeform\Library\FileUploads;

use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Library\Templates\BasicTwig;
use Solspace\Freeform\Library\Templates\FormTemplateTwig;

use function CraftCms\Cms\renderString;

final class UploadLocationTwig
{
    public const SETTING = 'allowAdvancedUploadLocationTwig';

    public static function render(string $source, Form $form, bool $advanced): string
    {
        if ($advanced && !BasicTwig::isBasic($source)) {
            return renderString($source, ['form' => $form]);
        }

        $userId = craftAuth()->id();

        return FormTemplateTwig::render($source, [
            'form' => $form,
            'currentUser' => $userId ? ['id' => $userId] : null,
        ], strictVariables: true);
    }
}
