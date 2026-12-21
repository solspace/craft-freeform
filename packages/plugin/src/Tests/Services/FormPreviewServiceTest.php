<?php

namespace Solspace\Freeform\Tests\Services;

use CraftCms\Cms\View\HtmlStack;
use CraftCms\Cms\View\PageLifecycle;
use CraftCms\Cms\View\TemplateManager;
use CraftCms\Cms\View\TemplateMode;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Bundles\Form\Context\Session\SessionContext;
use Solspace\Freeform\Bundles\Form\Context\Session\StorageTypes\PayloadStorage;
use Solspace\Freeform\Bundles\Form\HiddenInputs\CsrfInput;
use Solspace\Freeform\Events\Forms\OutputAsJsonEvent;
use Solspace\Freeform\Events\Forms\PersistStateEvent;
use Solspace\Freeform\Events\Forms\RegisterContextEvent;
use Solspace\Freeform\Events\Forms\RenderTagEvent;
use Solspace\Freeform\Form\Bags\PropertyBag;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Library\Attributes\Attributes;
use Solspace\Freeform\Library\Attributes\FormAttributesCollection;
use Solspace\Freeform\Library\DataObjects\FormTemplate;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Helpers\PreviewAssetHelper;
use Solspace\Freeform\Services\FormPreviewService;
use Solspace\Freeform\Services\FormsService;
use Solspace\Freeform\Services\SettingsService;
use Solspace\Freeform\Tests\Helpers\UsesCraft6Container;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

#[CoversClass(FormPreviewService::class)]
#[CoversClass(PreviewAssetHelper::class)]
class FormPreviewServiceTest extends TestCase
{
    use UsesCraft6Container;

    public function testPublicImagesCanRenderWithoutCorsHeadersAndRemainUrlRestricted(): void
    {
        $html = (new FormPreviewService())->isolate('<html><head></head><body><img src="https://example.test/photo.jpg" crossorigin="anonymous" srcset="https://other.test/photo.jpg 2x"></body></html>', 'CSRF');
        $document = new \DOMDocument();
        @$document->loadHTML($html);
        $xpath = new \DOMXPath($document);
        $image = $xpath->query('//img')->item(0);
        self::assertFalse($image->hasAttribute('crossorigin'));
        self::assertFalse($image->hasAttribute('srcset'));
        self::assertSame('no-referrer', $image->getAttribute('referrerpolicy'));
        $policy = $xpath->query('//head/meta')->item(0)->getAttribute('content');
        self::assertStringContainsString('img-src data: blob: https://example.test/photo.jpg;', $policy);
        self::assertStringNotContainsString('other.test', $policy);
        self::assertStringContainsString("connect-src 'none'", $policy);
    }

    #[TestWith(['javascript:alert(1)'])]
    #[TestWith(['0'])]
    #[TestWith(['http://example.test/styles.css'])]
    #[TestWith(['//example.test/styles.css'])]
    #[TestWith(['https://user@example.test/styles.css'])]
    #[TestWith(['https://example.test/styles.css#fragment'])]
    #[TestWith(["https://example.test/style.css\tbad"])]
    #[TestWith(['https://example.test/\';connect-src *'])]
    public function testRejectsUnsafeAssetUrl(string $url): void
    {
        $this->expectException(\InvalidArgumentException::class);
        PreviewAssetHelper::parse($url);
    }

    public function testRejectsExcessiveUrlLength(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        PreviewAssetHelper::parse('https://example.test/'.str_repeat('x', 2048));
    }

    public function testAssetUrlsPreserveOrderAndDeduplicate(): void
    {
        self::assertSame(['https://example.test/a.js?v=2', 'https://cdn.example.test/b.js'], PreviewAssetHelper::parse(" https://example.test/a.js?v=2\r\n\nhttps://cdn.example.test/b.js\nhttps://example.test/a.js?v=2 "));
        self::assertSame([], PreviewAssetHelper::parse(''));
        $this->expectException(\InvalidArgumentException::class);
        PreviewAssetHelper::parse(implode("\n", array_map(static fn ($i) => "https://example.test/{$i}.js", range(1, 21))));
    }

