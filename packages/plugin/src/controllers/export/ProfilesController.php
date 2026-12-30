<?php

namespace Solspace\Freeform\controllers\export;

use craft\helpers\Cp;
use craft\helpers\UrlHelper;
use Solspace\Freeform\Controllers\BaseController;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Library\Helpers\SitesHelper;
use Solspace\Freeform\Models\Pro\ExportProfileModel;
use Solspace\Freeform\Resources\Bundles\ExportProfileBundle;
use Solspace\Freeform\Resources\Bundles\SettingsBundle;
use yii\web\HttpException;
use yii\web\Response;

class ProfilesController extends BaseController
{
    public function actionIndex(): Response
    {
        PermissionHelper::requirePermission(Freeform::PERMISSION_EXPORT_PROFILES_ACCESS);
        $this->view->registerAssetBundle(SettingsBundle::class);

        $site = SitesHelper::getCurrentCpSite();
        $sites = SitesHelper::getEditableSites();
        $exportProfileService = $this->getExportProfileService();
        $formIds = $exportProfileService->getReadableFormIds();

        $forms = $this->getFormsService()->getAllForms(sites: $site?->handle);
        $forms = array_filter($forms, static fn (Form $form) => \in_array($form->getId(), $formIds));

        $exportProfiles = $exportProfileService->getAllProfiles();

        $exportProfiles = array_filter(
            $exportProfiles,
            static fn (ExportProfileModel $profile) => \in_array($profile->formId, $formIds)
        );

        $crumbs = [
            ['label' => Freeform::getInstance()->name, 'url' => UrlHelper::cpUrl('freeform')],
            ['label' => Freeform::t('Export'), 'url' => UrlHelper::cpUrl('freeform/export/profiles')],
            ['label' => Freeform::t('Profiles'), 'url' => UrlHelper::cpUrl('freeform/export/profiles')],
        ];

        if ($site && \Craft::$app->getIsMultiSite()) {
            array_unshift($crumbs, [
                'id' => 'site-crumb',
                'icon' => Cp::earthIcon(),
                'label' => \Craft::t('site', $site->name),
                'menu' => [
                    'label' => \Craft::t('site', 'Select site'),
                    'items' => Cp::siteMenuItems($sites, $site),
                ],
            ]);
        }

        return $this->renderTemplate(
            'freeform/export/profiles',
            [
                'exportProfiles' => $exportProfiles,
                'exporters' => $exportProfileService->getExporterTypes(),
                'selectedSite' => $site,
                'selectableSites' => $sites,
                'forms' => $forms,
                'crumbs' => $crumbs,
                'showSiteMenu' => true,
            ]
        );
    }

    public function actionCreate(string $formHandle): Response
    {
        PermissionHelper::requirePermission(Freeform::PERMISSION_EXPORT_PROFILES_MANAGE);

        $form = $this->getFormsService()->getFormByHandle($formHandle);
        if (!$form) {
            throw new HttpException(
                404,
                Freeform::t('Form with handle {handle} not found'),
                ['handle' => $formHandle]
            );
        }

        $this->getExportProfileService()->requireReadableForm($form->getId());
        $profile = ExportProfileModel::create($form);

        return $this->renderEditForm($profile, Freeform::t('Create a new Export Profile'));
    }

    public function actionEdit(int $id): Response
    {
        PermissionHelper::requirePermission(Freeform::PERMISSION_EXPORT_PROFILES_MANAGE);

        $profile = $this->getReadableProfile($id);

        return $this->renderEditForm($profile, $profile->name);
    }

