<?php

/**
 * Freeform for Craft CMS.
 *
 * @author        Solspace, Inc.
 * @copyright     Copyright (c) 2008-2026, Solspace, Inc.
 *
 * @see           https://docs.solspace.com/craft/freeform
 *
 * @license       https://docs.solspace.com/license-agreement
 */

namespace Solspace\Freeform\Variables;

use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Fields\FieldInterface;
use Solspace\Freeform\Freeform;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Twig\Markup;

class FreeformSubmissionsVariable
{
    public function sanitizeCheckboxLabel(string $label): Markup
    {
        $config = new HtmlSanitizerConfig()
            ->allowElement('a', ['href', 'title', 'target', 'rel'])
            ->allowRelativeLinks()
            ->forceAttribute('a', 'rel', 'noopener noreferrer')
        ;
        foreach (['strong', 'b', 'em', 'i', 'u', 's', 'del', 'br', 'code', 'span'] as $element) {
            $config = $config->allowElement($element);
        }

        return new Markup((new HtmlSanitizer($config))->sanitize($label), 'UTF-8');
    }

    public function renderSubmissionField(FieldInterface $field, Submission $submission): Markup
    {
        return Freeform::getInstance()
            ->submissions
            ->renderSubmissionField($field, $submission)
        ;
    }
}
