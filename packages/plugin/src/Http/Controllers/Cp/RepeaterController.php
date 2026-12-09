<?php

namespace Solspace\Freeform\Http\Controllers\Cp;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Solspace\Freeform\Fields\Implementations\Pro\RepeaterField;
use Solspace\Freeform\Services\FormsService;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class RepeaterController
{
    public function sampleValues(Request $request, FormsService $forms): JsonResponse
    {
        $token = $request->query('sampleToken');
        if (!\is_string($token) || '' === $token) {
            throw new NotFoundHttpException();
        }

        try {
            $reference = json_decode(Crypt::decryptString($token), true, flags: \JSON_THROW_ON_ERROR);
        } catch (DecryptException|\JsonException) {
            throw new NotFoundHttpException();
        }

        if (RepeaterField::SAMPLE_TOKEN_PURPOSE !== ($reference['purpose'] ?? null)
            || !\is_int($reference['formId'] ?? null)
            || !\is_string($reference['fieldUid'] ?? null)
            || !(null === ($reference['site'] ?? null) || \is_string($reference['site']))
        ) {
            throw new NotFoundHttpException();
        }

        $form = $forms->getFormById($reference['formId'], $reference['site'] ?? null);
        $repeater = $form?->getLayout()->getField($reference['fieldUid']);
        if (!$repeater instanceof RepeaterField || $form->getDateArchived()) {
            throw new NotFoundHttpException();
        }

        return response()->json(
            ['values' => (object) $repeater->generateFakerValues()],
            headers: ['Cache-Control' => 'no-store, private'],
        );
    }
}
