<?php

namespace Solspace\Freeform\Tests\Integrations\Captchas;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Bundles\Integrations\Providers\FormIntegrationsProvider;
use Solspace\Freeform\Events\Forms\RegisterContextEvent;
use Solspace\Freeform\Events\Forms\RenderBeforeClosingTagEvent;
use Solspace\Freeform\Events\Forms\RenderCaptchasEvent;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Form\Types\Regular;
use Solspace\Freeform\Integrations\Captchas\CaptchasBundle;
use Solspace\Freeform\Integrations\Single\FormMonitor\Providers\FormMonitorProvider;
use Solspace\Freeform\Library\DataObjects\DisabledFunctionality;
use Solspace\Freeform\Library\Integrations\Types\Captchas\CaptchaIntegrationInterface;
use Solspace\Freeform\Services\SettingsService;
use Solspace\Freeform\Tests\Helpers\UsesFreeformDispatcher;

#[CoversClass(CaptchasBundle::class)]
class CaptchasBundleTest extends TestCase
{
    use UsesFreeformDispatcher;

    public function testManualCaptchaRenderingOnlySuppressesAutomaticMarkupForThatForm(): void
    {
        $markup = '<div data-captcha></div>';
        $captcha = $this->createStub(CaptchaIntegrationInterface::class);
        $captcha->method('getHtmlTag')->willReturn($markup);
        $captcha->method('getScriptPaths')->willReturn([]);
        $integrations = $this->createStub(FormIntegrationsProvider::class);
        $integrations->method('getForForm')->willReturn([$captcha]);

        new CaptchasBundle(
            $integrations,
            $this->createStub(SettingsService::class),
            $this->createStub(FormMonitorProvider::class),
        );

        $manualForm = $this->createForm();
        $manualRender = new RenderCaptchasEvent($manualForm);
        $this->dispatcher->dispatch($manualRender);
        self::assertSame([$markup], $manualRender->getChunks());

        $laterMarkup = '<div data-later-listener></div>';
        $this->dispatcher->listen(RenderBeforeClosingTagEvent::class, static function (RenderBeforeClosingTagEvent $event) use ($laterMarkup): void {
            $event->addChunk($laterMarkup);
        });

        $manualFormClosingTag = new RenderBeforeClosingTagEvent($manualForm);
        $this->dispatcher->dispatch($manualFormClosingTag);
        self::assertSame([$laterMarkup], $manualFormClosingTag->getChunks());

        $this->dispatcher->dispatch(new RegisterContextEvent($manualForm));
        $secondEmbed = new RenderBeforeClosingTagEvent($manualForm);
        $this->dispatcher->dispatch($secondEmbed);
        self::assertSame([$markup, $laterMarkup], $secondEmbed->getChunks());

        $automaticFormClosingTag = new RenderBeforeClosingTagEvent($this->createForm());
        $this->dispatcher->dispatch($automaticFormClosingTag);
        self::assertSame([$markup, $laterMarkup], $automaticFormClosingTag->getChunks());
    }

    private function createForm(): Form
    {
        $form = $this->createStub(Regular::class);
        $form->method('isLastPage')->willReturn(true);
        $form->method('isDisabled')->willReturn(new DisabledFunctionality());

        return $form;
    }
}
