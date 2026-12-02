<?php

namespace Solspace\Freeform\Http\Controllers\Api\Templates;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Http\Controllers\Concerns\AuthorizesFreeformRequests;
use Solspace\Freeform\Http\Controllers\Concerns\ReadsRequestBody;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Library\Codepack\TemplateReplacer;
use Solspace\Freeform\Services\SettingsService;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * Native Craft 6 CP endpoint — copy a bundled sample formatting template into the site's template directory
 * Legacy Yii: `POST freeform/api/templates/demo` (`template`, `name`) → 201 `{folder}`.
 *
 * Same gates and validation as Yii `api/templates/DemoController::post()`: `SETTINGS_ACCESS`, admin edits
 * enabled, a configured Formatting Templates directory, a known sample, and a safe name. The 403 / 400 messages
 * are unchanged.
 */
final class DemoTemplateController
{
    use AuthorizesFreeformRequests;
    use ReadsRequestBody;
    use RespondsWithSerializedJson;

    public const NAME_PATTERN = '/^[a-zA-Z0-9][a-zA-Z0-9 _-]{0,79}$/D';

    public function __construct(
        private readonly SettingsService $settings,
    ) {}

    public function __invoke(Request $request): Response
    {
        $this->requireFreeformPermission(Freeform::PERMISSION_SETTINGS_ACCESS);

        if (!$this->settings->isAllowAdminEdit()) {
            throw new AccessDeniedHttpException('Formatting templates cannot be changed.');
        }

        $directory = $this->settings->getFormTemplateDirectory();
        if (!$directory) {
            throw new BadRequestHttpException('Choose an existing Formatting Templates directory first.');
        }

        $body = $this->body($request);

        $fileName = $body['template'] ?? null;
        $name = self::normalizeName($body['name'] ?? '');

        $sample = null;
        foreach ($this->settings->getSolspaceFormTemplates() as $candidate) {
            if ($candidate->getFileName() === $fileName) {
                $sample = $candidate;

                break;
            }
        }

        if (!$sample) {
            throw new BadRequestHttpException('Choose a valid sample formatting template.');
        }

        if (!self::isValidName($name)) {
            throw new BadRequestHttpException('Enter a name using letters, numbers, spaces, hyphens, or underscores.');
        }

        $replacer = new TemplateReplacer(
            $sample->getFileName(),
            $this->settings->getSolspaceFormTemplateDirectory(),
            $directory,
            self::slugify($name),
        );

        try {
            $folder = $replacer->replace();
        } catch (\InvalidArgumentException $exception) {
            throw new BadRequestHttpException($exception->getMessage(), $exception);
        }

        return $this->jsonPayload(['folder' => $folder], 201);
    }

    public static function normalizeName(mixed $name): string
    {
        return trim(\is_scalar($name) ? (string) $name : '');
    }

    public static function isValidName(string $name): bool
    {
        return 1 === preg_match(self::NAME_PATTERN, $name);
    }

    /**
     * Folder name derived from the display name: runs of non-alphanumerics collapse to a single dash.
     */
    public static function slugify(string $name): string
    {
        return strtolower(trim((string) preg_replace('/[^a-zA-Z0-9]+/', '-', $name), '-'));
    }
}