    public function testFrameRemovesCredentialsAndNavigationAndRestrictsNetwork(): void
    {
        $html = (new FormPreviewService())->isolate('<!doctype html><html><head><base href="https://evil.test"><meta http-equiv="refresh" content="0;url=https://evil.test"><script src="https://example.test/app.js"></script><script>window.previewReady = true;</script><link rel="stylesheet" href="https://example.test/app.css"></head><body><iframe src="https://evil.test"></iframe><form action="/actions/freeform/submit"><input name="CSRF" value="secret"><input name="freeform_payload" value="encrypted"><input name="formHash" value="live"><input name="productId" value="42"><button formaction="/danger">Submit</button></form><script src="javascript:alert(1)"></script><p>Überprüfung</p></body></html>', 'CSRF');
        $document = new \DOMDocument();
        @$document->loadHTML('<?xml encoding="UTF-8">'.$html);
        $xpath = new \DOMXPath($document);
        self::assertSame(0, $xpath->query('//base | //iframe | //*[@formaction]')->length);
        self::assertSame(1, $xpath->query('//input')->length);
        self::assertSame('productId', $xpath->query('//input')->item(0)->getAttribute('name'));
        self::assertSame('about:blank', $xpath->query('//form')->item(0)->getAttribute('action'));
        self::assertSame(2, $xpath->query('//script')->length);
        self::assertSame('anonymous', $xpath->query('//script[@src]')->item(0)->getAttribute('crossorigin'));
        self::assertSame('no-referrer', $xpath->query('//script[@src]')->item(0)->getAttribute('referrerpolicy'));
        $policy = $xpath->query('//head/meta')->item(0)->getAttribute('content');
        self::assertStringContainsString("form-action 'none'; connect-src 'none'", $policy);
        self::assertStringContainsString("'sha256-".base64_encode(hash('sha256', 'window.previewReady = true;', true))."'", $policy);
        self::assertStringNotContainsString("'unsafe-eval'", $policy);
        // libxml may serialize non-ASCII text as HTML entities.
        self::assertSame('Überprüfung', $xpath->query('//p')->item(0)->textContent);
    }

    public function testBundledDatepickerDoesNotRequireExternalPreviewAssets(): void
    {
        $html = (new FormPreviewService())->isolate('<html><head></head><body><form data-freeform data-scripts-datepicker><input data-datepicker data-datepicker-enabled data-datepicker-kind="freeform" data-datepicker-language="fr"></form></body></html>', 'CSRF');
        self::assertStringNotContainsString('cdnjs.cloudflare.com', $html);
        self::assertStringContainsString("script-src 'none'", $html);
        self::assertStringContainsString("connect-src 'none'", $html);
    }

    #[TestWith(['<form data-freeform><input data-datepicker data-datepicker-enabled></form>'])]
    #[TestWith(['<form data-freeform data-scripts-datepicker><input data-datepicker data-datepicker-enabled="0"></form>'])]
    #[TestWith(['<form data-freeform data-scripts-datepicker><input data-datepicker data-datepicker-enabled="false"></form>'])]
    #[TestWith(['<form data-freeform data-scripts-datepicker><input type="date"></form>'])]
    #[TestWith(['<form data-freeform data-scripts-datepicker><input data-datepicker data-datepicker-enabled data-datepicker-kind="freeform"></form>'])]
    public function testPreviewDoesNotAllowDatepickerAssetsForFormsWithoutEnabledPickers(string $markup): void
    {
        $html = (new FormPreviewService())->isolate('<html><head></head><body>'.$markup.'</body></html>', 'CSRF');
        self::assertStringNotContainsString('cdnjs.cloudflare.com', $html);
        self::assertStringContainsString("script-src 'none'", $html);
    }

    public function testPreviewDoesNotRegisterContextOrExposeCsrfAndPayload(): void
    {
        $form = $this->getMockBuilder(Form::class)->disableOriginalConstructor()->onlyMethods(['getProperties', 'getHandle'])->getMock();
        $form->method('getHandle')->willReturn('preview');
        $bag = new PropertyBag($form);
        $form->method('getProperties')->willReturn($bag);
        (new \ReflectionProperty(Form::class, 'propertyBag'))->setValue($form, $bag);
        $form->setPreview();
        $bundled = new RenderTagEvent($form);
        $bundled->addScript('js/scripts/front-end/plugin/freeform.js');
        $bundled->addStylesheet('css/front-end/plugin/freeform.css');
        $bundled->addScript('/etc/passwd');
        self::assertFalse($bundled->isScriptsDisabled());
        self::assertStringContainsString('<script>', $bundled->getChunksAsString());
        self::assertStringContainsString('<style>select.ff-searchable-native', $bundled->getChunksAsString());
        self::assertStringNotContainsString("\xEF\xBB\xBF", $bundled->getChunksAsString());
        self::assertStringNotContainsString('root:', $bundled->getChunksAsString());
        self::assertTrue($form->isPreview());
        self::assertTrue($form->isAvailable());
        self::assertStringStartsWith('preview-', $form->getHash());
        $fail = static function () { self::fail('Preview must not register or persist submission context'); };
        $dispatcher = app(FreeformDispatcher::class);
        $dispatcher->listen(RegisterContextEvent::class, $fail);
        $dispatcher->listen(PersistStateEvent::class, $fail);

        $form->registerContext();
        $form->persistState();
        self::assertFalse($form->handleRequest(Request::create('/')));

        $render = new RenderTagEvent($form);
        $json = new OutputAsJsonEvent($form, []);
        $csrf = (new \ReflectionClass(CsrfInput::class))->newInstanceWithoutConstructor();
        $csrf->attachInput($render);
        $csrf->attachToJson($json);
        // Exercise the preview hooks without registering global form handlers.
        $payload = (new \ReflectionClass(PayloadStorage::class))->newInstanceWithoutConstructor();
        $payload->attachInput($render);
        $payload->attachJson($json);
        (new \ReflectionClass(SessionContext::class))->newInstanceWithoutConstructor()->addHiddenInputs($render);
        self::assertSame('', $render->getChunksAsString());
        self::assertSame([], $json->getJsonObject());
        $this->expectException(\LogicException::class);
        $form->submit(['productId' => 42]);
    }

