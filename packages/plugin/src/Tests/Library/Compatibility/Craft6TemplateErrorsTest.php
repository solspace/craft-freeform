<?php

namespace Solspace\Freeform\Tests\Library\Compatibility;

use CraftCms\Cms\Asset\Volumes;
use CraftCms\Cms\Cp\FormFields;
use CraftCms\Cms\Support\Html;
use Illuminate\Container\Container;
use Illuminate\Http\Request;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\MessageBag;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Bundles\Form\Types\Surveys\Models\SurveySettings;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Library\Configuration\ExportFormatting;
use Solspace\Freeform\Library\DataObjects\Form\Defaults\Defaults;
use Solspace\Freeform\Models\Settings;
use Solspace\Freeform\Records\Notifications\NotificationWrapperRecord;
use Solspace\Freeform\Records\PdfTemplateRecord;
use Solspace\Freeform\Records\Pro\ExportNotificationRecord;
use Solspace\Freeform\Tests\Helpers\UsesCraft6Container;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\Loader\ChainLoader;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFilter;
use Twig\TwigFunction;

/**
 * @coversNothing
 */
#[CoversNothing]
class Craft6TemplateErrorsTest extends TestCase
{
    use UsesCraft6Container;

    private Container $previousContainer;
    private mixed $previousFacadeApp;

    protected function setUp(): void
    {
        $this->previousContainer = Container::getInstance();
        $this->previousFacadeApp = Facade::getFacadeApplication();
        Container::setInstance(new Container());
        Facade::setFacadeApplication(app());
        Facade::clearResolvedInstances();
        app()->instance('request', Request::create('/login'));
        app()->instance('session', new Store('test', new ArraySessionHandler(120)));
    }

    protected function tearDown(): void
    {
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication($this->previousFacadeApp);
        Container::setInstance($this->previousContainer);
    }

    public function testEmptySettingsErrorsRenderAsEmptyFieldLists(): void
    {
        $errors = $this->renderSpamSettings(new Settings());

        self::assertNotEmpty($errors);
        foreach ($errors as $messages) {
            self::assertSame([], $messages);
        }
    }

    public function testSettingsErrorsOnlyAppearOnTheirOwnField(): void
    {
        $settings = new Settings();
        $settings->addError('spamFolderEnabled', 'Choose a valid spam folder setting.');
        $settings->addError('minimumSubmitTime', 'Use a positive number.');

        $errors = $this->renderSpamSettings($settings);

        self::assertSame(['Choose a valid spam folder setting.'], $errors['settings[spamFolderEnabled]']);
        self::assertSame(['Use a positive number.'], $errors['settings[minimumSubmitTime]']);
        self::assertSame([], $errors['settings[bypassSpamCheckOnLoggedInUsers]']);
    }

    public function testSubmissionFieldReceivesItsNativeMessageBagErrors(): void
    {
        $submission = $this->createMock(Submission::class);
        $submission->method('errors')->willReturn(new MessageBag([
            'firstName' => ['Enter your first name.'],
            'email' => ['Enter a valid email.'],
        ]));

        $html = $this->twig()->render('submissions/fields/text.twig', [
            'submission' => $submission,
            'field' => ['handle' => 'firstName', 'label' => 'First Name', 'required' => true],
        ]);

        self::assertSame(['firstName' => ['Enter your first name.']], $this->readErrors($html));
    }

    public function testReplyRetentionFieldRemainsVisibleWhenItsValueIsInvalid(): void
    {
        $twig = $this->twig();
        $source = file_get_contents(\dirname(__DIR__, 3).'/templates/settings/_submission-replies.twig');
        $template = $twig->createTemplate(explode('{% css %}', $source)[0]);
        $settings = new Settings();
        $context = ['settings' => $settings, 'readOnly' => false, 'craft' => ['freeform' => ['name' => 'Freeform']]];

        self::assertSame([], $this->readErrors($template->render($context))['settings[emailReplyRetentionDays]']);

        $settings->addError('emailReplyRetentionDays', 'Choose a retention period.');
        $html = $template->render($context);

        self::assertSame(['Choose a retention period.'], $this->readErrors($html)['settings[emailReplyRetentionDays]']);
    }

