<?php

namespace Solspace\Freeform\Events\Assets;

/**
 * Dispatched when the submission edit CP page registers assets.
 * Replaces SubmissionsController::EVENT_REGISTER_EDIT_ASSETS.
 */
class RegisterEditAssetsEvent extends RegisterEvent {}
