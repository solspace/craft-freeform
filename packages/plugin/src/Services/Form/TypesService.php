<?php

namespace Solspace\Freeform\Services\Form;

use Solspace\Freeform\Attributes\Form\Type;
use Solspace\Freeform\Events\Forms\Types\RegisterFormTypeEvent;
use Solspace\Freeform\Form\Types\Regular;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Services\BaseService;

class TypesService extends BaseService
{
    /**
     * @deprecated 6.0.0 Listen for {@see RegisterFormTypeEvent} via {@see FreeformDispatcher}
     */
    public const EVENT_REGISTER_FORM_TYPES = 'register-form-types';

    private array $typeCache = [];

    /**
     * @return Type[]
     */
    public function getTypes(bool $includeDefault = true): array
    {
        $key = $includeDefault ? 'default' : 'no-default';

        $isCached = isset($this->typeCache[$key]);
        if ($isCached === false) {
            $event = new RegisterFormTypeEvent();
            if ($includeDefault) {
                $event->addType(Regular::class);
            }

            $this->dispatcher()->dispatch($event);

            $this->typeCache[$key] = $event->getTypes();
        }

        return $this->typeCache[$key];
    }

    private function dispatcher(): FreeformDispatcher
    {
        return app(FreeformDispatcher::class);
    }
}
