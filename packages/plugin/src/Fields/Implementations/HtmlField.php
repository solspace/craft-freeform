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

namespace Solspace\Freeform\Fields\Implementations;

use Solspace\Freeform\Attributes\Field\Type;
use Solspace\Freeform\Attributes\Property\DefaultValue;
use Solspace\Freeform\Attributes\Property\Flag;
use Solspace\Freeform\Attributes\Property\Input;
use Solspace\Freeform\Attributes\Property\Limitation;
use Solspace\Freeform\Attributes\Property\Lock;
use Solspace\Freeform\Attributes\Property\Translatable;
use Solspace\Freeform\Fields\AbstractField;
use Solspace\Freeform\Fields\Interfaces\InputOnlyInterface;
use Solspace\Freeform\Fields\Interfaces\NoEmailPresenceInterface;
use Solspace\Freeform\Fields\Interfaces\NoStorageInterface;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Helpers\IsolatedTwig;
use Solspace\Freeform\Library\Templates\BasicTwig;
use Solspace\Freeform\Library\Templates\FormTemplateTwig;
use Solspace\Freeform\Library\Templates\FormTwigScope;
use Twig\Error\Error as TwigError;
use Twig\Markup;

#[Type(
    name: 'HTML',
    typeShorthand: 'html',
    iconPath: __DIR__.'/Icons/html.svg',
    previewTemplatePath: __DIR__.'/PreviewTemplates/html.ejs',
)]
class HtmlField extends AbstractField implements InputOnlyInterface, NoStorageInterface, NoEmailPresenceInterface
{
    protected string $instructions = '';
    protected bool $required = false;

    #[Lock('twigInHtml')]
    #[Limitation('props.html', 'twig')]
    #[DefaultValue('props.html.twig')]
    #[Input\Boolean(
        label: 'Allow Twig',
        instructions: 'Used to enable Twig in HTML blocks',
    )]
    protected bool $twig = false;

    #[Translatable]
    #[Flag('twig-diagnostics:isolated')]
    #[Input\CodeEditor(
        label: 'HTML',
        instructions: 'The HTML content to be rendered',
    )]
    protected ?string $content = '';

    public function isTwig(): bool
    {
        return $this->twig;
    }

    public function getContent(): string
    {
        return $this->getTranslationTable()->get('content', $this->content ?? '');
    }

    public function getType(): string
    {
        return self::TYPE_HTML;
    }

    public function getReadableOutputValue(): Markup
    {
        return new Markup(BasicTwig::editorSource($this->getContent()), 'UTF-8');
    }

    public function getInputHtml(): string
    {
        $content = $this->getContent();

        if ($this->isTwig()) {
            if (\Craft::$app->request->getIsCpRequest()) {
                return BasicTwig::editorSource($content);
            }

            $settings = Freeform::getInstance()->settings->getSettingsModel()->defaults;
            if ($settings->twigInHtml) {
                $variables = [
                    'form' => $this->getForm(),
                    'fields' => $this->getForm()->getLayout()->getFields()->getStorableFields(),
                    'allFields' => $this->getForm()->getLayout()->getFields(),
                ];

                if ($this->getForm()->allowsLegacyTwig(FormTwigScope::HtmlBlocks) && !BasicTwig::isBasic($content)) {
                    return $settings->allowAdvancedHtmlBlockTwig
                        ? \Craft::$app->view->renderString($content, $variables)
                        : (new IsolatedTwig())->render($content, $variables);
                }

                $variables['fields'] = iterator_to_array($variables['fields']);
                $variables['allFields'] = iterator_to_array($variables['allFields']);

                try {
                    return FormTemplateTwig::render($content, $variables, escapeHtml: true);
                } catch (TwigError) {
                    return '';
                }
            }
        }

        return BasicTwig::editorSource($content);
    }

    public function includeInGqlSchema(): bool
    {
        return false;
    }
}
