<?php

namespace Solspace\Freeform\Form\Settings\Implementations\ValueGenerators;

use Solspace\Freeform\Attributes\Property\ValueGeneratorInterface;
use Illuminate\Support\Facades\DB;

class DefaultStatusGenerator implements ValueGeneratorInterface
{
    public function generateValue(?object $referenceObject, ?object $context): int
    {
        $path = trim(request()->path(), '/');

        // Match the CP login page regardless of the configured CP trigger.
        if (
            $path === 'login'
            || str_ends_with($path, '/login')
        ) {
            return 1;
        }

        // Match the GraphQL explorer regardless of the configured CP trigger.
        if (preg_match('#(^|/)graphiql(?:/|$)#', $path)) {
            return 1;
        }

        try {
            $statuses = DB::table('freeform_statuses');
            $open = (clone $statuses)->where('handle', 'open')->value('id');

            return (int) ($open ?? $statuses->orderBy('sortOrder')->value('id') ?? 1);
        } catch (\Throwable) {
            return 1;
        }
    }
}
