<?php

namespace Solspace\Freeform\Bundles\Form\Attributes;

use Solspace\Freeform\Bundles\Translations\TranslationProvider;
use Solspace\Freeform\Events\Forms\AttachFormAttributesEvent;
use Solspace\Freeform\Events\Forms\SetPropertiesEvent;
use Solspace\Freeform\Fields\Interfaces\FileUploadInterface;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Helpers\BannerColorHelper;

class FormAttributesBundle extends FeatureBundle
{
    public function __construct(
        private TranslationProvider $translationProvider,
        ?FreeformDispatcher $dispatcher = null,
    ) {
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(SetPropertiesEvent::class, [$this, 'separateAttributesFromProperties'])
        ;
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(AttachFormAttributesEvent::class, [$this, 'setConditionalAttributes'])
        ;
    }

    public function separateAttributesFromProperties(SetPropertiesEvent $event): void
    {
        $form = $event->getForm();
        $properties = $event->getProperties();

        if (!isset($properties['attributes'])) {
            return;
        }

        $attributes = $properties['attributes'];
        unset($properties['attributes']);

        $event->setProperties($properties);

        if (!\is_array($attributes)) {
            return;
        }

        $form->getAttributes()->merge($attributes);
        if (null === $form->getAttributes()->get('method')) {
            $form->getAttributes()->set('method', 'post');
        }
    }

    public function setConditionalAttributes(AttachFormAttributesEvent $event): void
    {
        $formService = Freeform::getInstance()->forms;

        $form = $event->getForm();
        $attributes = $form->getAttributes();

        $behaviorSettings = $form->getSettings()->getBehavior();

        $attributes->replace('data-freeform', true);
        $attributes->replace('data-disable-reset', $form->isAjaxResetDisabled());
        $attributes->replace('data-id', $form->getAnchor());
        $attributes->replace('data-handle', $form->getHandle());
        $attributes->replace('data-freeform-id-prefix', null === $form->getProperties()->get('fieldIdPrefix') ? $form->getFieldPrefix() : false);
        $attributes->replace('data-ajax', $form->isAjaxEnabled());
        if (!$form->isAjaxEnabled() && $form->hasErrors()) {
            $attributes->getErrors()->replace('data-freeform-error-banner', true);
        }
        $attributes->replace('data-processing-display', $behaviorSettings->processingDisplay);
        if (null === $attributes->get('method')) {
            $attributes->set('method', 'post');
        }

        foreach ($form->getLayout()->getFieldsWithRepeaterChildren() as $field) {
            if ($field instanceof FileUploadInterface) {
                $attributes->replace('enctype', 'multipart/form-data');

                break;
            }
        }

        $autoScroll = Freeform::getInstance()->settings->isAutoScrollToErrors();
        if ($autoScroll) {
            $attributes->replace('data-auto-scroll', $autoScroll);
        }

        if ($formService->shouldScrollToAnchor($form)) {
            $attributes->replace('data-scroll-to-anchor', true);
        }

        $attributes->replace('data-processing-text', $this->translationProvider->getTranslation(
            $form,
            'behavior',
            'processingText',
            $behaviorSettings->processingText,
        ));

        $attributes->replace('data-success-message', $form->getSuccessMessage());
        $attributes->replace('data-error-message', $form->getErrorMessage());
        if ($behaviorSettings->showErrorSummary) {
            $attributes->replace('data-error-summary-message', Freeform::t('Please correct the following fields:'));
        }

        if ($behaviorSettings->customMessageColors) {
            $dark = true === $attributes->getForm()->get('data-freeform-sample-dark');
            BannerColorHelper::apply($attributes->getSuccess(), $behaviorSettings->successColor, $dark, $behaviorSettings->bannerStyle);
            BannerColorHelper::apply($attributes->getErrors(), $behaviorSettings->errorColor, $dark, $behaviorSettings->bannerStyle);
            BannerColorHelper::applyFieldColors($attributes->getForm(), $behaviorSettings->errorColor, $dark);
        }

        // Pass the resolved template overrides to the AJAX renderer. Attributes
        // escapes the JSON when it is written to the form tag.
        foreach (['success' => 'getSuccess', 'error' => 'getErrors'] as $banner => $getter) {
            $bannerAttributes = $form->getAttributes()->{$getter}()->toHtmlTagArray();
            $attributes->replace(
                'data-'.$banner.'-banner-attributes',
                $bannerAttributes ? json_encode($bannerAttributes, \JSON_THROW_ON_ERROR) : false,
            );
        }
    }
}
