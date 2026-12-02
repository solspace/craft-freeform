<?php

namespace Solspace\Freeform\Http\Controllers\Api;

use Illuminate\Http\Response;
use Solspace\Freeform\Bundles\Attributes\Property\PropertyProvider;
use Solspace\Freeform\Bundles\Attributes\Property\SectionProvider;
use Solspace\Freeform\Form\Layout\Page\Buttons\PageButtons;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;

/**
 * Native Craft 6 CP endpoint — page buttons type metadata.
 * Legacy Yii: `GET freeform/api/types/page-buttons`.
 */
final class PageButtonsTypeController
{
    use RespondsWithSerializedJson;

    public function __construct(
        private readonly PropertyProvider $propertyProvider,
        private readonly SectionProvider $sectionProvider,
    ) {}

    public function __invoke(): Response
    {
        return $this->serializedJson([
            'sections' => $this->sectionProvider->getSections(PageButtons::class),
            'properties' => $this->propertyProvider->getEditableProperties(PageButtons::class),
        ]);
    }
}
