<?php

namespace Solspace\Freeform\Library\Integrations;

/**
 * Marks an API integration whose own listeners fully convert mapped values.
 *
 * Native events have no class-level listener ordering (Yii ran class-specific
 * listeners before interface-level ones), so the shared value processor skips
 * integrations implementing this interface instead of relying on listener order.
 */
interface OwnsValueProcessingInterface {}
