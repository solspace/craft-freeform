<?php

namespace Solspace\Freeform\Bundles\Mcp;

use CraftCms\Cms\Mcp\McpActor;
use CraftCms\Cms\Site\Data\Site;
use CraftCms\Cms\Support\Facades\Sites;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Mcp\Exception\ToolCallException;
use Solspace\Freeform\Bundles\Form\Limiting\LimitedUsers\LimitedUserChecker;
use Solspace\Freeform\Events\Forms\AfterSavePersistFormEvent;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Library\Helpers\SitesHelper;
use Solspace\Freeform\Records\Form\FormSiteRecord;
use Solspace\Freeform\Records\FormRecord;
use Solspace\Freeform\Services\FormMergeService;

use function CraftCms\Cms\craftAuth;

final class Access
{
    public static function run(string $permission, callable $operation): array
    {
        $user = app(McpActor::class)->user();
        if (!$user || !$user->can('accessCp') || !$user->can('accessPlugin-freeform') || !$user->can($permission)) {
            throw new ToolCallException('You do not have access to this Freeform capability.');
        }

        $guard = craftAuth();
        $previous = $guard->user();
        $guard->setUser($user);
        Sites::refreshSites();

        try {
            return PermissionHelper::asAuthenticatedUser($operation);
        } catch (\InvalidArgumentException $exception) {
            throw new ToolCallException($exception->getMessage());
        } finally {
            if ($previous) {
                $guard->setUser($previous);
            } else {
                $guard->forgetUser();
            }
            Sites::refreshSites();
        }
    }

    public static function site(string $handle): Site
    {
        if (!SitesHelper::isEnabled() && $handle !== Sites::getPrimarySite()->handle) {
            throw new ToolCallException('Use the primary site when Freeform Site-Aware Forms is disabled.');
        }

        foreach (SitesHelper::getEditableSites() as $site) {
            if ($site->handle === $handle) {
                return $site;
            }
        }

        throw new ToolCallException('Choose a Craft site you can edit. Use freeform.sites.list to discover sites.');
    }

    public static function form(string $handle, Site $site, bool $submissions = false): Form
    {
        $forms = Freeform::getInstance()->forms;
        $form = $forms->getFormByHandle($handle, SitesHelper::isEnabled() ? $site->handle : null);

        if (!$form || $form->getDateArchived() || ($submissions
            ? !\in_array($form->getId(), array_map('intval', $forms->getAllowedReadFormIds()), true)
            : !self::canManage($form))) {
            throw new ToolCallException('Form not found or unavailable for this site and account.');
        }

        return $form;
    }

    public static function canManage(Form $form): bool
    {
        $permission = Freeform::PERMISSION_FORMS_MANAGE;

        return PermissionHelper::checkPermission($permission)
            || PermissionHelper::checkPermission(PermissionHelper::prepareNestedPermission($permission, $form->getId()));
    }

    public static function requireEditorOption(string $path, ?string $includes = null): void
    {
        if (!app(LimitedUserChecker::class)->can($path, $includes)) {
            throw new ToolCallException('This operation is disabled by your Freeform Limited Users profile.');
        }
    }

    public static function requireAllFormSites(Form $form): void
    {
        if (!SitesHelper::isEnabled()) {
            return;
        }

        $siteIds = FormSiteRecord::find()->select('siteId')->where(['formId' => $form->getId()])->column();
        $siteIds = $siteIds ?: Sites::getAllSiteIds()->all();
        if (array_diff($siteIds, SitesHelper::getEditableSiteIds() ?? [])) {
            throw new ToolCallException('Editing shared settings requires access to every site using this form.');
        }
    }

    public static function recordChange(Form $form): void
    {
        $record = FormRecord::findOne($form->getId());
        if (!$record) {
            throw new ToolCallException('The form no longer exists.');
        }

        $record->updatedByUserId = craftAuth()->id();
        $record->dateUpdated = new \DateTime();
        if (!$record->save(false, ['updatedByUserId', 'dateUpdated'])) {
            throw new ToolCallException('The form could not be updated.');
        }
    }

    public static function afterSave(Form $form): void
    {
        $plugin = Freeform::getInstance();
        $plugin->forms->clearFormCache();
        $plugin->formLayouts->clearCache();
        $updated = $plugin->forms->getFormById($form->getId(), site: $form->getSiteHandle());
        app(FreeformDispatcher::class)->dispatch(
            (new AfterSavePersistFormEvent((object) ['form' => (object) []], $form->getId()))->setForm($updated ?? $form),
        );
    }

    public static function withLayoutLock(int $id, callable $operation): array
    {
        $lock = Cache::lock(FormMergeService::layoutLock($id), 300);
        if (!$lock->get()) {
            throw new ToolCallException('This form is being updated. Try again.');
        }

        try {
            Freeform::getInstance()->forms->clearFormCache();
            Freeform::getInstance()->formLayouts->clearCache();

            return $operation();
        } finally {
            $lock->release();
        }
    }

    public static function editForm(string $handle, string $siteHandle, callable $operation): array
    {
        return self::run(Freeform::PERMISSION_FORMS_ACCESS, static function () use ($handle, $siteHandle, $operation): array {
            $site = self::site($siteHandle);
            $id = self::form($handle, $site)->getId();

            return self::withLayoutLock($id, static function () use ($handle, $site, $id, $operation): array {
                $form = self::form($handle, $site);
                if ($form->getId() !== $id) {
                    throw new ToolCallException('The target form changed. Read it again before editing.');
                }
                self::requireAllFormSites($form);

                $result = DB::transaction(static function () use ($form, $operation): array {
                    $result = $operation($form);
                    self::recordChange($form);

                    return $result;
                });
                self::afterSave($form);

                return $result;
            });
        });
    }

    public static function text(mixed $value, int $max, bool $required = false): string
    {
        if (!\is_string($value) || mb_strlen($value) > $max || trim(strip_tags($value)) !== trim($value)
            || str_contains($value, '{{') || str_contains($value, '{%') || str_contains($value, '{#')
            || ($required && '' === trim($value))) {
            throw new ToolCallException(Freeform::t('Use plain text of at most {max} characters.', ['max' => $max]));
        }

        return trim($value);
    }
}
