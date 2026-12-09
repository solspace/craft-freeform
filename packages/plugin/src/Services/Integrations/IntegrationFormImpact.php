<?php

namespace Solspace\Freeform\Services\Integrations;

use Illuminate\Support\Facades\DB;
use Solspace\Freeform\Attributes\Integration\Type;
use Solspace\Freeform\Bundles\Integrations\Providers\IntegrationTypeProvider;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Integrations\AI\Fields\AiField;
use Solspace\Freeform\Integrations\PaymentGateways\Mollie\Fields\MollieField;
use Solspace\Freeform\Integrations\PaymentGateways\PayPal\Fields\PayPalField;
use Solspace\Freeform\Integrations\PaymentGateways\Square\Fields\SquareField;
use Solspace\Freeform\Integrations\PaymentGateways\Stripe\Fields\StripeField;
use Solspace\Freeform\Integrations\SpamBlocking\AI\AiSpamAnalysis;
use Solspace\Freeform\Library\Database\SoftSchema;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Library\Helpers\SitesHelper;
use Solspace\Freeform\Models\IntegrationModel;
use Solspace\Freeform\Records\Form\FormFieldRecord;
use Solspace\Freeform\Records\Form\FormIntegrationRecord;
use Solspace\Freeform\Records\Form\FormSiteRecord;

class IntegrationFormImpact
{
    private const FIELD_TYPES = [
        Type::TYPE_AI => [AiField::class],
        Type::TYPE_PAYMENT_GATEWAYS => [MollieField::class, PayPalField::class, SquareField::class, StripeField::class],
    ];

    public function __construct(private IntegrationTypeProvider $typeProvider) {}

    /**
     * @param array<string, int[]> $groups
     *
     * @return array<string, null|int>
     */
    public function countByGroup(array $groups): array
    {
        return array_map(
            static fn (?array $ids) => null === $ids ? null : \count($ids),
            $this->findFormsByGroup($groups),
        );
    }

    /**
     * @param int[] $integrationIds
     *
     * @return null|list<array{id: int, name: string, site: ?string, integrations: int[]}>
     */
    public function listAffectedForms(array $integrationIds): ?array
    {
        $memberships = $this->findFormsByGroup(['affected' => $integrationIds], true)['affected'];
        if (!$memberships) {
            return $memberships;
        }

        $forms = Freeform::getInstance()->forms->getFormQuery()
            ->select(['forms.id', 'forms.name'])
            ->whereIn('forms.id', array_keys($memberships))
            ->whereNull('forms.dateArchived')
            ->reorder('forms.name')
            ->orderBy('forms.id')
        ;
        $siteHandles = [];
        if (SitesHelper::isEnabled()) {
            $siteHandles = array_column(SitesHelper::getEditableSites(), 'handle', 'id');
            $forms->addSelect('formSites.siteId')
                ->join(SoftSchema::softName(FormSiteRecord::TABLE).' as formSites', 'formSites.formId', '=', 'forms.id')
                ->whereIn('formSites.siteId', array_keys($siteHandles))
                ->orderBy('formSites.siteId')
            ;
        }

        $items = [];
        foreach ($forms->cursor() as $row) {
            $form = (array) $row;
            $items[$form['id']] ??= [
                'id' => (int) $form['id'],
                'name' => $form['name'],
                'site' => $siteHandles[$form['siteId'] ?? 0] ?? null,
                'integrations' => array_keys($memberships[$form['id']]),
            ];
        }

        return array_values($items);
    }

