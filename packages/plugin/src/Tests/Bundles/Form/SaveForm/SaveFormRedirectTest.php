<?php

namespace Solspace\Freeform\Tests\Bundles\Form\SaveForm;

use craft\web\twig\Environment;
use craft\web\View;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Bundles\Form\SaveForm\SaveForm;
use Solspace\Freeform\Bundles\Form\SaveForm\SaveFormsHelper;
use Solspace\Freeform\Events\Forms\HandleRequestEvent;
use Solspace\Freeform\Form\Bags\PropertyBag;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Form\Layout\Page;
use Solspace\Freeform\Form\Layout\Page\Buttons\PageButtons;
use Twig\Loader\ArrayLoader;
use Twig\Source;
use yii\web\Request;

#[CoversClass(SaveForm::class)]
#[CoversClass(SaveFormsHelper::class)]
class SaveFormRedirectTest extends TestCase
{
    private mixed $previousApp;

    protected function setUp(): void
    {
        $this->previousApp = \Craft::$app;
    }

    protected function tearDown(): void
    {
        \Craft::$app = $this->previousApp;
    }

    public function testRequestUrlStaysLiteralAndReceivesNewResumeCredentials(): void
    {
        $view = $this->createMock(View::class);
        $view->expects(self::never())->method('renderObjectTemplate');

        $url = $this->redirectUrl(
            $view,
            '/forms/contact/%7Bcategory%7D?label=%7Blabel%7D&session-token=old&key=old#details',
        );

        self::assertSame('/forms/contact/%7Bcategory%7D?label={label}&session-token=draft-token&key=draft-key#details', $url);
    }

    public function testBuilderRedirectRendersTwigWithResumeCredentials(): void
    {
        $twig = new class(new ArrayLoader()) extends Environment {
            public function compileSource(Source $source): string
            {
                // Compile in memory without Craft's application profiler.
                return $this->compile($this->parse($this->tokenize($source)));
            }
        };
        $view = $this->createPartialMock(View::class, ['getTwig', 'getTemplateMode', 'setTemplateMode']);
        $view->method('getTwig')->willReturn($twig);
        $view->method('getTemplateMode')->willReturn(View::TEMPLATE_MODE_SITE);

        $url = $this->redirectUrl(
            $view,
            '/forms/contact',
            '/resume/{{ form.handle|upper }}?session-token={token}&key={{ key }}',
        );

        self::assertSame('/resume/CONTACT?session-token=draft-token&key=draft-key', $url);
    }

    public function testTemplateOverrideSubstitutesSupportedPlaceholdersWithoutRenderingTwig(): void
    {
        $view = $this->createMock(View::class);
        $view->expects(self::never())->method('renderObjectTemplate');

        $url = $this->redirectUrl(
            $view,
            '/forms/contact',
            builderTemplate: '/builder-default',
            override: ' /resume/{{form.handle}}?session-token={token}&key={key}&copy={{ token }}&copyKey={{key}}&label={{ form.handle|upper }}#details ',
        );

        self::assertSame('/resume/contact?session-token=draft-token&key=draft-key&copy=draft-token&copyKey=draft-key&label={{ form.handle|upper }}#details', $url);
    }

    public function testTemplateOverridePreservesLiteralUrl(): void
    {
        $view = $this->createMock(View::class);
        $view->expects(self::never())->method('renderObjectTemplate');

        $url = $this->redirectUrl(
            $view,
            '/forms/contact',
            builderTemplate: '/builder-default',
            override: 'https://example.test/resume?department=R%26D&label=%7Btoken%7D#details',
        );

        self::assertSame('https://example.test/resume?department=R%26D&label=%7Btoken%7D#details', $url);
    }

    public function testTemplateOverrideSupportsLegacyShorthandWithoutRenderingTwig(): void
    {
        $view = $this->createMock(View::class);
        $view->expects(self::never())->method('renderObjectTemplate');

        $url = $this->redirectUrl(
            $view,
            '/forms/contact',
            override: '/resume/{form.handle}?session-token={ token }&key={key}&copy={ form.handle }&label={form.handle|upper}',
        );

        self::assertSame('/resume/contact?session-token=draft-token&key=draft-key&copy=contact&label={form.handle|upper}', $url);
    }

    private function redirectUrl(View $view, string $requestUrl, string $builderTemplate = '', string $override = ''): string
    {
        $request = new Request();
        $request->setUrl($requestUrl);
        $request->getHeaders()->set('X-Requested-With', 'XMLHttpRequest');
        \Craft::$app = new class($view, $request) {
            public function __construct(public View $view, public Request $request) {}

            public function getConfig(): self
            {
                return $this;
            }

            public function getGeneral(): object
            {
                return (object) ['pathParam' => 'p'];
            }
        };

        $form = $this->createPartialMock(Form::class, ['getHandle', 'getProperties', 'getCurrentPage']);
        $form->method('getHandle')->willReturn('contact');
        $properties = new PropertyBag($form);
        $properties->set(SaveFormsHelper::BAG_REDIRECT, $override);
        $form->method('getProperties')->willReturn($properties);

        $buttons = $this->createMock(PageButtons::class);
        $buttons->method('getSaveRedirectUrl')->willReturn($builderTemplate);
        $page = $this->createMock(Page::class);
        $page->method('getButtons')->willReturn($buttons);
        $form->method('getCurrentPage')->willReturn($page);

        $handler = (new \ReflectionClass(SaveForm::class))->newInstanceWithoutConstructor();
        $redirect = new \ReflectionMethod(SaveForm::class, 'redirectRequest');
        $redirect->invoke($handler, new HandleRequestEvent($form, $request), $form, 'draft-token', 'draft-key');

        $actions = $form->getActions();
        self::assertCount(1, $actions);

        return $actions[0]->getMetadata()[SaveFormsHelper::PROPERTY_URL];
    }
}
