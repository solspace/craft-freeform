<?php

namespace Solspace\Freeform\Http\Controllers\Api\Templates;

use Illuminate\Http\Response;
use Solspace\Freeform\Bundles\Notifications\Parsers\Suggestions;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;

/**
 * Native Craft 6 CP endpoint — notification template Twig suggestions.
 * Legacy Yii: `GET freeform/api/templates/notifications/suggestions` (CP access only; parity kept).
 */
final class NotificationSuggestionsController
{
    use RespondsWithSerializedJson;

    public function __invoke(Suggestions $suggestions): Response
    {
        return $this->serializedJson($suggestions->getSuggestionCategories());
    }
}
