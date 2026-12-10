<?php

namespace Solspace\Freeform\Tests\Fields;

use Illuminate\Support\MessageBag;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Variables\FreeformSubmissionsVariable;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\TwigFunction;

#[CoversNothing]
class SubmissionCheckboxLabelTest extends TestCase
{
    public function testRichLabelKeepsSafeFormattingThroughTheCheckboxControl(): void
    {
        $html = $this->render('Accept <a href="https://example.com/terms" target="_blank">terms</a> and <strong>conditions</strong><br><u>Read first</u>.');
        self::assertStringContainsString('href="https://example.com/terms"', $html);
        self::assertStringContainsString('<strong>conditions</strong>', $html);
        self::assertStringContainsString('<u>Read first</u>', $html);
        self::assertStringContainsString('noopener', $html);
        self::assertStringNotContainsString('&lt;a', $html);
    }

    public function testUnsafeLabelMarkupCannotReachTheControlPanel(): void
    {
        $html = $this->render('Accept <a href="javascript:alert(1)" onclick="alert(2)">terms</a><script>alert(3)</script><img src="x" onerror="alert(4)"><input autofocus><span style="position:fixed">!</span>');
        foreach (['javascript:', 'onclick', '<script', '<img', '<input', 'style='] as $unsafe) {
            self::assertStringNotContainsString($unsafe, $html);
        }
        self::assertStringContainsString('terms', $html);
    }

    public function testPlainTextAndEncodedMarkupRemainLiteralText(): void
    {
        $html = $this->render('Research & development &lt;strong&gt;literal&lt;/strong&gt;');
        self::assertStringContainsString('Research &amp; development &lt;strong&gt;literal&lt;/strong&gt;', $html);
        self::assertStringNotContainsString('<strong>', $html);
    }

    private function render(string $label): string
    {
        $twig = new Environment(new ArrayLoader([
            'checkbox' => file_get_contents(__DIR__.'/../../templates/submissions/fields/checkbox.twig'),
        ]), ['autoescape' => 'html', 'strict_variables' => true]);
        $twig->addFunction(new TwigFunction('app', static fn () => new class {
            public function fieldHtml(string|\Stringable $input): string
            {
                return (string) $input;
            }
        }));
        $twig->addFunction(new TwigFunction('ui', static fn (string $component, array $options) => $options['label']));

        return $twig->render('checkbox', [
            'craft' => ['freeformSubmissions' => new FreeformSubmissionsVariable()],
            'field' => ['label' => $label, 'handle' => 'accept', 'defaultValue' => 'yes', 'required' => false],
            'submission' => new class(['accept' => null]) extends \ArrayObject {
                public function errors(): MessageBag
                {
                    return new MessageBag();
                }
            },
        ]);
    }
}