    public function testFormCreationSettingsReceiveOnlyTheirOwnNativeErrors(): void
    {
        $settings = new Settings();
        $settings->defaults = $this->createMock(Defaults::class);
        $settings->defaults->method('getIterator')->willReturn(new \ArrayIterator());
        $settings->defaults->richTextFieldToolbarConfiguration = '';
        $settings->addError('formCreationOptions', 'Choose at least one option.');
        $settings->addError('defaultAiIntegration', 'Choose an available integration.');
        $errors = $this->readErrors($this->twig()->render('settings/_form-builder.twig', [
            'settings' => $settings,
            'readOnly' => false,
            'aiIntegrations' => [],
            'forms' => [],
            'craft' => ['freeform' => ['name' => 'Freeform', 'pro' => true]],
        ]));

        self::assertSame(['Choose at least one option.'], $errors['settings[formCreationOptions]']);
        self::assertSame(['Choose an available integration.'], $errors['settings[defaultAiIntegration]']);
        self::assertSame([], $errors['settings[defaults][twigAccess]']);
    }

    public function testBuilderDefaultsRemainCollapsedUnlessTheirCategoryHasValidationErrors(): void
    {
        $category = static fn (string $heading) => new class($heading) extends \ArrayIterator {
            public function __construct(private string $heading)
            {
                parent::__construct([]);
            }

            public function isEnabled(): bool
            {
                return true;
            }

            public function isDelimited(): bool
            {
                return false;
            }

            public function getLabel(): string
            {
                return $this->heading;
            }
        };
        $settings = new Settings();
        $settings->defaults = $this->createMock(Defaults::class);
        $settings->defaults->method('getIterator')->willReturn(new \ArrayIterator([
            'settings' => $category('Default Form Settings'),
            'notifications' => $category('Notification Defaults'),
        ]));
        $settings->defaults->richTextFieldToolbarConfiguration = '';
        $context = [
            'settings' => $settings,
            'readOnly' => false,
            'aiIntegrations' => [],
            'craft' => ['freeform' => ['name' => 'Freeform', 'pro' => true]],
        ];
        $twig = $this->twig();
        $document = new \DOMDocument();
        @$document->loadHTML($twig->render('settings/_form-builder.twig', $context));
        $xpath = new \DOMXPath($document);
        self::assertSame(2, $xpath->query('//details[@data-defaults-section]')->length);
        self::assertSame(0, $xpath->query('//details[@data-defaults-section and @open]')->length);
        self::assertSame(2, $xpath->query('//details[@data-defaults-section]/summary/h2')->length);
        foreach ($xpath->query('//details[@data-defaults-section]/summary') as $summary) {
            $titleId = $summary->getAttribute('aria-labelledby');
            $descriptionId = $summary->getAttribute('aria-describedby');
            self::assertNotSame('', trim($xpath->query('//*[@id="'.$titleId.'"]')->item(0)->textContent));
            self::assertNotSame('', trim($xpath->query('//*[@id="'.$descriptionId.'"]')->item(0)->textContent));
        }

        $settings->addError('defaults.settings.general.title.value', 'Enter a title.');
        @$document->loadHTML($twig->render('settings/_form-builder.twig', $context));
        $xpath = new \DOMXPath($document);
        self::assertSame(1, $xpath->query('//details[@data-defaults-category="settings" and @open]')->length);
        self::assertSame(0, $xpath->query('//details[@data-defaults-category="notifications" and @open]')->length);
    }

    public function testExportFormattingDoesNotRenderUnrelatedGlobalErrors(): void
    {
        $twig = $this->twig();
        $twig->addGlobal('errors', ['unrelated' => ['A different field failed.']]);
        $html = $twig->render('export/_formatting.twig', [
            'idPrefix' => 'quick-export',
            'formatting' => ExportFormatting::DEFAULTS,
        ]);
        self::assertStringNotContainsString('A different field failed.', $html);
        self::assertStringContainsString('Export Formatting', $html);
        $html = $twig->render('export/_formatting.twig', [
            'idPrefix' => 'export-profile',
            'formatting' => ExportFormatting::DEFAULTS,
            'formattingErrors' => ['Choose valid formatting.'],
        ]);
        self::assertStringContainsString('Choose valid formatting.', $html);
    }

