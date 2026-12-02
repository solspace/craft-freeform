<?php

namespace Solspace\Freeform\Bundles\Form\Context\Request;

use Faker\Factory;
use Faker\Generator;
use Solspace\Freeform\Bundles\Translations\TranslationProvider;
use Solspace\Freeform\Events\FormEventInterface;
use Solspace\Freeform\Events\Forms\BeforeHandleRequestEvent;
use Solspace\Freeform\Events\Forms\QuickLoadEvent;
use Solspace\Freeform\Events\Forms\RegisterContextEvent;
use Solspace\Freeform\Fields\BaseOptionsField;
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
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(RegisterContextEvent::class, [$this, 'handleDefaultValues'])
        ;
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(BeforeHandleRequestEvent::class, [$this, 'handleDefaultValues'])
        ;
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(QuickLoadEvent::class, [$this, 'handleDefaultValues'])
        ;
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

            if ($field instanceof BaseOptionsField && $field->isSampleDataEnabled()) {
                $this->optionSamples ??= new OptionSampleDataService();
                $field->setValue($this->optionSamples->getValue($field));

                continue;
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

            if (TwigHelper::isTwigValue($value) && preg_match('/\bfaker\.\b/', $value)) {
                $value = $this->getTwig()->render($value, ['faker' => $this->getFaker()]);
            }

            $field->setValue($value);
        }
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
