<?php

namespace Solspace\Freeform\Tests\Events\Services;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Bundles\Permissions\PermissionDelegation;
use Solspace\Freeform\Bundles\Permissions\PermissionDelegationBundle;
use Solspace\Freeform\Events\CancelableEvent;
use Solspace\Freeform\Events\Export\Notifications\AfterDeleteEvent as AfterDeleteExportNotificationEvent;
use Solspace\Freeform\Events\Export\Notifications\AfterSaveEvent as AfterSaveExportNotificationEvent;
use Solspace\Freeform\Events\Export\Notifications\BeforeDeleteEvent as BeforeDeleteExportNotificationEvent;
use Solspace\Freeform\Events\Export\Notifications\BeforeSaveEvent as BeforeSaveExportNotificationEvent;
use Solspace\Freeform\Events\Export\Notifications\DeleteEvent as DeleteExportNotificationEvent;
use Solspace\Freeform\Events\Export\Notifications\SaveEvent as SaveExportNotificationEvent;
use Solspace\Freeform\Events\Export\Profiles\AfterDeleteEvent as AfterDeleteExportProfileEvent;
use Solspace\Freeform\Events\Export\Profiles\AfterSaveEvent as AfterSaveExportProfileEvent;
use Solspace\Freeform\Events\Export\Profiles\BeforeDeleteEvent as BeforeDeleteExportProfileEvent;
use Solspace\Freeform\Events\Export\Profiles\BeforeSaveEvent as BeforeSaveExportProfileEvent;
use Solspace\Freeform\Events\Export\Profiles\DeleteEvent as DeleteExportProfileEvent;
use Solspace\Freeform\Events\Export\Profiles\SaveEvent as SaveExportProfileEvent;
use Solspace\Freeform\Events\FormEventInterface;
use Solspace\Freeform\Events\Forms\AfterDeleteEvent as AfterDeleteFormEvent;
use Solspace\Freeform\Events\Forms\BeforeDeleteEvent as BeforeDeleteFormEvent;
use Solspace\Freeform\Events\Forms\DeleteEvent as DeleteFormEvent;
use Solspace\Freeform\Events\Integrations\AfterDeleteEvent as AfterDeleteIntegrationEvent;
use Solspace\Freeform\Events\Integrations\AfterSaveEvent as AfterSaveIntegrationEvent;
use Solspace\Freeform\Events\Integrations\BeforeDeleteEvent as BeforeDeleteIntegrationEvent;
use Solspace\Freeform\Events\Integrations\BeforeSaveEvent as BeforeSaveIntegrationEvent;
use Solspace\Freeform\Events\Integrations\DeleteEvent as DeleteIntegrationEvent;
use Solspace\Freeform\Events\Integrations\SaveEvent as SaveIntegrationEvent;
use Solspace\Freeform\Events\Statuses\AfterDeleteEvent as AfterDeleteStatusEvent;
use Solspace\Freeform\Events\Statuses\AfterSaveEvent as AfterSaveStatusEvent;
use Solspace\Freeform\Events\Statuses\BeforeDeleteEvent as BeforeDeleteStatusEvent;
use Solspace\Freeform\Events\Statuses\BeforeSaveEvent as BeforeSaveStatusEvent;
use Solspace\Freeform\Events\Statuses\DeleteEvent as DeleteStatusEvent;
use Solspace\Freeform\Events\Statuses\SaveEvent as SaveStatusEvent;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Integrations\EmailMarketing\Dotdigital\EventListeners\DotdigitalAccountInfoListener;
use Solspace\Freeform\Integrations\Single\UrlParameterTracking\EventListeners\CookieConfigurationInvalidation;
use Solspace\Freeform\Integrations\Single\UrlParameterTracking\Providers\CookieConfigurationProvider;
use Solspace\Freeform\Library\Integrations\IntegrationInterface;
use Solspace\Freeform\Models\IntegrationModel;
use Solspace\Freeform\Models\Pro\ExportProfileModel;
use Solspace\Freeform\Models\StatusModel;
use Solspace\Freeform\Records\Pro\ExportNotificationRecord;
use Solspace\Freeform\Services\FormsService;
use Solspace\Freeform\Services\Integrations\IntegrationsService;
use Solspace\Freeform\Services\Pro\ExportNotificationsService;
use Solspace\Freeform\Services\Pro\ExportProfilesService;
use Solspace\Freeform\Services\StatusesService;
use Solspace\Freeform\Tests\Helpers\UsesFreeformDispatcher;
use yii\base\Event;

