<?php

namespace Solspace\Freeform\Tests\Helpers;

use Illuminate\Container\Container;
use Illuminate\Support\Facades\Facade;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

/**
 * Binds an isolated in-memory {@see FreeformDispatcher} to the Laravel container, so code
 * resolving `app(FreeformDispatcher::class)` dispatches to listeners registered by the test.
 */
trait UsesFreeformDispatcher
{
    protected FreeformDispatcher $dispatcher;
    private Container $previousDispatcherContainer;
    private mixed $previousDispatcherFacadeApplication;

    #[Before]
    protected function bindFreeformDispatcher(): void
    {
        $this->previousDispatcherContainer = Container::getInstance();

        $this->previousDispatcherFacadeApplication = Facade::getFacadeApplication();

        $container = LegacyCraftAppBridge::createApplication();
        Container::setInstance($container);
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication($container);

        $this->dispatcher = new FreeformDispatcher(new ArrayEventDispatcher());
        $container->instance(FreeformDispatcher::class, $this->dispatcher);
    }

    #[After]
    protected function restoreFreeformDispatcherContainer(): void
    {
        Container::setInstance($this->previousDispatcherContainer);
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication($this->previousDispatcherFacadeApplication);
    }
}
