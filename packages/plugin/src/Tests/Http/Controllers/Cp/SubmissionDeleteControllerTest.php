<?php

namespace Solspace\Freeform\Tests\Http\Controllers\Cp;

use CraftCms\Cms\Element\Elements;
use CraftCms\Cms\Plugin\Plugins;
use CraftCms\Cms\Translation\I18N;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Http\Controllers\Cp\SubmissionsPageController;
use Solspace\Freeform\migrations\Install;
use Solspace\Freeform\Services\FormsService;
use Solspace\Freeform\Services\Integrations\IntegrationsService;
use Solspace\Freeform\Services\Pro\ExportProfilesService;
use Solspace\Freeform\Services\SpamSubmissionsService;
use Solspace\Freeform\Services\StatusesService;
use Solspace\Freeform\Services\SubmissionsService;
use Solspace\Freeform\Services\SubmissionUndoService;
use Solspace\Freeform\Tests\Helpers\UsesCraft6Container;

#[CoversClass(SubmissionsPageController::class)]
class SubmissionDeleteControllerTest extends TestCase
{
    use UsesCraft6Container;

    public function testDeleteFormatsArrayIdsSafelyWhenNoSubmissionMatches(): void
    {
        foreach (['users', 'sites', 'assets', 'elements', 'elements_sites'] as $table) {
            Schema::create($table, static function (Blueprint $tableSchema): void {
                $tableSchema->integer('id', true);
                $tableSchema->integer('elementId')->nullable();
                $tableSchema->integer('siteId')->nullable();
                $tableSchema->integer('draftId')->nullable();
                $tableSchema->integer('revisionId')->nullable();
                $tableSchema->string('type')->nullable();
                $tableSchema->boolean('enabled')->default(true);
                $tableSchema->boolean('archived')->default(false);
                $tableSchema->dateTime('dateDeleted')->nullable();
            });
        }
        (new Install())->up();

        $elements = $this->createStub(Elements::class);
        $elements->method('getPlaceholderElements')->willReturn([]);
        app()->instance(Elements::class, $elements);

        $plugins = $this->createStub(Plugins::class);
        $plugins->method('isPluginInstalled')->willReturn(false);
        $plugins->method('isPluginEnabled')->willReturn(false);
        app()->instance(Plugins::class, $plugins);

        // Mirror Craft 6 / Yiisoft IntlMessageFormatter, which throws if any translation placeholder is non-scalar.
        app()->instance(I18N::class, new class {
            public function translate(string|\Stringable|null $message, array $parameters = []): string
            {
                $replace = [];
                foreach ($parameters as $key => $value) {
                    if (!\is_scalar($value) && !$value instanceof \Stringable) {
                        throw new \InvalidArgumentException("Translation parameter '{$key}' must be scalar.");
                    }
                    $replace['{'.$key.'}'] = (string) $value;
                }

                return strtr((string) ($message ?? ''), $replace);
            }
        });

        $controller = new SubmissionsPageController(
            $this->createStub(SubmissionsService::class),
            $this->createStub(SpamSubmissionsService::class),
            $this->createStub(FormsService::class),
            $this->createStub(StatusesService::class),
            $this->createStub(SubmissionUndoService::class),
            $this->createStub(ExportProfilesService::class),
            $this->createStub(IntegrationsService::class),
        );

        $request = Request::create('/admin/freeform/submissions/delete', 'POST', content: json_encode(['id' => [4872, 4873]]));
        $request->headers->set('Content-Type', 'application/json');

        $response = $controller->delete($request);
        $payload = json_decode((string) $response->getContent(), true);

        self::assertSame(404, $response->getStatusCode());
        self::assertFalse($payload['success']);
        self::assertSame('Submission with ID 4872, 4873 not found', $payload['message']);
    }
}
