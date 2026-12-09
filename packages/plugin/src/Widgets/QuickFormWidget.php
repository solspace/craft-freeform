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

namespace Solspace\Freeform\Widgets;

use CraftCms\Cms\Support\Url;
use CraftCms\Cms\Ui\Controls\Choice;
use CraftCms\Cms\Ui\Controls\Text;
use CraftCms\Cms\Ui\Nodes\Field;
use CraftCms\Cms\Ui\Ui;
use CraftCms\Cms\Ui\UiContext;
use Solspace\Freeform\Form\Settings\Implementations\BehaviorSettings;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Resources\SoftAssetRegistrar;
use Solspace\Freeform\Library\Resources\Widgets\QuickFormLegacyAsset;

use function CraftCms\Cms\t;
use function CraftCms\Cms\template;

class QuickFormWidget extends AbstractWidget implements ExtraWidgetInterface
{
    public ?string $title = null;

    public ?int $formId = null;

    public ?string $successMessage = null;

    public function __construct(array|object $config = [])
    {
        parent::__construct($config);

        $this->title ??= self::displayName();
    }

    #[\Override]
    public static function displayName(): string
    {
        return Freeform::getInstance()->name.' '.Freeform::t('Quick Form');
    }

    #[\Override]
    public static function icon(): string
    {
        return Freeform::getInstance()->getControlPanelIcon();
    }

    #[\Override]
    public function getRules(): array
    {
        return [
            'formId' => ['required', 'integer'],
        ];
    }

    #[\Override]
    public function settingsUi(UiContext $context = new UiContext()): Ui
    {
        $forms = Freeform::getInstance()->forms->getAllFormNames(orderByName: true);
        $options = [];
        foreach ($forms as $id => $name) {
            $options[] = ['label' => (string) $name, 'value' => $id];
        }

        return Ui::make([
            Field::make(t('Title'))
                ->instructions(Freeform::t('Enter a custom widget title, or leave blank to use default.'))
                ->control(Text::make('title')->value($this->title)),
            Field::make(Freeform::t('Success Message'))
                ->instructions(Freeform::t('Customize the message to be displayed to the user when the form has been successfully submitted.'))
                ->control(Text::make('successMessage')->value($this->successMessage)->placeholder(Freeform::t('Form submitted successfully!'))),
            Field::make(Freeform::t('Form'))
                ->instructions(Freeform::t('Select the form to be displayed.'))
                ->required()
                ->control(Choice::make('formId')->value($this->formId)->options($options)->withoutPlaceholder()),
        ]);
    }

    protected function renderBodyHtml(): string
    {
        $freeform = Freeform::getInstance();
        if (!$freeform->isPro()) {
            return Freeform::t(
                "Requires <a href='{link}'>Pro</a> edition",
                ['link' => Url::cpUrl('plugin-store/freeform')]
            );
        }

        $form = $this->formId ? $freeform->forms->getFormById($this->formId, uniqueId: 'quick-form-widget-'.$this->id) : null;

        if ($form) {
            $form->getAttributes()->getForm()
                ->set('data-freeform-signature-responsive', true)
                ->set('data-freeform-signature-max-scale', 1)
            ;
            // Keep dashboard submissions and their success state inside the widget.
            $behavior = $form->getSettings()->getBehavior();
            $behavior->ajax = true;
            $behavior->successBehavior = BehaviorSettings::SUCCESS_BEHAVIOR_RELOAD;
            if ($this->successMessage) {
                $behavior->successMessage = Freeform::t($this->successMessage);
            }
        }

        SoftAssetRegistrar::register(QuickFormLegacyAsset::class);
        // CP loads all locale translations via window.Craft.translations (registerTranslations no-op).

        return template(
            'freeform/_widgets/quick-form/body',
            [
                'form' => $form,
                'widgetId' => $this->id,
            ]
        );
    }
}
