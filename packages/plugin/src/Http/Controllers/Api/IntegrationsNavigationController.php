<?php

namespace Solspace\Freeform\Http\Controllers\Api;

use Illuminate\Http\Response;
use Solspace\Freeform\Bundles\Integrations\Providers\IntegrationTypeProvider;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Services\Integrations\IntegrationsService;

/**
 * Native Craft 6 CP endpoint — integrations navigation.
 * Legacy Yii: `GET freeform/api/integrations/navigation`.
 */
final class IntegrationsNavigationController
{
    use RespondsWithSerializedJson;

    public const NAVIGATION_ORDER = [
        'single' => 0,
        'spam-blocking' => 10,
        'captchas' => 20,
        'email-marketing' => 30,
        'crm' => 40,
        'elements' => 50,
        'payment-gateways' => 60,
        'webhooks' => 70,
        'ai' => 80,
        'other' => 90,
    ];

    public function __construct(
        private readonly IntegrationTypeProvider $typeProvider,
        private readonly IntegrationsService $integrations,
    ) {}

    public function __invoke(): Response
    {
        PermissionHelper::requirePermission(Freeform::PERMISSION_INTEGRATIONS_ACCESS);

        $types = $this->typeProvider->getAllTypeDefinitions();
        $integrations = $this->integrations->getAllIntegrations();

        $sections = [];
        foreach ($types as $type) {
            if (!$type->class::isInstallable()) {
                continue;
            }

            $sections[$type->type][] = [
                'type' => $type,
                'instances' => array_values(
                    array_map(
                        static fn ($integration) => [
                            'id' => $integration->id,
                            'uid' => $integration->uid,
                            'name' => $integration->name,
                            'handle' => $integration->handle,
                        ],
                        array_filter(
                            $integrations,
                            static fn ($integration) => $integration->class === $type->class,
                        ),
                    ),
                ),
            ];
        }

        $categorized = [];
        foreach ($sections as $handle => $entries) {
            $categorized[] = [
                'title' => $this->typeProvider->getTypeTitle((string) $handle),
                'handle' => (string) $handle,
                'entries' => $entries,
            ];
        }

        return $this->serializedJson(self::sortSections($categorized));
    }

    /**
     * @param list<array<string, mixed>&array{handle: string}> $sections
     *
     * @return list<array<string, mixed>&array{handle: string}>
     */
    public static function sortSections(array $sections): array
    {
        usort(
            $sections,
            static fn (array $a, array $b) => (self::NAVIGATION_ORDER[$a['handle']] ?? 100)
                <=> (self::NAVIGATION_ORDER[$b['handle']] ?? 100),
        );

        return $sections;
    }
}