    public function testSurveySwitchReceivesOnlyItsOwnErrors(): void
    {
        $settings = new SurveySettings();
        $loader = $this->twig();
        $source = file_get_contents(\dirname(__DIR__, 3).'/Bundles/Form/Types/Surveys/Templates/settings.twig');
        $loader->getLoader()->addLoader(new ArrayLoader(['survey-settings.twig' => explode('{% css %}', $source)[0]]));
        $context = [
            'settings' => $settings,
            'readOnly' => false,
            'fieldTypes' => [],
            'options' => [],
            'craft' => ['freeform' => ['name' => 'Freeform']],
        ];
        $settings->chartTypes = [];
        $errors = $this->readErrors($loader->render('survey-settings.twig', $context));
        self::assertSame([], $errors['highlightHighest']);

        $settings->addError('highlightHighest', 'Choose a valid highlight setting.');
        $errors = $this->readErrors($loader->render('survey-settings.twig', $context));
        self::assertSame(['Choose a valid highlight setting.'], $errors['highlightHighest']);
    }

    public function testNewWrapperRendersNullAttributesWithoutCallingThemAsMethods(): void
    {
        $wrapper = $this->createMock(NotificationWrapperRecord::class);
        $wrapper->method('getAttribute')->willReturnCallback(static fn (string $name) => 'content' === $name ? '{{ emailBody }}' : null);
        $wrapper->method('getErrors')->willReturn([]);
        $twig = $this->twig();
        $source = file_get_contents(\dirname(__DIR__, 3).'/templates/notifications/wrappers/edit.twig');
        $source = str_replace(['{% js %}', '{% endjs %}'], ['{% block script %}', '{% endblock %}'], $source);
        $twig->getLoader()->addLoader(new ArrayLoader([
            'wrapper-edit.twig' => $source,
            'freeform/notifications/_layout' => '{{ mainFormAttributes.action ?? "" }}{% block content %}{% endblock %}{% block script %}{% endblock %}',
        ]));
        $twig->addFilter(new TwigFilter('hash', static fn ($value) => $value));
        $html = $twig->render('wrapper-edit.twig', [
            'wrapper' => $wrapper,
            'twigSource' => ['content' => '{{ emailBody }}'],
            'title' => 'New Wrapper',
            'craft' => ['freeform' => ['name' => 'Freeform']],
        ]);

        self::assertStringContainsString('data-freeform-generate-handle', $html);
        self::assertStringContainsString('freeform/notifications/wrappers/save', $html);
        self::assertStringContainsString('emailBody', $html);
    }

    public function testNewPdfTemplateRendersEmptyAttributes(): void
    {
        $template = $this->createMock(PdfTemplateRecord::class);
        $template->method('getAttribute')->willReturn(null);
        $template->method('getErrors')->willReturn([]);
        $twig = $this->twig();
        $source = file_get_contents(\dirname(__DIR__, 3).'/templates/pdf-templates/edit.twig');
        $source = str_replace(['{% js %}', '{% endjs %}'], ['{% block script %}', '{% endblock %}'], $source);
        $twig->getLoader()->addLoader(new ArrayLoader(['pdf-edit.twig' => $source, 'freeform/notifications/_layout' => '{{ mainFormAttributes.action ?? "" }}{% block actionButton %}{% endblock %}{% block content %}{% endblock %}{% block script %}{% endblock %}']));
        $twig->addFilter(new TwigFilter('hash', static fn ($value) => $value));
        $html = $twig->render('pdf-edit.twig', [
            'template' => $template,
            'title' => 'New PDF Template',
            'craft' => ['freeform' => ['name' => 'Freeform']],
        ]);

        self::assertStringContainsString('freeform/notifications/pdf-templates/save', $html);
        self::assertStringContainsString('name="id" value=""', $html);
        self::assertSame([], $this->readErrors($html)['fileName']);
    }

