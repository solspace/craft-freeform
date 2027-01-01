<?php

namespace Solspace\Freeform\Tests\Library\Helpers;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Library\Exceptions\FormSaveRejectedException;
use Solspace\Freeform\Library\Helpers\FormSavePayloadGuard;

#[CoversClass(FormSavePayloadGuard::class)]
class FormSavePayloadGuardTest extends TestCase
{
    public function testAdminCanChangePreviewUrlsAndEmbeds(): void
    {
        $data = $this->payload([
            'previewCssUrls' => 'https://example.com/a.css',
            'allowHtmlEmbeds' => true,
        ]);

        self::assertNull(FormSavePayloadGuard::guard($data, true, $this->existing()));
        self::assertTrue($data->form->settings->general->allowHtmlEmbeds);
        self::assertSame('https://example.com/a.css', $data->form->settings->general->previewCssUrls);
    }

    public function testAdminWithInvalidPreviewUrlGetsErrorPayload(): void
    {
        $data = $this->payload(['previewJsUrls' => 'http://example.com/a.js']);

        $errors = FormSavePayloadGuard::guard($data, true, $this->existing());

        self::assertSame(
            ['errors' => ['form' => ['general' => ['previewJsUrls' => ['Enter absolute HTTPS asset URLs without credentials or fragments, one per line.']]]]],
            $errors,
        );
    }

    #[TestWith(['false'])]
    #[TestWith(['true'])]
    #[TestWith([null])]
    public function testAdminEmbedSettingRequiresABoolean(mixed $value): void
    {
        $data = $this->payload(['allowHtmlEmbeds' => $value]);

        $errors = FormSavePayloadGuard::guard($data, true, $this->existing());

        self::assertSame(['Choose whether to allow HTML embeds.'], $errors['errors']['form']['general']['allowHtmlEmbeds']);
    }

    public function testNonStringPreviewUrlIsRejectedWithError(): void
    {
        $data = $this->payload(['previewCssUrls' => ['https://example.com/a.css']]);

        $errors = FormSavePayloadGuard::guard($data, true, $this->existing());

        self::assertSame(
            ['errors' => ['form' => ['general' => ['previewCssUrls' => ['Enter asset URLs as text, one per line.']]]]],
            $errors,
        );
    }

    public function testTooManyPreviewUrlsIsAnError(): void
    {
        $urls = implode("\n", array_map(static fn (int $i) => "https://example.com/{$i}.css", range(1, 21)));

        $errors = FormSavePayloadGuard::guard($this->payload(['previewCssUrls' => $urls]), true, $this->existing());

        self::assertSame(['Enter no more than 20 asset URLs per field.'], $errors['errors']['form']['general']['previewCssUrls']);
    }

    public function testNonAdminCannotChangePreviewUrls(): void
    {
        $this->expectException(FormSaveRejectedException::class);
        $this->expectExceptionCode(403);
        $this->expectExceptionMessage('Only a Craft administrator can change preview asset URLs');

        FormSavePayloadGuard::guard(
            $this->payload(['previewCssUrls' => 'https://example.com/new.css']),
            false,
            $this->existing(['previewCssUrls' => 'https://example.com/old.css']),
        );
    }

    public function testNonAdminMayResubmitUnchangedPreviewUrlsAndKeepsEmbedFlag(): void
    {
        $data = $this->payload(['previewCssUrls' => 'https://example.com/old.css', 'allowHtmlEmbeds' => true]);

        $errors = FormSavePayloadGuard::guard(
            $data,
            false,
            $this->existing(['previewCssUrls' => 'https://example.com/old.css', 'allowHtmlEmbeds' => true]),
        );

        self::assertNull($errors);
        self::assertTrue($data->form->settings->general->allowHtmlEmbeds);
    }

    public function testNonAdminOmittingPreviewUrlsInheritsExisting(): void
    {
        $data = $this->payload(['allowHtmlEmbeds' => false]);

        self::assertNull(FormSavePayloadGuard::guard($data, false, $this->existing(['previewJsUrls' => 'https://example.com/a.js'])));
        self::assertSame('https://example.com/a.js', $data->form->settings->general->previewJsUrls);
        self::assertSame('', $data->form->settings->general->previewCssUrls);
    }

    public function testNonAdminCannotEnableEmbed(): void
    {
        $this->expectException(FormSaveRejectedException::class);
        $this->expectExceptionCode(403);
        $this->expectExceptionMessage('Only a Craft administrator can change HTML embed access');

        FormSavePayloadGuard::guard($this->payload(['allowHtmlEmbeds' => true]), false, $this->existing(['allowHtmlEmbeds' => false]));
    }

    public function testNonAdminCannotEnableEmbedOnNewForm(): void
    {
        $this->expectException(FormSaveRejectedException::class);
        $this->expectExceptionCode(403);

        FormSavePayloadGuard::guard($this->payload(['allowHtmlEmbeds' => true]), false, static fn () => null);
    }

    public function testNonAdminMissingEmbedFlagIsForcedToStoredValue(): void
    {
        $data = $this->payload(['handle' => 'contact']);

        self::assertNull(FormSavePayloadGuard::guard($data, false, $this->existing(['allowHtmlEmbeds' => true])));
        self::assertTrue($data->form->settings->general->allowHtmlEmbeds);

        $newForm = $this->payload([]);
        self::assertNull(FormSavePayloadGuard::guard($newForm, false));
        self::assertFalse($newForm->form->settings->general->allowHtmlEmbeds);
    }

    public function testNonAdminWithoutGeneralSettingsIsBadRequest(): void
    {
        foreach ([new \stdClass(), (object) ['form' => (object) ['settings' => new \stdClass()]], null] as $data) {
            try {
                FormSavePayloadGuard::guard($data, false);
                self::fail('Expected rejection');
            } catch (FormSaveRejectedException $exception) {
                self::assertSame(400, $exception->getCode());
                self::assertSame('Form settings are required', $exception->getMessage());
            }
        }
    }

    public function testAdminWithoutGeneralSettingsPasses(): void
    {
        self::assertNull(FormSavePayloadGuard::guard(new \stdClass(), true));
    }

    public function testExistingSettingsAreLoadedLazilyAndOnce(): void
    {
        $calls = 0;
        $loader = static function () use (&$calls): object {
            ++$calls;

            return (object) [];
        };

        // Admin without preview keys still resolves defaults for both keys, but only loads once.
        FormSavePayloadGuard::guard($this->payload(['handle' => 'x']), true, $loader);
        self::assertSame(1, $calls);

        $calls = 0;
        FormSavePayloadGuard::guard(new \stdClass(), true, $loader);
        self::assertSame(0, $calls);
    }

    private function payload(array $general): \stdClass
    {
        return json_decode(json_encode(['form' => ['settings' => ['general' => (object) $general]]]), false);
    }

    private function existing(array $general = []): callable
    {
        return static fn (): object => (object) $general;
    }
}