    #[TestWith([false])]
    #[TestWith([true])]
    public function testPreviewExcludesControlPanelAssetsAndRestoresThemAfterRendering(bool $fail): void
    {
        $cpStack = app(HtmlStack::class);
        $cpStack->cssFile('/cpresources/control-panel.css');
        $page = new PageLifecycle($cpStack);

        $method = new \ReflectionMethod(FormPreviewService::class, 'withIsolatedAssets');

        try {
            $result = $method->invoke(new FormPreviewService(), static fn () => $page->wrap(static function () use ($fail, $page) {
                app(HtmlStack::class)->cssFile('/cpresources/preview.css');
                if ($fail) {
                    throw new \RuntimeException('Template failed');
                }

                $page->head();

                return 'Rendered preview';
            }));
            self::assertFalse($fail);
            self::assertStringContainsString('/cpresources/preview.css', $result);
            self::assertStringNotContainsString('/cpresources/control-panel.css', $result);
        } catch (\RuntimeException $exception) {
            self::assertTrue($fail);
            self::assertSame('Template failed', $exception->getMessage());
        }

        self::assertSame($cpStack, app(HtmlStack::class));
        $restoredHead = $cpStack->headHtml();
        self::assertStringContainsString('/cpresources/control-panel.css', $restoredHead);
        self::assertStringNotContainsString('/cpresources/preview.css', $restoredHead);
    }

    public function testKnownBundledTemplateAssetsAreInlinedAndHashed(): void
    {
        $html = (new FormPreviewService())->isolate('<html><head><link rel="stylesheet" href="/cpresources/example/_main.css?v=1"></head><body><script src="/cpresources/example/_main.js?v=1"></script></body></html>', 'CSRF', [
            '/cpresources/example/_main.css' => "\xEF\xBB\xBFbody{padding:24px}",
            '/cpresources/example/_main.js' => "\xEF\xBB\xBFwindow.sampleLoaded=true;",
        ]);
        self::assertStringNotContainsString('src=', $html);
        self::assertStringContainsString('<style>body{padding:24px}</style>', $html);
        self::assertStringContainsString('<script>window.sampleLoaded=true;</script>', $html);
        self::assertStringContainsString("'sha256-".base64_encode(hash('sha256', 'window.sampleLoaded=true;', true))."'", $html);
    }

    #[TestWith(['tailwind-4-light', true])]
    #[TestWith(['tailwind-4-dark', true])]
    #[TestWith(['tailwind-4-light', false])]
    #[TestWith(['tailwind-4-dark', false])]
    public function testRadioTemplatePreservesFollowingRowInPreview(string $template, bool $oneLine): void
    {
        $field = new class($oneLine) {
            public array $attributes;
            public array $options = [['value' => 'personal', 'label' => 'Personal'], ['value' => 'business', 'label' => 'Business']];
            public string $handle = 'type';
            public string $idAttribute = 'type';
            public string $value = 'personal';
            public bool $hasErrors = false;
            public string $renderContainerOpeningTag = '<fieldset id="type-field">';
            public string $renderContainerClosingTag = '</fieldset>';
            public string $renderLabel = '<legend>Type</legend>';
            public string $renderInstructions = '';
            public string $renderErrors = '<p id="type-errors"></p>';

            public function __construct(public bool $oneLine)
            {
                $this->attributes = [
                    'input' => new Attributes(['class' => 'radio']),
                    'optionLabel' => new Attributes(['class' => 'option-label']),
                ];
            }

            public function translateOptionLabel(array $option): string
            {
                return $option['label'];
            }
        };
        $twig = new Environment(new FilesystemLoader(__DIR__.'/../../templates/_templates/formatting'), ['autoescape' => false]);
        $markup = $twig->render($template.'/fields/radios.twig', ['field' => $field]);
        $html = (new FormPreviewService())->isolate('<html><head></head><body><form><div id="type-row">'.$markup.'</div><div id="name-row"><input name="firstName"></div></form></body></html>', 'CSRF');
        $document = new \DOMDocument();
        @$document->loadHTML($html);
        $xpath = new \DOMXPath($document);
        self::assertSame(1, $xpath->query('//form/div[@id="name-row"]')->length);
        self::assertSame(1, $xpath->query('//fieldset[@id="type-field"]/p[@id="type-errors"]')->length);
        self::assertSame(2, $xpath->query('//fieldset[@id="type-field"]//input[@type="radio"]')->length);
    }

