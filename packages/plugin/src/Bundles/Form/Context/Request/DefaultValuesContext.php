<?php

namespace Solspace\Freeform\Bundles\Form\Context\Request;

use Faker\Factory;
use Faker\Generator;
use Solspace\Freeform\Bundles\Translations\TranslationProvider;
use Solspace\Freeform\Events\Fields\ResolveDefaultValueEvent;
use Solspace\Freeform\Events\FormEventInterface;
use Solspace\Freeform\Events\Forms\BeforeHandleRequestEvent;
use Solspace\Freeform\Events\Forms\QuickLoadEvent;
use Solspace\Freeform\Events\Forms\RegisterContextEvent;
use Solspace\Freeform\Fields\BaseOptionsField;
use Solspace\Freeform\Fields\FieldInterface;
use Solspace\Freeform\Fields\Implementations\CheckboxField;
use Solspace\Freeform\Fields\Interfaces\DefaultValueInterface;
use Solspace\Freeform\Fields\Interfaces\GeneratedOptionsInterface;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Helpers\IsolatedTwig;
use Solspace\Freeform\Library\Helpers\TwigHelper;
use Solspace\Freeform\Services\OptionSampleDataService;

class DefaultValuesContext
{
    private ?OptionSampleDataService $optionSamples = null;

    public function __construct(
        private TranslationProvider $translationProvider,
        ?FreeformDispatcher $dispatcher = null,
    ) {
        $dispatcher ??= app(FreeformDispatcher::class);
        $dispatcher->listen(RegisterContextEvent::class, [$this, 'handleDefaultValues']);
        $dispatcher->listen(BeforeHandleRequestEvent::class, [$this, 'handleDefaultValues']);
        $dispatcher->listen(QuickLoadEvent::class, [$this, 'handleDefaultValues']);
        $dispatcher->listen(ResolveDefaultValueEvent::class, [$this, 'handleFieldDefaultValue']);
    }

    public function handleDefaultValues(FormEventInterface $event): void
    {
        $form = $event->getForm();
        if ($form->isGraphQLPosted() || $form->isHeadlessPosted()) {
            return;
        }

        $fields = $form->getLayout()->getFields(DefaultValueInterface::class);
        foreach ($fields as $field) {
            if ($field instanceof CheckboxField) {
                continue;
            }

            $field->setValue($this->resolveDefaultValue($field));
        }
    }

    public function handleFieldDefaultValue(ResolveDefaultValueEvent $event): void
    {
        $field = $event->getField();
        if ($field instanceof DefaultValueInterface && !$field instanceof CheckboxField) {
            $event->setValue($this->resolveDefaultValue($field));
        }
    }

    private function resolveDefaultValue(DefaultValueInterface&FieldInterface $field): mixed
    {
        if ($field instanceof BaseOptionsField && $field->isSampleDataEnabled()) {
            $this->optionSamples ??= new OptionSampleDataService();

            return $this->optionSamples->getValue($field);
        }

        $value = null;
        if ($field instanceof GeneratedOptionsInterface) {
            $namespace = $this
                ->translationProvider
                ->getTranslation(
                    $field,
                    $field->getUid(),
                    'optionConfiguration',
                    null,
                )
            ;

            $value = $namespace->defaultValue ?? null;
        }

        if (null === $value) {
            $value = $this
                ->translationProvider
                ->getTranslation(
                    $field,
                    $field->getUid(),
                    'defaultValue',
                    $field->getDefaultValue(),
                )
            ;
        }

        if (TwigHelper::isFakerValue($value)) {
            $value = $this->getTwig()->render($value, ['faker' => $this->getFaker()]);
        }

        return $value;
    }

    private function getTwig(): IsolatedTwig
    {
        static $instance;
        if (null === $instance) {
            $instance = new IsolatedTwig();
        }

        return $instance;
    }

    private function getFaker(): Generator
    {
        static $instance;
        if (null === $instance) {
            $instance = Factory::create(app()->getLocale());
        }

        return $instance;
    }
}
