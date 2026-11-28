<?php

namespace Solspace\Freeform\Native;

use CraftCms\Cms\Element\Element;
use Solspace\Freeform\Freeform;

final class SubmissionElement extends Element
{
    public static function displayName(): string
    {
        return Freeform::t('Submission');
    }
}
