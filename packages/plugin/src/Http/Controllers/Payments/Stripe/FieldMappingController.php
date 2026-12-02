<?php

namespace Solspace\Freeform\Http\Controllers\Payments\Stripe;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Integrations\PaymentGateways\Stripe\Stripe;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Craft 6 controller for Yii {@see \Solspace\Freeform\Integrations\PaymentGateways\Stripe\Controllers\FieldMappingController}.
 *
 * CP: `GET freeform/api/stripe/fields/{category}`.
 */
final class FieldMappingController
{
    use RespondsWithSerializedJson;

    public function show(Request $request, string $category): Response
    {
        $id = $request->query('id');

        /** @var null|Stripe $integration */
        $integration = Freeform::getInstance()->integrations->getIntegrationObjectById((int) $id);
        if (!$integration) {
            throw new NotFoundHttpException('Integration not found');
        }

        $fields = $integration->fetchFields($category);

        $payload = [];
        foreach ($fields as $field) {
            $payload[] = [
                'id' => $field->getHandle(),
                'label' => $field->getLabel(),
                'required' => $field->isRequired(),
                'type' => $field->getType(),
            ];
        }

        return $this->serializedJson($payload);
    }
}
