<?php

namespace Solspace\Tests\Freeform\Unit\Bundles\Form\SaveForm;

use Composer\InstalledVersions;
use craft\web\twig\Environment;
use craft\web\View;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Bundles\Form\SaveForm\SaveForm;
use Solspace\Freeform\Bundles\Form\SaveForm\SaveFormsHelper;
use Solspace\Freeform\Events\Forms\HandleRequestEvent;
use Solspace\Freeform\Fields\Pro\SaveField;
use Solspace\Freeform\Form\Bags\PropertyBag;
use Solspace\Freeform\Form\Types\Regular;
use Solspace\Freeform\Library\Composer\Components\Page;
use Twig\Loader\ArrayLoader;
use Twig\Source;
use yii\web\Request;
use yii\web\Response;

/**
 * @internal
 *
 * @covers \Solspace\Freeform\Bundles\Form\SaveForm\SaveForm
 * @covers \Solspace\Freeform\Bundles\Form\SaveForm\SaveFormsHelper
 */
class SaveFormRedirectTest extends TestCase
{
    private $previousApp;

    public static function setUpBeforeClass(): void
    {
        if (!class_exists(\Yii::class, false)) {
            require_once InstalledVersions::getInstallPath('yiisoft/yii2').'/Yii.php';
        }

        if (!class_exists(\Craft::class, false)) {
            require_once InstalledVersions::getInstallPath('craftcms/cms').'/src/Craft.php';
        }
    }

    protected function setUp(): void
    {
        $this->previousApp = \Craft::$app;
    }

    protected function tearDown(): void
    {
        \Craft::$app = $this->previousApp;
    }

    public function testAjaxFallbackStaysLiteralWithoutASaveButton(): void
    {
        $view = $this->createMock(View::class);
        $view->expects(self::never())->method('renderObjectTemplate');
        \Craft::$app = (object) ['view' => $view];
        $form = $this->createForm();

        $this->redirect($form, '/forms/%7Bcategory%7D?label=%7Btoken%7D&session-token=old&key=old#details', true);

        self::assertSame(
            '/forms/%7Bcategory%7D?label={token}&session-token=draft-token&key=draft-key#details',
            $this->getAjaxUrl($form)
        );
    }

    public function testRegularFallbackSendsTheLiteralRedirect(): void
    {
        $view = $this->createMock(View::class);
        $view->expects(self::never())->method('renderObjectTemplate');
        $response = $this->createMock(Response::class);
        $response->expects(self::once())->method('redirect')
            ->with('/forms/contact?label={key}&session-token=draft-token&key=draft-key#details')
            ->willReturnSelf()
        ;
        $response->expects(self::once())->method('send');
        \Craft::$app = (object) ['view' => $view, 'response' => $response];
        $form = $this->createForm();

        $this->redirect($form, '/forms/contact?label=%7Bkey%7D#details', false);

        self::assertSame([], $form->getActions());
    }

    public function testTemplateOverrideExpandsOnlySupportedPlaceholders(): void
    {
        $view = $this->createMock(View::class);
        $view->expects(self::never())->method('renderObjectTemplate');
        \Craft::$app = (object) ['view' => $view];
        $form = $this->createForm(
            ' /resume/{form.handle}/{{ form.handle }}?token={token}&key={key}&copy={{ token }}&copyKey={{key}}&label={{ form.handle|upper }} ',
            '/builder'
        );

        $this->redirect($form, '/forms/contact', true);

        self::assertSame(
            '/resume/contact/contact?token=draft-token&key=draft-key&copy=draft-token&copyKey=draft-key&label={{ form.handle|upper }}',
            $this->getAjaxUrl($form)
        );
    }

    public function testTemplateOverridePreservesEncodedValuesAndFragment(): void
    {
        $view = $this->createMock(View::class);
        $view->expects(self::never())->method('renderObjectTemplate');
        \Craft::$app = (object) ['view' => $view];
        $url = '/resume?department=R%26D&label=%7Btoken%7D#details';
        $form = $this->createForm($url);

        $this->redirect($form, '/forms/contact', true);

        self::assertSame($url, $this->getAjaxUrl($form));
    }

    public function testBuilderReturnUrlStillRendersTwig(): void
    {
        $twig = new class(new ArrayLoader()) extends Environment {
            public function compileSource(Source $source): string
            {
                return $this->compile($this->parse($this->tokenize($source)));
            }
        };
        $view = $this->createPartialMock(View::class, ['getTwig', 'getTemplateMode', 'setTemplateMode']);
        $view->method('getTwig')->willReturn($twig);
        $view->method('getTemplateMode')->willReturn(View::TEMPLATE_MODE_SITE);
        \Craft::$app = (object) ['view' => $view];
        $form = $this->createForm('', '/resume/{{ form.handle|upper }}?session-token={token}&key={{ key }}');

        $this->redirect($form, '/forms/contact', true);

        self::assertSame('/resume/CONTACT?session-token=draft-token&key=draft-key', $this->getAjaxUrl($form));
    }

    private function createForm(string $override = '', string $builderTemplate = ''): Regular
    {
        $form = $this->createPartialMock(Regular::class, ['getHandle', 'getPropertyBag', 'getCurrentPage']);
        $form->method('getHandle')->willReturn('contact');

        $properties = new PropertyBag($form);
        $properties->set(SaveFormsHelper::BAG_REDIRECT, $override);
        $form->method('getPropertyBag')->willReturn($properties);

        $buttons = [];
        if ('' !== $builderTemplate) {
            $button = $this->createMock(SaveField::class);
            $button->method('getUrl')->willReturn($builderTemplate);
            $buttons[] = $button;
        }

        $page = $this->createMock(Page::class);
        $page->method('getFields')->with(SaveField::class)->willReturn($buttons);
        $form->method('getCurrentPage')->willReturn($page);

        return $form;
    }

    private function redirect(Regular $form, string $url, bool $ajax): void
    {
        $request = new Request();
        $request->setUrl($url);
        if ($ajax) {
            $request->getHeaders()->set('X-Requested-With', 'XMLHttpRequest');
        }

        $handler = (new \ReflectionClass(SaveForm::class))->newInstanceWithoutConstructor();
        $redirect = new \ReflectionMethod(SaveForm::class, 'redirectRequest');
        $redirect->setAccessible(true);
        $redirect->invoke($handler, new HandleRequestEvent($form, $request), $form, 'draft-token', 'draft-key');
    }

    private function getAjaxUrl(Regular $form): string
    {
        $actions = $form->getActions();
        self::assertCount(1, $actions);

        return $actions[0]->getMetadata()[SaveFormsHelper::PROPERTY_URL];
    }
}
