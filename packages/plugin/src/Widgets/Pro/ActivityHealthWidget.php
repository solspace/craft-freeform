<?php

namespace Solspace\Freeform\Widgets\Pro;

use CraftCms\Cms\Ui\Controls\Lightswitch;
use CraftCms\Cms\Ui\Controls\Number;
use CraftCms\Cms\Ui\Controls\Text;
use CraftCms\Cms\Ui\Nodes\Field;
use CraftCms\Cms\Ui\Ui;
use CraftCms\Cms\Ui\UiContext;
use Illuminate\Validation\Validator;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Activity\ActivityPolicy;
use Solspace\Freeform\Library\Resources\SoftAssetRegistrar;
use Solspace\Freeform\Library\Resources\Widgets\ActivityHealthLegacyAsset;
use Solspace\Freeform\Services\ActivityHealthService;
use Solspace\Freeform\Widgets\AbstractWidget;
use Solspace\Freeform\Widgets\ExtraWidgetInterface;
use Solspace\Freeform\Widgets\FormDashboardOnlyWidgetInterface;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

use function CraftCms\Cms\t;
use function CraftCms\Cms\template;

class ActivityHealthWidget extends AbstractWidget implements ExtraWidgetInterface, FormDashboardOnlyWidgetInterface
{
    public ?string $title = null;

    public $days = 30;

    public $events = ['submission', 'email-sent', 'integration-error', 'spam'];

    public $showRecent = true;

    public $replaceBanner = true;

    #[\Override]
    public static function displayName(): string
    {
        return Freeform::t('Activity & Health');
    }

    #[\Override]
    public static function icon(): ?string
    {
        return Freeform::getInstance()->getControlPanelIcon();
    }

    #[\Override]
    public function settingsAttributes(): array
    {
        return ['title', 'days', 'events', 'showRecent', 'replaceBanner'];
    }

    #[\Override]
    public function getRules(): array
    {
        return [
            'title' => ['nullable', 'string', 'max:100'],
            'days' => ['required', 'integer', 'min:1', 'max:365'],
            'showRecent' => ['boolean'],
            'replaceBanner' => ['boolean'],
            'events' => ['array'],
        ];
    }

    #[\Override]
    public function validate(array|string|null $attributeNames = null, bool $clearErrors = true, bool $throw = false): bool
    {
        if ('' === $this->events || null === $this->events) {
            $this->events = [];
        }
        if ('' === $this->showRecent) {
            $this->showRecent = false;
        }
        if ('' === $this->replaceBanner) {
            $this->replaceBanner = false;
        }
        if ('' === $this->title) {
            $this->title = null;
        }

        return parent::validate($attributeNames, $clearErrors, $throw);
    }

    public function afterValidate(?Validator $validator = null): void
    {
        parent::afterValidate($validator);

        $events = (array) $this->events;
        if (array_filter($events, static fn ($value) => !\is_string($value))
            || array_diff($events, array_keys(ActivityPolicy::EVENTS))
        ) {
            $this->errors()->add('events', Freeform::t('Select supported activity types.'));
        }
    }

    #[\Override]
    public function settingsUi(UiContext $context = new UiContext()): Ui
    {
        $eventOptions = [];
        foreach (ActivityPolicy::EVENTS as $value => $definition) {
            $eventOptions[$value] = Freeform::t($definition[0]);
        }

        return Ui::make([
            Field::make(t('Title'))
                ->control(Text::make('title')->value($this->title)->placeholder(Freeform::t('Activity & Health'))),
            Field::make(Freeform::t('Past days'))
                ->instructions(Freeform::t('Show recorded activity from the past 1–365 days, within the available retention period. Reports include all forms and system events.'))
                ->control(Number::make('days')->value((int) $this->days)->min(1)->max(365)),
            Field::make(Freeform::t('Additional activity'))
                ->instructions(Freeform::t('Choose the recorded event totals to show alongside unresolved errors and warnings. Totals include resolved events. Some event types may not be recorded in your logging mode.'))
                ->control($this->checkboxChoice('events', $this->events, $eventOptions)),
            Field::make(Freeform::t('Show recent issues'))
                ->instructions(Freeform::t('Show recent unresolved issues with links to their details. Larger widgets show more issues when space allows.'))
                ->control(Lightswitch::make('showRecent')->value((bool) $this->showRecent)),
            Field::make(Freeform::t('Replace the dashboard banner'))
                ->instructions(Freeform::t('Hide the log alert banner while this widget is visible on your Forms dashboard. The banner returns in the table view, during form searches, or if the widget cannot load. Update announcements remain visible.'))
                ->control(Lightswitch::make('replaceBanner')->value((bool) $this->replaceBanner)),
        ]);
    }

    protected function renderBodyHtml(): string
    {
        if (!Freeform::getInstance()->isPro() || !ActivityHealthService::canAccess()) {
            throw new AccessDeniedHttpException('Activity access is required.');
        }
        SoftAssetRegistrar::register(ActivityHealthLegacyAsset::class);

        $health = (new ActivityHealthService())->snapshot((int) $this->days, (array) $this->events, (bool) $this->showRecent);

        return template('freeform/_widgets/activity-health/body', ['health' => $health, 'settings' => $this]);
    }
}
