<?php

namespace Solspace\Freeform\Http\Controllers\Api\Forms;

use Illuminate\Http\Request;
use Ramsey\Uuid\Uuid;
use Solspace\Freeform\Attributes\Property\Property;
use Solspace\Freeform\Bundles\Attributes\Property\PropertyProvider;
use Solspace\Freeform\Bundles\Form\Limiting\LimitedUsers\LimitedUserChecker;
use Solspace\Freeform\Bundles\Settings\DefaultsProvider;
use Solspace\Freeform\Bundles\Transformers\Builder\Form\FormTransformer;
use Solspace\Freeform\Events\Forms\AfterSavePersistFormEvent;
use Solspace\Freeform\Events\Forms\CreatePersistFormEvent;
use Solspace\Freeform\Events\Forms\UpsertPersistFormEvent;
use Solspace\Freeform\Form\Types\Regular;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Http\Controllers\Concerns\AuthorizesFreeformRequests;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Library\DataObjects\FormModal\CreateFormModal;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Helpers\SitesHelper;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

final class FormModalController
{
    use AuthorizesFreeformRequests;
    use RespondsWithSerializedJson;

    public function __construct(
        private readonly PropertyProvider $propertyProvider,
        private readonly FormTransformer $formTransformer,
        private readonly LimitedUserChecker $checker,
        private readonly DefaultsProvider $defaults,
        private readonly FreeformDispatcher $dispatcher,
    ) {}

    public function index(): Response
    {
        $properties = $this->propertyProvider->getEditableProperties(CreateFormModal::class);
        $type = $properties->get('type');
        $type->value = $type->value ?: Regular::class;

        return $this->serializedJson(array_values(array_filter(
            $properties->getProperties(),
            static fn (Property $property) => $property->visible,
        )));
    }

    public function store(Request $request): Response
    {
        $this->requireFreeformPermission(Freeform::PERMISSION_FORMS_CREATE);

        $data = json_decode($request->getContent(), false);
        if (!$data instanceof \stdClass) {
            throw new BadRequestHttpException('Invalid form payload');
        }

        $defaultType = $this->defaults->getValue('settings.general.formType') ?: Regular::class;
        $type = $data->type ?? $defaultType;

        $allowed = self::isFormTypeAllowed(
            $type,
            array_column(Freeform::getInstance()->formTypes->getTypes(), 'class'),
            $defaultType,
            (bool) $this->defaults->isLocked('settings.general.formType'),
            (bool) $this->checker->can('settings.tab.general.type'),
        );
        if (!$allowed) {
            return $this->serializedJson(['message' => Freeform::t('Choose an available form type.')], 400);
        }

        $persistData = self::buildPersistData(
            $data,
            Uuid::uuid4()->toString(),
            $type,
            SitesHelper::getEditableSiteIds(),
        );

        $event = new CreatePersistFormEvent($persistData);

        if ('' === trim((string) ($data->name ?? ''))) {
            $event->addErrorsToResponse('form', ['name' => ['Name cannot be empty']]);
        }

        $this->dispatcher->dispatch($event);
        $event = $event->toPhase(UpsertPersistFormEvent::class);
        $this->dispatcher->dispatch($event);

        $status = $event->getStatus() ?? 201;
        if ($event->hasErrors()) {
            $payload = $event->getResponseData();

            return null === $payload ? $this->emptyJson($status) : $this->serializedJson($payload, $status);
        }

        $event = $event->toPhase(AfterSavePersistFormEvent::class);
        $this->dispatcher->dispatch($event);

        return $this->serializedJson($this->formTransformer->transform($event->getForm()), $status);
    }

    /**
     * The requested type must be a registered form type; any type other than the default additionally needs
     * the default to be unlocked and the limited-user `settings.tab.general.type` flag.
     *
     * @param list<string> $availableClasses
     */
    public static function isFormTypeAllowed(
        mixed $type,
        array $availableClasses,
        string $defaultType,
        bool $defaultLocked,
        bool $canChangeType,
    ): bool {
        if (!\is_string($type) || !\in_array($type, $availableClasses, true)) {
            return false;
        }

        return $defaultType === $type || (!$defaultLocked && $canChangeType);
    }

    /**
     * Builds the persist payload exactly like Yii: the posted modal fields are copied into
     * `settings.general`, `sites` falls back to every editable site, and the generated uid is attached.
     *
     * @param null|list<int|string> $editableSiteIds
     */
    public static function buildPersistData(\stdClass $data, string $uid, string $type, ?array $editableSiteIds): \stdClass
    {
        $form = clone $data;
        $form->uid = $uid;
        $form->type = $type;
        $form->formattingTemplate = $data->formattingTemplate ?? '';

        $general = (object) [
            'name' => $data->name ?? '',
            'type' => $type,
            'handle' => $data->handle ?? '',
            'formattingTemplate' => $form->formattingTemplate,
            'storeData' => $data->storeData ?? null,
            'sites' => !empty($data->sites) ? $data->sites : $editableSiteIds,
        ];

        $form->settings = (object) ['general' => $general];

        return (object) ['form' => $form];
    }
}