    public function actionSave(): Response
    {
        PermissionHelper::requirePermission(Freeform::PERMISSION_EXPORT_PROFILES_MANAGE);
        $this->requirePostRequest();

        $post = \Craft::$app->request->post();

        $formId = (int) \Craft::$app->request->getRequiredBodyParam('formId');
        $this->getExportProfileService()->requireReadableForm($formId);
        $form = $this->getFormsService()->getFormById($formId);

        if (!$form) {
            throw new HttpException(404, Freeform::t('Form with ID {id} not found', ['id' => $formId]));
        }

        $profileId = \Craft::$app->request->post('profileId');
        $profile = null === $profileId ? ExportProfileModel::create($form) : $this->getReadableProfile((int) $profileId);
        $profile->formId = $formId;
        unset($post['id'], $post['formId']);

        if (\array_key_exists('allowedExportTypes', $post) && !\is_array($post['allowedExportTypes'])) {
            $post['allowedExportTypes'] = [];
        }
        $post['filters'] = \is_array($post['filters'] ?? null) ? $post['filters'] : [];
        $profile->setAttributes($post);

        $profile->fields = $post['fieldSettings'];

        if ($this->getExportProfileService()->save($profile)) {
            // Return JSON response if the request is an AJAX request
            if (\Craft::$app->request->isAjax) {
                return $this->asJson(['success' => true]);
            }

            \Craft::$app->session->setSuccess(Freeform::t('Export Profile saved.'));
            \Craft::$app->session->setFlash(Freeform::t('Export Profile saved.'), true);

            return $this->redirectToPostedUrl($profile);
        }

        // Return JSON response if the request is an AJAX request
        if (\Craft::$app->request->isAjax) {
            return $this->asJson(['success' => false]);
        }

        \Craft::$app->session->setError(Freeform::t('Export Profile not saved.'));

        return $this->renderEditForm($profile, $profile->name ?? '');
    }

    public function actionDelete(): Response
    {
        $this->requirePostRequest();
        PermissionHelper::requirePermission(Freeform::PERMISSION_EXPORT_PROFILES_MANAGE);

        $profile = $this->getReadableProfile((int) \Craft::$app->request->getRequiredBodyParam('id'));
        $this->getExportProfileService()->deleteById($profile->id);

        return $this->asJson(['success' => true]);
    }

    public function actionExport(): void
    {
        PermissionHelper::requirePermission(Freeform::PERMISSION_EXPORT_PROFILES_ACCESS);

        $this->requirePostRequest();

        $profileId = \Craft::$app->request->post('profileId');
        $type = \Craft::$app->request->post('type');

        $exportProfilesService = $this->getExportProfileService();

        $profile = $this->getReadableProfile((int) $profileId, currentSite: true);

        $form = $profile->getForm();
        if (!$form) {
            throw new HttpException(404, Freeform::t('The form associated with this export profile was not found.'));
        }

        $exporter = $exportProfilesService->createProfileExporter((string) $type, $profile);

        $exportProfilesService->export($exporter, $form);
    }

    private function renderEditForm(ExportProfileModel $model, string $title): Response
    {
        $this->view->registerAssetBundle(ExportProfileBundle::class);

        $title .= " ({$model->getForm()->getName()})";

        return $this->renderTemplate(
            'freeform/export/profiles/edit',
            [
                'profile' => $model,
                'title' => $title,
                'formOptionList' => array_intersect_key(
                    $this->getFormsService()->getAllFormNames(),
                    array_flip($this->getExportProfileService()->getReadableFormIds()),
                ),
                'statuses' => $this->getStatusesService()->getAllStatuses(),
                'continueEditingUrl' => 'freeform/export/profiles/{id}',
                'crumbs' => [
                    ['label' => 'Freeform', 'url' => UrlHelper::cpUrl('freeform')],
                    [
                        'label' => Freeform::t('Export Profiles'),
                        'url' => UrlHelper::cpUrl('freeform/export/profiles'),
                    ],
                ],
            ]
        );
    }

    private function getReadableProfile(int $id, bool $currentSite = false): ExportProfileModel
    {
        $service = $this->getExportProfileService();
        $profile = $service->getProfileById($id);
        if (!$profile) {
            throw new HttpException(404, Freeform::t('Profile with ID {id} not found', ['id' => $id]));
        }

        $service->requireReadableForm($profile->formId, $currentSite);

        return $profile;
    }
}