    public function testNewExportNotificationRendersEmptyAttributes(): void
    {
        $notification = $this->createMock(ExportNotificationRecord::class);
        $notification->method('getAttribute')->willReturn(null);
        $notification->method('getRecipientArray')->willReturn([]);
        $notification->method('getErrors')->willReturn([]);
        $twig = $this->twig();
        $source = file_get_contents(\dirname(__DIR__, 3).'/templates/export/notifications/edit.twig');
        $source = str_replace(['{% js %}', '{% endjs %}'], ['{% block script %}', '{% endblock %}'], $source);
        $twig->getLoader()->addLoader(new ArrayLoader([
            'export-notification-edit.twig' => $source,
            'freeform/export/_layout' => '{{ mainFormAttributes.action ?? "" }}{% block content %}{% endblock %}{% block script %}{% endblock %}',
        ]));
        $twig->addFilter(new TwigFilter('hash', static fn ($value) => $value));
        $html = $twig->render('export-notification-edit.twig', [
            'notification' => $notification,
            'craft' => [
                'freeform' => ['name' => 'Freeform', 'pro' => true],
                'freeformServices' => ['exportProfiles' => ['allNamesById' => [], 'exporterTypes' => []]],
            ],
        ]);

        self::assertStringContainsString('freeform/export/notifications/save', $html);
        self::assertStringNotContainsString('name="notificationId"', $html);
        self::assertSame([], $this->readErrors($html)['profileId']);
    }

    public function testConsolidatedAlertsPageKeepsItsDigestBooleanMenuAndOmitsRetiredControls(): void
    {
        $twig = $this->twig('freeform/settings/notices-and-alerts');
        $twig->enableStrictVariables();
        $twig->addGlobal('craft', new class {
            public array $freeform = ['name' => 'Freeform'];

            public function version(): string
            {
                return '6.0.0';
            }
        });
        $html = $twig->render('settings/_notices-and-alerts.twig', [
            'settings' => new Settings(),
            'readOnly' => false,
            'freeform' => ['edition' => new class {
                public function isAtLeast(string $edition): bool
                {
                    return true;
                }
            }],
        ]);
        $fields = $this->readErrors($html);
        self::assertArrayHasKey('settings[errorNotificationRecipients]', $fields);
        self::assertArrayHasKey('settings[digestOnlyOnProduction]', $fields);
        self::assertArrayNotHasKey('settings[alertNotificationRecipients]', $fields);
        self::assertArrayNotHasKey('settings[displayFeed]', $fields);
    }

    private function renderSpamSettings(Settings $settings): array
    {
        return $this->readErrors($this->twig()->render('settings/_spam.twig', [
            'settings' => $settings,
            'readOnly' => false,
            'craft' => ['freeform' => ['name' => 'Freeform']],
        ]));
    }

