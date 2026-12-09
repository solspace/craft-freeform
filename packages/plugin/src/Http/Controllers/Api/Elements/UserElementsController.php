<?php

namespace Solspace\Freeform\Http\Controllers\Api\Elements;

use CraftCms\Cms\Support\Facades\Fields;
use CraftCms\Cms\User\Elements\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Solspace\Freeform\Attributes\Property\Implementations\Options\OptionCollection;
use Solspace\Freeform\Bundles\Integrations\Elements\AddressFieldMapping;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Library\Helpers\ElementHelper;

/**
 * Native Craft 6 CP endpoints — user field options and user-integration mapping targets.
 *
 * Legacy Yii: `GET freeform/api/elements/users/{fields,attributes/mapping,fields/mapping}`.
 *
 * Dependencies: `Craft app->getUser()->getIdentity()->getFieldLayout()`.
 */
final class UserElementsController
{
    use RespondsWithSerializedJson;

    public function fieldOptions(Request $request): Response
    {
        $collection = self::baseOptions();

        if ($request->query->has('order')) {
            return $this->serializedJson($collection);
        }

        foreach (self::identityFields() as $field) {
            $collection->add($field->handle, $field->name);
        }

        return $this->serializedJson($collection);
    }

    public function attributeMapping(): JsonResponse
    {
        return $this->jsonPayload(self::attributeMappingPayload());
    }

    public function fieldMapping(): JsonResponse
    {
        $fields = [];
        foreach (self::identityFields() as $item) {
            array_push($fields, ...AddressFieldMapping::getMappingFields($item));
        }

        return $this->jsonPayload($fields);
    }

    public static function baseOptions(): OptionCollection
    {
        $collection = new OptionCollection();
        $collection
            ->add('id', 'ID')
            ->add('fullName', 'Full Name')
            ->add('firstName', 'First name')
            ->add('lastName', 'Last name')
            ->add('username', 'Username')
            ->add('email', 'Email')
        ;

        return $collection;
    }

    /**
     * @return list<array{id: string, label: string, required: bool}>
     */
    public static function attributeMappingPayload(): array
    {
        return [
            ['id' => 'username', 'label' => 'Username', 'required' => true],
            ['id' => 'firstName', 'label' => 'First Name', 'required' => false],
            ['id' => 'lastName', 'label' => 'Last Name', 'required' => false],
            ['id' => 'fullName', 'label' => 'Full Name', 'required' => false],
            ['id' => 'email', 'label' => 'Email', 'required' => true],
            ['id' => 'newPassword', 'label' => 'Password', 'required' => false],
            ['id' => 'photo', 'label' => 'Photo', 'required' => false],
        ];
    }

    private static function identityFields(): array
    {
        $layout = ElementHelper::currentUserElement()?->getFieldLayout()
            ?? Fields::getLayoutByType(User::class, false);

        return $layout?->getCustomFields() ?? [];
    }
}
