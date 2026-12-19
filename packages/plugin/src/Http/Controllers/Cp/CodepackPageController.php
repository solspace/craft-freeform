<?php

namespace Solspace\Freeform\Http\Controllers\Cp;

use CraftCms\Cms\Http\Responses\CpScreenResponse;
use CraftCms\Cms\Support\Facades\Path;
use CraftCms\Cms\Support\Facades\Template;
use CraftCms\Cms\View\TemplateMode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Solspace\Freeform\Http\Controllers\Concerns\AuthorizesFreeformRequests;
use Solspace\Freeform\Http\Controllers\Concerns\ReadsRequestBody;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Http\Controllers\Cp\Concerns\RendersCpTemplates;
use Solspace\Freeform\Library\Codepack\CodePack;
use Solspace\Freeform\Library\Codepack\Exceptions\FileObject\FileObjectException;
use Solspace\Freeform\Library\Codepack\Exceptions\Manifest\ManifestNotPresentException;
use Solspace\Freeform\Library\Resources\CodepackLegacyAsset;
use Solspace\Freeform\Library\Resources\Craft6CpLegacyAsset;
use Solspace\Freeform\Library\Resources\SoftAssetRegistrar;
use Solspace\Freeform\Services\SettingsService;
use Symfony\Component\Filesystem\Exception\IOExceptionInterface;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * Native Craft 6 CP: Demo Templates / CodePack.
 *
 * Port of Yii `CodepackController`:
 *
 *  GET …/settings/demo-templates → {@see self::listContents()}
 *  POST …/settings/demo-templates/install → {@see self::install()}
 *  POST …/settings/demo-templates/check-destination → {@see self::checkDestination()}
 *
 * codepack + Craft6 layout assets via {@see SoftAssetRegistrar}.
 */
final class CodepackPageController
{
    use AuthorizesFreeformRequests;
    use ReadsRequestBody;
    use RendersCpTemplates;
    use RespondsWithSerializedJson;

    public const FLASH_VAR_KEY = 'codepack_prefix';

    public const PREFIX_PATTERN = '/^[\pL\pN][\pL\pN._-]*$/u';

    public function __construct(
        private readonly SettingsService $settings,
    ) {}

    public function listContents(): CpScreenResponse|Response
    {
        $this->requireSettingsAccess();
        SoftAssetRegistrar::register(Craft6CpLegacyAsset::class, CodepackLegacyAsset::class);

        $codePack = $this->codePackOrMissing();
        if (!$codePack instanceof CodePack) {
            return $codePack;
        }

        $postInstallPrefix = session()->pull(self::FLASH_VAR_KEY);
        if ($postInstallPrefix) {
            return $this->renderCpScreen('freeform/codepack/_post_install', [
                'codePack' => $codePack,
                'prefix' => CodePack::getCleanPrefix($postInstallPrefix),
            ]);
        }

        $readOnly = !$this->settings->isAllowAdminEdit();

        return $this->renderCpScreen('freeform/codepack', [
            'codePack' => $codePack,
            'prefix' => 'freeform-demo',
            'readOnly' => $readOnly,
            'templatesExist' => $this->templatesDirectoryExists('freeform-demo'),
        ]);
    }

    public function install(Request $request): CpScreenResponse|JsonResponse|RedirectResponse|Response
    {
        $this->requireSettingsAccess();

        if (!$this->settings->isAllowAdminEdit()) {
            throw new AccessDeniedHttpException('Changes to these settings aren’t permitted in this environment.');
        }

        $post = $this->body($request);
        $prefix = self::postedPrefix($post['prefix'] ?? null);
        $codePack = $this->codePackOrMissing();
        if (!$codePack instanceof CodePack) {
            return $codePack;
        }

        try {
            $codePack->install($prefix);
        } catch (FileObjectException|IOExceptionInterface $exception) {
            $message = strip_tags(str_replace('<br>', ' ', $exception->getMessage()));
            if ($this->wantsJson($request)) {
                return $this->jsonPayload(['success' => false, 'message' => $message]);
            }

            SoftAssetRegistrar::register(Craft6CpLegacyAsset::class, CodepackLegacyAsset::class);

            return $this->renderCpScreen('freeform/codepack', [
                'codePack' => $codePack,
                'prefix' => $prefix,
                'exceptionMessage' => $message,
                'readOnly' => false,
                'templatesExist' => $this->templatesDirectoryExists($prefix),
            ]);
        }

        if ($this->wantsJson($request)) {
            $html = Template::renderTemplate('freeform/codepack/_success', [
                'codePack' => $codePack,
                'prefix' => $prefix,
            ], TemplateMode::Cp);

            return $this->jsonPayload(['success' => true, 'html' => $html]);
        }

        session()->flash(self::FLASH_VAR_KEY, $prefix);

        return $this->redirectAfterSave($post['redirect'] ?? null, 'freeform/settings/demo-templates');
    }

    public function checkDestination(Request $request): JsonResponse
    {
        $this->requireSettingsAccess();

        $prefix = self::postedPrefix($this->body($request)['prefix'] ?? null);

        return $this->jsonPayload([
            'templatesExist' => $this->templatesDirectoryExists($prefix),
        ]);
    }

    public static function postedPrefix(mixed $prefix): string
    {
        if (!\is_string($prefix) || !preg_match(self::PREFIX_PATTERN, $prefix)) {
            throw new BadRequestHttpException(\CraftCms\Cms\t('Enter a folder name using letters, numbers, hyphens, underscores, or dots. Start with a letter or number.', [], 'freeform'));
        }

        return $prefix;
    }

    private function codePackOrMissing(): CodePack|CpScreenResponse|Response
    {
        try {
            return new CodePack(\dirname(__DIR__, 3).'/codepack');
        } catch (ManifestNotPresentException) {
            SoftAssetRegistrar::register(Craft6CpLegacyAsset::class, CodepackLegacyAsset::class);

            return $this->renderCpScreen('freeform/codepack/_no_codepacks');
        }
    }

    private function templatesDirectoryExists(string $prefix): bool
    {
        $directory = Path::siteTemplates().'/'.$prefix;
        clearstatcache(true, $directory);

        return is_dir($directory);
    }

    private function wantsJson(Request $request): bool
    {
        return $request->ajax()
            || str_contains((string) $request->header('Accept'), 'application/json');
    }
}