    private function twig(string $requestPath = 'freeform/notifications/wrappers/new'): Environment
    {
        $field = '<script data-field="{{ config.name ?? config.id ?? "" }}" type="application/json">{{ (config.errors ?? [])|fieldErrors|json_encode|raw }}</script>';
        $macros = '';
        foreach (['checkboxSelectField', 'selectField', 'booleanMenuField', 'lightswitchField', 'textField', 'textareaField', 'autosuggestField', 'field', 'text', 'select', 'lightswitch', 'checkboxSelect'] as $name) {
            $macros .= '{% macro '.$name.'(config, input) %}'.$field.'{% endmacro %}';
        }

        $twig = new Environment(new ChainLoader([
            new ArrayLoader([
                'freeform/_layouts/settings' => '{% block content %}{% endblock %}',
                'freeform/_components/cp-forms' => $macros,
                'freeform/_components/admin-security-switch' => preg_replace('/{% css %}.*?{% endcss %}/s', '', file_get_contents(\dirname(__DIR__, 3).'/templates/_components/admin-security-switch.twig')),
                'freeform/_components/env-fields' => $macros,
                'freeform/_components/icon-paths.json' => file_get_contents(\dirname(__DIR__, 3).'/templates/_components/icon-paths.json'),
                'freeform/_components/measurement' => '{% macro input(config) %}<script data-field="{{ config.name }}" type="application/json">{{ (config.errors ?? [])|fieldErrors|json_encode|raw }}</script>{% endmacro %}{% macro field(config) %}<script data-field="{{ config.name }}" type="application/json">{{ (config.errors ?? [])|fieldErrors|json_encode|raw }}</script>{% endmacro %}',
                'freeform/_components/settings-cards' => '{% macro compactChoice(config) %}{% endmacro %}{% macro choice(config) %}{% endmacro %}{% macro field(config) %}{% endmacro %}',
                'freeform/_components/settings-heading' => file_get_contents(\dirname(__DIR__, 3).'/templates/_components/settings-heading.twig'),
                'freeform/settings/_default-select' => file_get_contents(\dirname(__DIR__, 3).'/templates/settings/_default-select.twig'),
                'freeform/_components/boolean-menu' => file_get_contents(\dirname(__DIR__, 3).'/templates/_components/boolean-menu.twig'),
                'freeform/_components/digest-frequency' => file_get_contents(\dirname(__DIR__, 3).'/templates/_components/digest-frequency.twig'),
                'freeform/_components/email-recipients' => '<script data-field="{{ name }}" type="application/json">{{ (errors ?? [])|fieldErrors|json_encode|raw }}</script>',
                'freeform/_components/email-recipients-script' => '',
            ]),
            (static function () {
                $loader = new FilesystemLoader(\dirname(__DIR__, 3).'/templates');
                $loader->addPath(\dirname(__DIR__, 3).'/templates', 'freeform');

                return $loader;
            })(),
        ]));
        $twig->addFilter(new TwigFilter('t', static fn (string $text): string => $text));
        $twig->addFilter(new TwigFilter('json_decode', static fn (string $json): array => json_decode($json, true, flags: \JSON_THROW_ON_ERROR)));
        $twig->addFilter(new TwigFilter('implementsClass', static fn (mixed $item, string $class): bool => $item instanceof $class));
        $twig->addFilter(new TwigFilter('kebab', static fn (string $text): string => Str::kebab($text)));
        $twig->addFunction(new TwigFunction('svg', static fn (string $path): string => ''));
        $twig->addFunction(new TwigFunction('iconSvg', static fn (string $name): string => ''));
        $twig->addFilter(new TwigFilter('attr', static fn (string $html, array $attributes): string => $html));
        $twig->addFunction(new TwigFunction('attr', static fn (array $attributes): string => Html::renderTagAttributes($attributes), ['is_safe' => ['html']]));
        $twig->addFunction(new TwigFunction('freeformBooleanMenu', static fn (array $config): string => ''));
        $twig->addFunction(new TwigFunction('app', static fn (string $id) => match ($id) {
            'request' => new class($requestPath) {
                public function __construct(private string $requestPath) {}

                public function craftPath(): string
                {
                    return $this->requestPath;
                }
            },
            FormFields::class => new class {
                public function textFieldHtml(array $config): string
                {
                    $errors = $config['errors'] ?? [];
                    TestCase::assertIsArray($errors);

                    return '<script data-field="'.htmlspecialchars((string) ($config['name'] ?? $config['id'] ?? '')).'" type="application/json">'.json_encode($errors, \JSON_THROW_ON_ERROR).'</script>';
                }

                public function selectFieldHtml(array $config): string
                {
                    return $this->textFieldHtml($config);
                }

                public function autosuggestFieldHtml(array $config): string
                {
                    return $this->textFieldHtml($config);
                }

                public function textareaFieldHtml(array $config): string
                {
                    return '<textarea>'.htmlspecialchars((string) ($config['value'] ?? '')).'</textarea>';
                }

                public function fieldHtml(string $input, array $config): string
                {
                    return $this->textFieldHtml($config).$input;
                }
            },
            Volumes::class => new class {
                public function getAllVolumes(): array
                {
                    return [];
                }
            },
        }));
        $twig->addFunction(new TwigFunction('ui', static fn (string $name, array $config = []): string => ''));
        $twig->addFunction(new TwigFunction('hiddenInput', static fn (string $name = '', mixed $value = ''): string => \sprintf(
            '<input type="hidden" name="%s" value="%s">',
            htmlspecialchars($name),
            htmlspecialchars((string) $value),
        ), ['is_safe' => ['html']]));
        $twig->addFilter(new TwigFilter('fieldErrors', static function ($errors): array {
            self::assertIsArray($errors, 'The CP field must receive a list of messages, not a MessageBag.');

            return $errors;
        }));
        foreach (['url', 'cpUrl', 'redirectInput', 'csrfInput'] as $name) {
            $twig->addFunction(new TwigFunction($name, static fn (string $path = ''): string => $path));
        }

        return $twig;
    }

    private function readErrors(string $html): array
    {
        preg_match_all('/<script data-field="([^"]+)" type="application\/json">(.*?)<\/script>/s', $html, $matches, \PREG_SET_ORDER);

        $errors = [];
        foreach ($matches as $match) {
            $errors[html_entity_decode($match[1])] = json_decode($match[2], true, flags: \JSON_THROW_ON_ERROR);
        }

        return $errors;
    }
}