    /**
     * @param array<string, int[]> $groups
     *
     * @return array<string, null|array<int, array<int, true>|true>>
     */
    private function findFormsByGroup(array $groups, bool $includeIntegrations = false): array
    {
        $groupNames = array_keys($groups);
        if (!PermissionHelper::checkPermission(Freeform::PERMISSION_FORMS_ACCESS)) {
            return array_fill_keys($groupNames, null);
        }

        $groupsByIntegration = [];
        foreach ($groups as $group => $integrationIds) {
            foreach ($integrationIds as $id) {
                $groupsByIntegration[$id][$group] = true;
            }
        }
        if (!$groupsByIntegration) {
            return array_fill_keys($groupNames, []);
        }

        $freeform = Freeform::getInstance();
        $enabled = array_filter(
            $freeform->integrations->getAllIntegrations(),
            fn (IntegrationModel $model) => $model->enabled
                && $this->typeProvider->getTypeDefinition($model->class)?->editionCheck($freeform->edition()),
        );
        $integrations = array_intersect_key(array_column($enabled, null, 'id'), $groupsByIntegration);
        if (!$integrations) {
            return array_fill_keys($groupNames, []);
        }

        $forms = $freeform->forms->getFormQuery()
            ->select('forms.id')
            ->reorder()
            ->whereNull('forms.dateArchived')
        ;

        if (!PermissionHelper::checkPermission(Freeform::PERMISSION_FORMS_MANAGE)) {
            $forms->whereIn('forms.id', $freeform->forms->getAllowedFormIds());
        }
        if (SitesHelper::isEnabled()) {
            $forms->whereIn(
                'forms.id',
                DB::table(SoftSchema::softName(FormSiteRecord::TABLE))
                    ->select('formId')
                    ->whereIn('siteId', SitesHelper::getEditableSiteIds() ?? []),
            );
        }

        $idsByUid = array_column($integrations, 'id', 'uid');
        $types = array_fill_keys(array_column($integrations, 'type'), true);
        $spamAnalyzers = isset($types[Type::TYPE_AI])
            ? array_column(array_filter($enabled, static fn (IntegrationModel $model) => AiSpamAnalysis::class === $model->class), null, 'id')
            : [];
        $defaults = array_filter($integrations, static fn (IntegrationModel $model) => !empty($model->metadata['enabledByDefault']));
        $assignments = DB::table(SoftSchema::softName(FormIntegrationRecord::TABLE))
            ->select(['formId', 'integrationId', 'enabled', 'metadata'])
            ->whereIn('integrationId', array_keys($integrations + $spamAnalyzers))
            ->whereIn('formId', $forms)
        ;

        $formsByGroup = array_fill_keys($groupNames, []);
        $recordUse = static function (int $formId, int $id) use ($groupsByIntegration, $includeIntegrations, &$formsByGroup): void {
            foreach (array_keys($groupsByIntegration[$id]) as $group) {
                if ($includeIntegrations) {
                    $formsByGroup[$group][$formId][$id] = true;
                } else {
                    $formsByGroup[$group][$formId] = true;
                }
            }
        };

        $disabledDefaults = [];
        foreach ($assignments->cursor() as $row) {
            $assignment = (array) $row;
            $formId = $assignment['formId'];
            $id = $assignment['integrationId'];
            if (!$assignment['enabled']) {
                if (isset($defaults[$id])) {
                    $disabledDefaults[$formId][$id] = true;
                }

                continue;
            }

            if (isset($integrations[$id])) {
                $recordUse($formId, $id);
            }
            if (isset($spamAnalyzers[$id])) {
                $metadata = (array) json_decode($assignment['metadata'] ?? '{}', true);
                $metadata += $spamAnalyzers[$id]->metadata;
                $selected = $metadata['integration'] ?? null;
                if (\is_string($selected) && isset($idsByUid[$selected])) {
                    $recordUse($formId, $idsByUid[$selected]);
                }
            }
        }

        if ($defaults) {
            $defaultsByGroup = array_map(
                static fn (array $ids) => array_intersect_key($defaults, array_flip($ids)),
                $groups,
            );
            foreach ($forms->pluck('forms.id') as $formId) {
                foreach ($defaultsByGroup as $group => $groupDefaults) {
                    $usedDefaults = array_diff_key($groupDefaults, $disabledDefaults[$formId] ?? []);
                    if (!$usedDefaults) {
                        continue;
                    }

                    if ($includeIntegrations) {
                        $formsByGroup[$group][$formId] ??= [];
                        $formsByGroup[$group][$formId] += array_fill_keys(array_keys($usedDefaults), true);
                    } else {
                        $formsByGroup[$group][$formId] = true;
                    }
                }
            }
        }

        $fieldTypes = array_merge(...array_values(array_intersect_key(self::FIELD_TYPES, $types)));
        if ($fieldTypes) {
            $fields = DB::table(SoftSchema::softName(FormFieldRecord::TABLE))
                ->select(['formId', 'metadata'])
                ->whereIn('type', $fieldTypes)
                ->whereNotNull('rowId')
                ->whereIn('formId', $forms)
            ;
            foreach ($fields->cursor() as $row) {
                $field = (array) $row;
                $metadata = json_decode($field['metadata'] ?? '{}', true);
                $selected = $metadata['integration'] ?? null;
                if (\is_string($selected) && isset($idsByUid[$selected])) {
                    $recordUse($field['formId'], $idsByUid[$selected]);
                }
            }
        }

        return $formsByGroup;
    }
}