#[CoversClass(SaveIntegrationEvent::class)]
#[CoversClass(DeleteIntegrationEvent::class)]
#[CoversClass(SaveStatusEvent::class)]
#[CoversClass(DeleteStatusEvent::class)]
#[CoversClass(DeleteFormEvent::class)]
#[CoversClass(SaveExportProfileEvent::class)]
#[CoversClass(DeleteExportProfileEvent::class)]
#[CoversClass(SaveExportNotificationEvent::class)]
#[CoversClass(DeleteExportNotificationEvent::class)]
#[CoversClass(ExportNotificationsService::class)]
#[CoversClass(CookieConfigurationInvalidation::class)]
#[CoversClass(DotdigitalAccountInfoListener::class)]
#[CoversClass(PermissionDelegationBundle::class)]
class ServiceCrudNativeTest extends TestCase
{
    use UsesFreeformDispatcher;

    /**
     * @param class-string $phase
     * @param class-string $base
     */
    #[DataProvider('phases')]
    public function testEventsAreNativeCancelablePhases(string $phase, string $base): void
    {
        self::assertFalse(is_subclass_of($phase, Event::class), $phase);
        self::assertTrue(is_subclass_of($phase, $base), $phase);
        self::assertTrue(is_subclass_of($base, CancelableEvent::class), $base);
    }

    /**
     * @return iterable<string, array{class-string, class-string}>
     */
    public static function phases(): iterable
    {
        yield 'integration before save' => [BeforeSaveIntegrationEvent::class, SaveIntegrationEvent::class];

        yield 'integration after save' => [AfterSaveIntegrationEvent::class, SaveIntegrationEvent::class];

        yield 'integration before delete' => [BeforeDeleteIntegrationEvent::class, DeleteIntegrationEvent::class];

        yield 'integration after delete' => [AfterDeleteIntegrationEvent::class, DeleteIntegrationEvent::class];

        yield 'form before delete' => [BeforeDeleteFormEvent::class, DeleteFormEvent::class];

        yield 'form after delete' => [AfterDeleteFormEvent::class, DeleteFormEvent::class];

        yield 'status before save' => [BeforeSaveStatusEvent::class, SaveStatusEvent::class];

        yield 'status after save' => [AfterSaveStatusEvent::class, SaveStatusEvent::class];

        yield 'status before delete' => [BeforeDeleteStatusEvent::class, DeleteStatusEvent::class];

        yield 'status after delete' => [AfterDeleteStatusEvent::class, DeleteStatusEvent::class];

        yield 'export profile before save' => [BeforeSaveExportProfileEvent::class, SaveExportProfileEvent::class];

        yield 'export profile after save' => [AfterSaveExportProfileEvent::class, SaveExportProfileEvent::class];

        yield 'export profile before delete' => [BeforeDeleteExportProfileEvent::class, DeleteExportProfileEvent::class];

        yield 'export profile after delete' => [AfterDeleteExportProfileEvent::class, DeleteExportProfileEvent::class];

        yield 'export notification before save' => [BeforeSaveExportNotificationEvent::class, SaveExportNotificationEvent::class];

        yield 'export notification after save' => [AfterSaveExportNotificationEvent::class, SaveExportNotificationEvent::class];

        yield 'export notification before delete' => [BeforeDeleteExportNotificationEvent::class, DeleteExportNotificationEvent::class];

        yield 'export notification after delete' => [AfterDeleteExportNotificationEvent::class, DeleteExportNotificationEvent::class];
    }

