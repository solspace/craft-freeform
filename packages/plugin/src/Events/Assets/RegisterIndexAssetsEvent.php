<?php

namespace Solspace\Freeform\Events\Assets;

/**
 * Dispatched when the submissions index CP page registers assets.
 * Replaces SubmissionsController::EVENT_REGISTER_INDEX_ASSETS.
 */
class RegisterIndexAssetsEvent extends RegisterEvent {}