    public function testResolvedSamplePathBypassesCustomTemplateWithTheSameFilename(): void
    {
        $path = realpath(__DIR__.'/../../templates/_templates/formatting/tailwind-4-dark/index.twig');
        $sample = $this->createMock(FormTemplate::class);
        $sample->method('getFileName')->willReturn('tailwind-4-dark/index.twig');
        $sample->method('getFilePath')->willReturn($path);
        $custom = $this->createMock(FormTemplate::class);
        $custom->method('getFilePath')->willReturn('/custom/tailwind-4-dark/index.twig');
        $settings = $this->createMock(SettingsService::class);
        $settings->method('getCustomFormTemplates')->willReturn([$custom]);
        $settings->method('getSolspaceFormTemplates')->willReturn([$sample]);
        $service = $this->getMockBuilder(FormsService::class)->disableOriginalConstructor()->onlyMethods(['getSettingsService'])->getMock();
        $service->method('getSettingsService')->willReturn($settings);
        $form = $this->createMock(Form::class);
        $view = $this->createMock(TemplateManager::class);
        app()->instance(TemplateManager::class, $view);
        $view->expects(self::once())->method('renderTwigString')->with(file_get_contents($path), ['form' => $form], TemplateMode::Cp)->willReturn('<p>Sample</p>');
        $previousApp = \Craft::$app;
        \Craft::$app = (object) ['view' => $view, 'charset' => 'UTF-8'];

        try {
            self::assertSame('<p>Sample</p>', (string) $service->renderFormTemplate($form, $sample->getFilePath()));
        } finally {
            \Craft::$app = $previousApp;
        }
    }

    #[TestWith(['daisyui-5-dark', false, true])]
    #[TestWith(['bootstrap-5-dark', false, true])]
    #[TestWith(['tailwind-4-dark', false, true])]
    #[TestWith(['freeform-dark', false, true])]
    #[TestWith(['daisyui-5-light', false, false])]
    #[TestWith(['daisyui-5-dark', true, false])]
    public function testBannerThemeFollowsTheResolvedSampleAndDoesNotGuessFromCustomFilenames(string $name, bool $custom, bool $dark): void
    {
        $path = realpath(__DIR__.'/../../templates/_templates/formatting/'.$name.'/index.twig');
        $template = $this->createMock(FormTemplate::class);
        $template->method('getFileName')->willReturn($name.'/index.twig');
        $template->method('getFilePath')->willReturn($path);
        $settings = $this->createMock(SettingsService::class);
        $settings->method('getCustomFormTemplates')->willReturn($custom ? [$template] : []);
        $settings->method('getSolspaceFormTemplates')->willReturn([$template]);
        $service = $this->getMockBuilder(FormsService::class)->disableOriginalConstructor()->onlyMethods(['getSettingsService'])->getMock();
        $service->method('getSettingsService')->willReturn($settings);
        $form = $this->createMock(Form::class);
        $attributes = new FormAttributesCollection();
        $form->method('getAttributes')->willReturn($attributes);
        $view = $this->createMock(TemplateManager::class);
        app()->instance(TemplateManager::class, $view);
        $view->method('renderTwigString')->willReturn('<p>Rendered</p>');
        $previousApp = \Craft::$app;
        \Craft::$app = (object) ['view' => $view, 'charset' => 'UTF-8'];

        try {
            $service->renderFormTemplate($form, $name.'/index.twig');
            self::assertSame($dark, $attributes->getForm()->get('data-freeform-sample-dark'));
        } finally {
            \Craft::$app = $previousApp;
        }
    }
}
