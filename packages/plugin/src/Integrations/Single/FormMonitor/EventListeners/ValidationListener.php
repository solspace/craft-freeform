<?php

namespace Solspace\Freeform\Integrations\Single\FormMonitor\EventListeners;

use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Records\Form\FormIntegrationRecord;

/**
 * Yii `Event::on(FormIntegrationRecord, Model::EVENT_BEFORE_VALIDATE)` removed.
 * FormMonitor max-forms check lives on {@see FormIntegrationRecord::beforeValidate()}.
 * Bundle kept so FeatureBundle discovery stays stable (no wipe).
 */
class ValidationListener extends FeatureBundle {}