    public function testFormDeleteEventKeepsItsFormAccessors(): void
    {
        $form = $this->createStub(Form::class);
        $event = new BeforeDeleteFormEvent($form);

        self::assertInstanceOf(FormEventInterface::class, $event);
        self::assertSame($form, $event->getForm());
        self::assertSame($form, $event->getModel());
        self::assertTrue($event->isValid);
        self::assertSame(['isValid', 'form'], $event->fields());
    }

    public function testIntegrationPhasesAreDispatchedSeparatelyAndBeforeCanCancel(): void
    {
        $model = new IntegrationModel();
        $integration = $this->createStub(IntegrationInterface::class);
        $seen = [];
        $this->dispatcher->listen(BeforeSaveIntegrationEvent::class, static function (SaveIntegrationEvent $event) use (&$seen, $model, $integration): void {
            $seen[] = ['before', $event->getModel() === $model, $event->getIntegration() === $integration, $event->isNew()];
            $event->isValid = false;
        });
        $this->dispatcher->listen(AfterSaveIntegrationEvent::class, static function () use (&$seen): void {
            $seen[] = 'after';
        });

        $before = $this->dispatcher->dispatch(new BeforeSaveIntegrationEvent($model, $integration, true));

        self::assertFalse($before->isValid);
        self::assertSame([['before', true, true, true]], $seen);
        self::assertSame(['isValid', 'model', 'integration', 'new'], $before->fields());

        $this->dispatcher->dispatch(new AfterSaveIntegrationEvent($model, $integration, true));
        self::assertSame('after', $seen[1]);
    }

    public function testStatusAndExportProfilePhasesDoNotCrossFire(): void
    {
        $status = new StatusModel();
        $profile = new ExportProfileModel();
        $seen = [];
        $this->dispatcher->listen(BeforeDeleteStatusEvent::class, static function (DeleteStatusEvent $event) use (&$seen, $status): void {
            $seen[] = ['status-before-delete', $event->getModel() === $status];
        });
        $this->dispatcher->listen(AfterSaveExportProfileEvent::class, static function (SaveExportProfileEvent $event) use (&$seen, $profile): void {
            $seen[] = ['profile-after-save', $event->getModel() === $profile, $event->isNew()];
        });

        $this->dispatcher->dispatch(new AfterDeleteStatusEvent($status));
        $this->dispatcher->dispatch(new BeforeSaveExportProfileEvent($profile, true));
        $this->dispatcher->dispatch(new BeforeDeleteStatusEvent($status));
        $this->dispatcher->dispatch(new AfterSaveExportProfileEvent($profile, true));

        self::assertSame([['status-before-delete', true], ['profile-after-save', true, true]], $seen);
    }

    public function testExportNotificationServiceDispatchesSavePhasesAndHonorsCancellation(): void
    {
        $record = $this->exportNotificationRecord();
        $record->expects(self::once())->method('save')->with(false)->willReturn(true);
        $seen = [];
        $this->dispatcher->listen(BeforeSaveExportNotificationEvent::class, static function (SaveExportNotificationEvent $event) use (&$seen, $record): void {
            $seen[] = ['before', $event->getRecord() === $record];
        });
        $this->dispatcher->listen(AfterSaveExportNotificationEvent::class, static function () use (&$seen): void {
            $seen[] = 'after';
        });

        self::assertTrue((new ExportNotificationsService())->save($record));
        self::assertSame([['before', true], 'after'], $seen);
    }

    public function testExportNotificationServiceSaveCanBeCanceledByBeforeListeners(): void
    {
        $record = $this->exportNotificationRecord();
        $record->expects(self::never())->method('save');
        $after = 0;
        $this->dispatcher->listen(BeforeSaveExportNotificationEvent::class, static function (BeforeSaveExportNotificationEvent $event): void {
            $event->isValid = false;
        });
        $this->dispatcher->listen(AfterSaveExportNotificationEvent::class, static function () use (&$after): void {
            ++$after;
        });

        self::assertFalse((new ExportNotificationsService())->save($record));
        self::assertSame(0, $after);
    }

