<?php

namespace Solspace\Freeform\Services\Pro;

use Carbon\Carbon;
use craft\elements\User;
use craft\models\Site;
use Solspace\Freeform\Events\Export\Notifications\DeleteEvent;
use Solspace\Freeform\Events\Export\Notifications\SaveEvent;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Library\Helpers\SitesHelper;
use Solspace\Freeform\Library\Templates\AdvancedTwig;
use Solspace\Freeform\Library\Templates\BasicTwig;
use Solspace\Freeform\Library\Templates\FormTemplateTwig;
use Solspace\Freeform\Library\Templates\TwigDiagnostics;
use Solspace\Freeform\Models\Pro\ExportProfileModel;
use Solspace\Freeform\Records\Pro\ExportNotificationRecord;
use Twig\Error\Error as TwigError;
use yii\base\Component;

class ExportNotificationsService extends Component
{
    public const EVENT_BEFORE_SAVE = 'beforeSave';
    public const EVENT_AFTER_SAVE = 'afterSave';
    public const EVENT_BEFORE_DELETE = 'beforeDelete';
    public const EVENT_AFTER_DELETE = 'afterDelete';

    /**
     * @return ExportNotificationRecord[]
     */
    public function getAll(): array
    {
        return ExportNotificationRecord::find()->all();
    }

    public function getAllById(): array
    {
        return ExportNotificationRecord::find()
            ->indexBy('id')
            ->asArray()
            ->all()
        ;
    }

    public function getAllNamesById(): array
    {
        return ExportNotificationRecord::find()
            ->select('name')
            ->indexBy('id')
            ->asArray()
            ->column()
        ;
    }

    public function getById(?int $id = null, bool $forUpdate = false): ?ExportNotificationRecord
    {
        if ($forUpdate) {
            return ExportNotificationRecord::findBySql(
                'SELECT * FROM '.ExportNotificationRecord::TABLE.' WHERE [[id]] = :id FOR UPDATE',
                [':id' => $id],
            )->one();
        }

        return ExportNotificationRecord::findOne(['id' => $id]);
    }

    public function save(ExportNotificationRecord $record): bool
    {
        if ($record->validate()) {
            $profile = $record->getProfile();
            $site = SitesHelper::getCurrentCpSite() ?? \Craft::$app->getSites()->getCurrentSite();
            $user = \Craft::$app->getUser()->getIdentity();
            $form = $profile?->formId && $user instanceof User ? $this->getFormForUser($user, $profile->formId, $site) : null;
            if (!$form) {
                $record->addError('profileId', Freeform::t('You need permission to read this form’s submissions for the selected site.'));
            } else {
                $this->validateTemplateFields($record, $this->getTemplateContext($profile, $form));
            }
        }

        $beforeSaveEvent = new SaveEvent($record);
        $this->trigger(self::EVENT_BEFORE_SAVE, $beforeSaveEvent);

        if ($beforeSaveEvent->isValid && !$record->hasErrors()) {
            $record->save(false);
            $this->trigger(self::EVENT_AFTER_SAVE, new SaveEvent($record));

            return true;
        }

        return false;
    }

    public function getTemplateContext(ExportProfileModel $profile, Form $form): array
    {
        $date = new \DateTimeImmutable('now', new \DateTimeZone(\Craft::$app->getTimeZone()));

        return [
            'form' => $form,
            'profile' => array_intersect_key(get_object_vars($profile), array_flip(TwigDiagnostics::EXPORT_PROFILE_PROPERTIES)),
            'date' => ['toDateString' => $date->format('Y-m-d')],
        ];
    }

    /** @return \Closure(?string, bool=): string */
    public function getTemplateRenderer(ExportNotificationRecord $record, ExportProfileModel $profile, Form $form): \Closure
    {
        $restrictedContext = $this->getTemplateContext($profile, $form);
        $advancedContext = $record->allowAdvancedTwig ? ['form' => $form, 'profile' => $profile, 'date' => new Carbon()] : null;

        return static function (?string $source, bool $escapeHtml = false) use ($restrictedContext, $advancedContext): string {
            $source ??= '';
            if (null !== $advancedContext && !BasicTwig::isBasic($source)) {
                return Freeform::getInstance()->mailer->renderString($source, $advancedContext);
            }

            return FormTemplateTwig::render($source, $restrictedContext, $escapeHtml);
        };
    }

    public function deleteById(int $id): bool
    {
        $record = $this->getById($id);
        if (!$record) {
            return false;
        }

        $beforeDeleteEvent = new DeleteEvent($record);
        $this->trigger(self::EVENT_BEFORE_DELETE, $beforeDeleteEvent);

        if (!$beforeDeleteEvent->isValid) {
            return false;
        }

        $record->delete();
        $this->trigger(self::EVENT_AFTER_DELETE, new DeleteEvent($record));

        return true;
    }

    private function validateTemplateFields(ExportNotificationRecord $record, array $context): void
    {
        $advanced = (bool) $record->allowAdvancedTwig;
        $canEditAdvanced = $advanced && AdvancedTwig::canEditSource();
        foreach (ExportNotificationRecord::TEMPLATE_FIELDS as $field) {
            $source = $record->getAttribute($field);
            if (null !== $source && !\is_string($source)) {
                $record->addError($field, Freeform::t('Enter the template source as text.'));

                continue;
            }

            if ($advanced) {
                $saved = $record->getOldAttribute($field);

                try {
                    $source = BasicTwig::prepare($saved, $source, $canEditAdvanced, templateContext: 'export');
                    $record->setAttribute($field, $source);
                } catch (\DomainException $exception) {
                    if (BasicTwig::requiresAdvancedTemplateEditing($saved, 'export')) {
                        $record->setAttribute($field, $saved);
                    }
                    $record->addError($field, Freeform::t($exception->getMessage()));

                    continue;
                }

                if (null === $source || !BasicTwig::isBasic($source)) {
                    continue;
                }
            }

            $errors = BasicTwig::getSandboxErrors($source ?? '', 'export', includeLineNumbers: 'message' === $field);
            if ($errors) {
                $record->addErrors([$field => $errors]);

                continue;
            }

            try {
                FormTemplateTwig::render($source ?? '', $context);
            } catch (TwigError) {
                $record->addError($field, Freeform::t('This template contains unsupported Twig. Use the form, profile, and date values.'));
            }
        }
    }

    private function getFormForUser(User $user, int $formId, Site $site): ?Form
    {
        if (
            User::STATUS_ACTIVE !== $user->getStatus() || $user->locked
            || !$user->can('accessCp')
            || !$user->can('accessPlugin-freeform')
            || !$user->can(Freeform::PERMISSION_EXPORT_NOTIFICATIONS_MANAGE)
            || (\Craft::$app->getIsMultiSite() && !$user->can('editSite:'.$site->uid))
        ) {
            return null;
        }

        foreach ([Freeform::PERMISSION_SUBMISSIONS_READ, Freeform::PERMISSION_SUBMISSIONS_MANAGE] as $permission) {
            if ($user->can($permission) || $user->can(PermissionHelper::prepareNestedPermission($permission, $formId))) {
                return Freeform::getInstance()->forms->getFormById($formId, SitesHelper::isEnabled() ? $site->handle : null);
            }
        }

        return null;
    }
}
