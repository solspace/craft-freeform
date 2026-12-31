<?php

namespace Solspace\Freeform\Http\Controllers\Api;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Solspace\Freeform\Attributes\Integration\Type;
use Solspace\Freeform\Bundles\Integrations\Providers\IntegrationTypeProvider;
use Solspace\Freeform\Bundles\Persistence\FormTwigEditing;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Http\Controllers\Concerns\AuthorizesFreeformRequests;
use Solspace\Freeform\Http\Controllers\Concerns\ReadsRequestBody;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Integrations\AI\AiModelCatalog;
use Solspace\Freeform\Integrations\Single\PostForwarding\PostForwarding;
use Solspace\Freeform\Integrations\Webhooks\Slack\Slack;
use Solspace\Freeform\Library\Exceptions\Api\ApiException;
use Solspace\Freeform\Library\Exceptions\Api\FlatErrorCollection;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Library\Templates\NotificationTemplateTwig;
use Solspace\Freeform\Models\IntegrationModel;
use Solspace\Freeform\Services\Integrations\IntegrationsService;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Native Craft 6 CP endpoints — integration writes. All need `PERMISSION_INTEGRATIONS_MANAGE`.
 *
 *  `POST freeform/api/native/integrations` → {@see self::store()} create: 201 `{id, type, integration}`
 *  `POST freeform/api/native/integrations/{id}` → {@see self::store()} update: 200 (empty)
 *  `POST freeform/api/native/integrations/{id}/delete`→ {@see self::destroy()} 204 (also `DELETE integrations/{id}`)
 *  `POST freeform/api/native/integrations/models` → {@see self::models()} AI provider model list
 *
 * Mirror Yii {@see IntegrationsController::post()} / `actionDelete()` /
 * `actionModels()`: body `{class, values: {…, metadata}}`, same `onBeforeSave` → `IntegrationsService::save()`
 * flow (events included) and `{errors}` / 400 on validation failure.
 *
 * Behaviour differences vs Yii:
 *  Updating an unknown integration id is a 404 (Yii fatalled on `null`).
 *  A non-string `class` is a 404 "Integration type not found"; a non-array `values` is treated as `[]`.
 *  `models`: the provider error is still swallowed (`{models: [], available: false}`); the body is read raw
 *    (no trimming) so API keys are passed through exactly as typed.
 *
 * Dependencies: `IntegrationModel` (`craft\base\Model`), `IntegrationRecord` (ActiveRecord) and
 * `IntegrationsService::save()` transactions.
 */
final class IntegrationsSaveController
{
    use AuthorizesFreeformRequests;
    use ReadsRequestBody;
    use RespondsWithSerializedJson;

    public function __construct(
        private readonly IntegrationsService $integrations,
        private readonly IntegrationTypeProvider $typeProvider,
        private readonly AiModelCatalog $aiModelCatalog,
    ) {}

    public function store(Request $request, ?int $id = null): Response
    {
        $this->requireFreeformPermission(Freeform::PERMISSION_INTEGRATIONS_MANAGE);

        $payload = self::parsePayload($this->body($request));

        $type = null !== $payload['class'] ? $this->typeProvider->getTypeDefinition($payload['class']) : null;
        if (!$type) {
            throw new NotFoundHttpException('Integration type not found');
        }

        if ($id) {
            $model = $this->integrations->getById($id);
            if (!$model) {
                throw new NotFoundHttpException('Integration not found');
            }
        } else {
            $model = IntegrationModel::create($type->type);
            $model->class = $payload['class'];
        }

        $restrictedTypes = [Slack::class, PostForwarding::class];
        if (array_intersect($restrictedTypes, [$model->class, $payload['class'], $payload['values']['class'] ?? null])) {
            if ($model->class !== $payload['class'] || $model->class !== ($payload['values']['class'] ?? $model->class)) {
                throw new BadRequestHttpException('This integration cannot be converted to or from another integration type.');
            }

            return DB::transaction(function () use ($model, $id, $payload, $type): Response {
                if ($id) {
                    $saved = DB::table('freeform_integrations')->where('id', $id)->lockForUpdate()->first();
                    if (!$saved || $model->class !== $saved->class) {
                        throw new NotFoundHttpException('Integration not found');
                    }
                    $model = new IntegrationModel((array) $saved);
                }

                return $this->save($model, $payload, $type, $id);
            });
        }

        return $this->save($model, $payload, $type, $id);
    }