    public function testExportNotificationServiceDeleteDispatchesPhases(): void
    {
        $record = $this->exportNotificationRecord();
        $record->expects(self::once())->method('delete');
        $service = $this->createPartialMock(ExportNotificationsService::class, ['getById']);
        $service->method('getById')->with(5)->willReturn($record);
        $seen = [];
        $this->dispatcher->listen(BeforeDeleteExportNotificationEvent::class, static function () use (&$seen): void {
            $seen[] = 'before';
        });
        $this->dispatcher->listen(AfterDeleteExportNotificationEvent::class, static function (DeleteExportNotificationEvent $event) use (&$seen, $record): void {
            $seen[] = ['after', $event->getRecord() === $record];
        });

        self::assertTrue($service->deleteById(5));
        self::assertSame(['before', ['after', true]], $seen);
    }

    public function testExportNotificationServiceDeleteCanBeCanceled(): void
    {
        $record = $this->exportNotificationRecord();
        $record->expects(self::never())->method('delete');
        $service = $this->createPartialMock(ExportNotificationsService::class, ['getById']);
        $service->method('getById')->willReturn($record);
        $this->dispatcher->listen(BeforeDeleteExportNotificationEvent::class, static function (BeforeDeleteExportNotificationEvent $event): void {
            $event->isValid = false;
        });

        self::assertFalse($service->deleteById(5));
    }

    public function testLegacyServiceConstantsAreDeprecated(): void
    {
        $services = [
            IntegrationsService::class,
            StatusesService::class,
            ExportProfilesService::class,
            ExportNotificationsService::class,
        ];

        foreach ($services as $service) {
            foreach (['EVENT_BEFORE_SAVE', 'EVENT_AFTER_SAVE', 'EVENT_BEFORE_DELETE', 'EVENT_AFTER_DELETE'] as $constant) {
                $doc = (new \ReflectionClassConstant($service, $constant))->getDocComment();
                self::assertIsString($doc, $service.'::'.$constant);
                self::assertStringContainsString('@deprecated', $doc, $service.'::'.$constant);
            }
        }

        foreach (['EVENT_BEFORE_DELETE', 'EVENT_AFTER_DELETE'] as $constant) {
            $doc = (new \ReflectionClassConstant(FormsService::class, $constant))->getDocComment();
            self::assertIsString($doc, FormsService::class.'::'.$constant);
            self::assertStringContainsString('@deprecated', $doc);
        }
    }

    public function testCookieConfigurationInvalidationListensToIntegrationSaveAndDelete(): void
    {
        $provider = $this->createMock(CookieConfigurationProvider::class);
        $provider->expects(self::exactly(2))->method('invalidate');
        new CookieConfigurationInvalidation($provider);

        $model = new IntegrationModel();
        $integration = $this->createStub(IntegrationInterface::class);

        // Before phases must not invalidate; only the after phases do.
        $this->dispatcher->dispatch(new BeforeSaveIntegrationEvent($model, $integration, false));
        $this->dispatcher->dispatch(new BeforeDeleteIntegrationEvent($model));
        $this->dispatcher->dispatch(new AfterSaveIntegrationEvent($model, $integration, false));
        $this->dispatcher->dispatch(new AfterDeleteIntegrationEvent($model));
    }

    public function testDotdigitalListensToTheBeforeSavePhaseOnly(): void
    {
        new DotdigitalAccountInfoListener();

        self::assertTrue($this->dispatcher->hasListeners(BeforeSaveIntegrationEvent::class));
        self::assertFalse($this->dispatcher->hasListeners(AfterSaveIntegrationEvent::class));
    }

    public function testPermissionDelegationBundleListensToFormDeletion(): void
    {
        new PermissionDelegationBundle($this->createStub(PermissionDelegation::class));

        self::assertTrue($this->dispatcher->hasListeners(AfterDeleteFormEvent::class));
        self::assertFalse($this->dispatcher->hasListeners(BeforeDeleteFormEvent::class));
    }

    private function exportNotificationRecord(): ExportNotificationRecord
    {
        $record = $this->getMockBuilder(ExportNotificationRecord::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['validate', 'hasErrors', 'save', 'delete'])
            ->getMock()
        ;
        $record->method('validate')->willReturn(true);
        $record->method('hasErrors')->willReturn(false);

        return $record;
    }
}
