<?php

namespace Solspace\Freeform\Tests\Library;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\TwigFilter;
use Twig\TwigFunction;

#[CoversNothing]
class CodepackInstallerTemplateTest extends TestCase
{
    #[TestWith(['en'])]
    #[TestWith(['de'])]
    #[TestWith(['fr'])]
    #[TestWith(['it'])]
    #[TestWith(['nl'])]
    public function testInstallerRendersTranslatedMessagesAndUsesTheNativeCatalog(string $locale): void
    {
        $messages = require __DIR__.'/../../translations/'.$locale.'/freeform.php';
        $templates = [];
        foreach (glob(__DIR__.'/../../templates/codepack/*.twig') as $path) {
            $templates['freeform/codepack/'.basename($path, '.twig')] = file_get_contents($path);
        }
        $templates['freeform/_layouts/settings'] = '{% block content %}{% endblock %}';
        $templates['freeform/_components/cp-forms'] = '{% macro textField(options) %}<label>{{ options.label }}</label><p>{{ options.instructions }}</p><input id="{{ options.id }}" value="{{ options.value }}">{% endmacro %}';
        $twig = new Environment(new ArrayLoader($templates), ['autoescape' => 'html', 'strict_variables' => true]);
        $twig->addFilter(new TwigFilter('t', static function (string $text, string $category, array $parameters = []) use ($messages): string {
            $translated = 'freeform' === $category ? ($messages[$text] ?? $text) : $text;
            foreach ($parameters as $name => $value) {
                $translated = str_replace('{'.$name.'}', (string) $value, $translated);
            }

            return $translated;
        }));
        $twig->addFunction(new TwigFunction('url', static fn ($path) => '/admin/'.$path));
        $twig->addFunction(new TwigFunction('cpUrl', static fn ($path) => '/admin/'.$path));
        $twig->addFunction(new TwigFunction('alias', static fn () => '/srv/project'));
        $twig->addFunction(new TwigFunction('redirectInput', static fn () => ''));
        $twig->addFunction(new TwigFunction('csrfInput', static fn () => ''));
        $twig->addFunction(new TwigFunction('ui', static fn (string $type, array $config = []) => \sprintf('<button type="%s">%s</button>', htmlspecialchars((string) ($config['type'] ?? 'button')), htmlspecialchars((string) ($config['label'] ?? ''))), ['is_safe' => ['html']]));
        $folder = static fn (string $name) => [
            'name' => $name,
            'isFolder' => true,
            'fileCount' => 1,
            'files' => [['name' => '<example>.twig', 'isFolder' => false]],
        ];
        $twig->addGlobal('craft', ['freeform' => new class {
            public string $name = 'Freeform';

            public function formIcon(string $name): string
            {
                return '';
            }

            public function registerSoftAssets(string $class): void {}
        }]);
        $html = $twig->render('freeform/codepack/index', [
            'codePack' => [
                'templates' => ['contents' => $folder('templates'), 'installDirectoryPath' => '/srv/project/templates'],
                'assets' => ['contents' => $folder('assets'), 'installDirectoryPath' => '/outside/public/assets'],
                'routes' => ['data' => [['urlPattern' => 'forms/{template}', 'template' => '/forms']]],
            ],
            'prefix' => 'demo-test',
            'readOnly' => false,
            'templatesExist' => true,
        ]);

        self::assertStringContainsString(htmlspecialchars($messages['Install demo templates'], \ENT_QUOTES), $html);
        self::assertStringContainsString(htmlspecialchars($messages['Folder already exists.'], \ENT_QUOTES), $html);
        self::assertStringContainsString(htmlspecialchars($messages['View all files'], \ENT_QUOTES), $html);
        self::assertStringContainsString('webroot/assets/<span data-prefix>demo-test</span>/', $html);
        self::assertStringNotContainsString('/srv/project', $html);
        self::assertStringNotContainsString('/outside/', $html);
        self::assertStringNotContainsString('<example>', $html);
        self::assertSame(2, substr_count($html, '&lt;example&gt;.twig'));
        self::assertSame(2, substr_count($html, 'data-name="/"'));
        $client = file_get_contents(\dirname(__DIR__, 4).'/scripts/src/components/cp/code-pack/index.js');
        preg_match_all('/translate\(\s*"([^"]+)"/u', $client, $matches);
        $strings = [...$matches[1], 'View all files', 'Show fewer files'];
        self::assertContains('Checking folder…', $strings);
        self::assertContains('Couldn’t check this folder. Retry the check before installing.', $strings);
        self::assertContains('Installation could not be confirmed. Check the demo folder before trying again.', $strings);

        foreach ($templates as $source) {
            preg_match_all('/([\'"])([^\'"\r\n]*)\1\|t\([\'"]freeform[\'"]/u', $source, $matches);
            array_push($strings, ...$matches[2]);
        }
        foreach (array_unique($strings) as $string) {
            self::assertArrayHasKey($string, $messages, $locale.': '.$string);
            self::assertNotSame('', $messages[$string]);
            preg_match_all('/\{\w+\}/', $string, $sourceParameters);
            preg_match_all('/\{\w+\}/', $messages[$string], $translatedParameters);
            self::assertEqualsCanonicalizing($sourceParameters[0], $translatedParameters[0], $locale.': '.$string);
        }
    }
}