    public function destroy(int $id): Response
    {
        $this->requireFreeformPermission(Freeform::PERMISSION_INTEGRATIONS_MANAGE);

        $this->integrations->delete($id);

        return $this->emptyJson(204);
    }

    public function models(Request $request): Response
    {
        $this->requireFreeformPermission(Freeform::PERMISSION_INTEGRATIONS_MANAGE);

        $body = $this->body($request);
        $provider = $body['provider'] ?? null;
        $apiKey = $body['apiKey'] ?? null;
        if (!\is_string($provider) || !\in_array($provider, AiModelCatalog::PROVIDERS, true) || !\is_string($apiKey)) {
            throw new NotFoundHttpException('AI provider not found');
        }

        try {
            return $this->serializedJson([
                'models' => $this->aiModelCatalog->fetch($provider, $apiKey),
                'available' => true,
            ]);
        } catch (\Throwable) {
            // Never expose provider errors: Gemini and other services can include credentials
            // in their request URLs or exception messages.
            return $this->serializedJson(['models' => [], 'available' => false]);
        }
    }

    /**
     * Splits `values.metadata` out of the posted `values` (Yii: `$values['metadata'] ?? []` + `unset`).
     *
     * @param array<int|string, mixed> $body
     *
     * @return array{class: ?string, values: array<string, mixed>, metadata: array<string, mixed>}
     */
    public static function parsePayload(array $body): array
    {
        $class = $body['class'] ?? null;
        $values = $body['values'] ?? [];
        $values = \is_array($values) ? $values : [];

        $metadata = $values['metadata'] ?? [];
        unset($values['metadata']);

        return [
            'class' => \is_string($class) && '' !== $class ? $class : null,
            'values' => $values,
            'metadata' => \is_array($metadata) ? $metadata : [],
        ];
    }

    private function save(IntegrationModel $model, array $payload, Type $type, ?int $id): Response
    {
        $mappingErrors = FormTwigEditing::prepareMappings(
            (array) $model->metadata,
            $payload['metadata'],
            advanced: true,
            canEdit: NotificationTemplateTwig::canEditAdvancedSource(),
        );
        if ($mappingErrors) {
            return $this->serializedJson(['errors' => $mappingErrors], 400);
        }

        $change = null;
        if (Slack::class === $model->class) {
            $posted = $payload['metadata'][Slack::ADVANCED_TWIG] ?? $model->allowAdvancedSlackTwig;
            if ($posted !== $model->allowAdvancedSlackTwig || PermissionHelper::isAdmin()) {
                $change = NotificationTemplateTwig::requestedChange(
                    \array_key_exists(Slack::ADVANCED_TWIG, $payload['metadata'])
                        ? [NotificationTemplateTwig::ATTRIBUTE => $payload['metadata'][Slack::ADVANCED_TWIG]]
                        : [],
                );
            }
            unset($payload['metadata'][Slack::ADVANCED_TWIG]);
            $saved = $model->metadata['message'] ?? null;
            $approved = $change ?? $model->allowAdvancedSlackTwig;
            $source = $payload['metadata']['message'] ?? $saved;
            if (\array_key_exists('message', $payload['metadata']) || ($approved && !$model->allowAdvancedSlackTwig && null !== $saved)) {
                try {
                    $payload['metadata']['message'] = Slack::prepareMessage(
                        $source,
                        $approved && !$model->allowAdvancedSlackTwig ? null : $saved,
                        $approved,
                        NotificationTemplateTwig::canEditAdvancedSource(),
                    );
                } catch (\DomainException $exception) {
                    $model->addError('metadata.message', $exception->getMessage());

                    return $this->apiErrorResponse(new ApiException(400, FlatErrorCollection::fromModel($model)));
                }
            }
            $model->allowAdvancedSlackTwig = $approved;
        }
        $model->metadata = array_merge($model->metadata ?? [], $payload['metadata']);
        $model->setAttributes($payload['values']);

        $this->integrations->parsePostedModelData($model, array_keys($payload['metadata']));
        $integration = $model->getIntegrationObject();

        try {
            $integration->onBeforeSave();
        } catch (\Exception $exception) {
            $model->addError('integration', $exception->getMessage());
        }

        if (!$this->integrations->save($model, $integration, true, $change)) {
            return $this->apiErrorResponse(new ApiException(400, FlatErrorCollection::fromModel($model)));
        }

        if ($id) {
            return $this->emptyJson(200);
        }

        return $this->serializedJson(
            ['id' => $model->id, 'type' => $type->type, 'integration' => $type->shortName],
            201,
        );
    }
}
