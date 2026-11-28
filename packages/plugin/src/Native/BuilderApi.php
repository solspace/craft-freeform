<?php

namespace Solspace\Freeform\Native;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Solspace\Freeform\Bundles\Attributes\Form\SettingsProvider;
use Solspace\Freeform\Bundles\Attributes\Property\PropertyProvider;
use Solspace\Freeform\Bundles\Fields\Types\FieldTypesProvider;
use Solspace\Freeform\Fields\Implementations\TextField;
use Solspace\Freeform\Form\Types\Regular;
use Solspace\Freeform\Library\DataObjects\FormModal\CreateFormModal;
use Solspace\Freeform\Library\Serialization\FreeformSerializer;

use function CraftCms\Cms\currentUser;

final class BuilderApi
{
    public function __construct(
        private Forms $forms,
        private FreeformSerializer $serializer,
    ) {}

    public function index(): JsonResponse
    {
        return $this->json($this->forms->all());
    }

    public function groups(): JsonResponse
    {
        return $this->json([
            'cardRange' => 30,
            'forms' => $this->forms->all(),
            'formGroups' => null,
            'archivedForms' => [],
        ]);
    }

    public function fieldFavorites(): JsonResponse
    {
        $favorites = DB::table('freeform_favorite_fields')->where('type', TextField::class)->get();

        return $this->json($favorites->map(static fn (object $record): array => [
            'id' => (int) $record->id,
            'uid' => $record->uid,
            'label' => $record->label,
            'typeClass' => $record->type,
            'properties' => json_decode($record->metadata ?? '{}', flags: JSON_THROW_ON_ERROR),
        ])->all());
    }

    public function fieldForms(): JsonResponse
    {
        return $this->json(array_map(function (array $form): array {
            $full = $this->forms->show($form['id']);

            return [
                'uid' => $form['uid'],
                'name' => $form['name'],
                'fields' => $full['layout']['fields'],
            ];
        }, $this->forms->all()));
    }

    public function fieldGroups(FieldTypesProvider $types): JsonResponse
    {
        return $this->json([
            'types' => $types->getRegisteredTypes(),
            'groups' => ['hidden' => [], 'grouped' => []],
        ]);
    }

    public function creationAvailability(): JsonResponse
    {
        return $this->json(['canCreate' => $this->forms->canCreate()]);
    }

    public function modal(PropertyProvider $properties): JsonResponse
    {
        $properties = $properties->getEditableProperties(CreateFormModal::class);
        $properties->get('type')->value = Regular::class;

        return $this->json(array_values(array_filter($properties->getProperties(), static fn ($item) => $item->visible)));
    }

    public function create(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'handle' => ['required', 'alpha_dash:ascii', 'max:100', Rule::unique('freeform_forms')],
            'type' => ['nullable', Rule::in([Regular::class])],
            'formattingTemplate' => ['nullable', 'string', 'max:255'],
            'storeData' => ['sometimes', 'boolean'],
        ]);

        return $this->json($this->forms->create($data, $this->userId()), 201);
    }

    public function show(int $id): JsonResponse
    {
        return $this->json($this->forms->show($id));
    }

    public function builder(int $id): JsonResponse
    {
        return $this->json([
            'form' => $this->forms->show($id),
            'rules' => ['fields' => [], 'pages' => [], 'buttons' => []],
            'notificationRules' => [],
            'notifications' => [],
            'integrations' => [],
        ]);
    }

    public function save(Request $request, int $id): Response
    {
        $data = $request->validate([
            'form.settings' => ['required', 'array:general,behavior'],
            'form.settings.general' => ['required', 'array'],
            'form.settings.general.name' => ['required', 'string', 'max:100'],
            'form.settings.general.handle' => ['required', 'alpha_dash:ascii', 'max:100', Rule::unique('freeform_forms', 'handle')->ignore($id)],
            'form.settings.general.type' => ['sometimes', Rule::in([Regular::class])],
            'form.settings.general.storeData' => ['sometimes', 'boolean'],
            'form.settings.behavior' => ['sometimes', 'array'],
            'layout' => ['nullable', 'array:layouts,pages,rows,fields'],
            'layout.layouts' => ['present_with:layout', 'array', 'max:1'],
            'layout.layouts.*.uid' => ['required', 'alpha_dash:ascii', 'max:36', 'distinct'],
            'layout.pages' => ['present_with:layout', 'array', 'max:1'],
            'layout.pages.*.uid' => ['required', 'alpha_dash:ascii', 'max:36', 'distinct'],
            'layout.pages.*.layoutUid' => ['required', 'alpha_dash:ascii', 'max:36'],
            'layout.pages.*.label' => ['required', 'string', 'max:255'],
            'layout.pages.*.buttons' => ['nullable', 'array'],
            'layout.pages.*.order' => ['required', 'integer', 'min:0'],
            'layout.rows' => ['present_with:layout', 'array', 'max:20'],
            'layout.rows.*.uid' => ['required', 'alpha_dash:ascii', 'max:36', 'distinct'],
            'layout.rows.*.layoutUid' => ['required', 'alpha_dash:ascii', 'max:36'],
            'layout.rows.*.order' => ['required', 'integer', 'min:0'],
            'layout.fields' => ['present_with:layout', 'array', 'max:20'],
            'layout.fields.*.uid' => ['required', 'alpha_dash:ascii', 'max:36', 'distinct'],
            'layout.fields.*.rowUid' => ['required', 'alpha_dash:ascii', 'max:36'],
            'layout.fields.*.typeClass' => ['required', Rule::in([TextField::class])],
            'layout.fields.*.order' => ['required', 'integer', 'min:0'],
            'layout.fields.*.properties' => ['required', 'array'],
            'layout.fields.*.properties.label' => ['required', 'string', 'max:255'],
            'layout.fields.*.properties.handle' => ['required', 'alpha_dash:ascii', 'max:100', 'distinct', Rule::notIn(['_token', 'action', 'form'])],
            'layout.fields.*.properties.required' => ['sometimes', 'boolean'],
        ]);

        $this->forms->save($id, $data['form']['settings'], $data['layout'] ?? null, $this->userId());

        return response()->noContent();
    }

    public function settings(SettingsProvider $settings): JsonResponse
    {
        return $this->json($settings->getSettingNamespaces());
    }

    public function fieldTypes(FieldTypesProvider $types): JsonResponse
    {
        return $this->json($types->getTypes());
    }

    public function fieldSections(FieldTypesProvider $types): JsonResponse
    {
        return $this->json($types->getSections());
    }

    private function userId(): int
    {
        return (int) currentUser()?->getCraftUserId();
    }

    private function json(mixed $data, int $status = 200): JsonResponse
    {
        $json = $this->serializer->serialize($data, 'json', ['preserve_empty_objects' => true]);

        return JsonResponse::fromJsonString($json, $status, ['Cache-Control' => 'no-store, private']);
    }
}
