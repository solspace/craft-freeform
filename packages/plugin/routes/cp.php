<?php

/**
 * Native Craft 6 CP routes for Freeform (HasRoutes).
 *
 * Loaded by CraftCms\Cms\Plugin\Concerns\HasRoutes from
 * dirname(plugin basePath)/routes/cp.php → packages/plugin/routes/cp.php.
 *
 * Prefixed with cpTrigger; middleware: web, craft, craft.cp, auth, can:accessCp.
 * Legacy Yii `freeform/api/...` routes remain until cutover.
 */

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Solspace\Freeform\Http\Controllers\Api\AbTests\AbTestsController;
use Solspace\Freeform\Http\Controllers\Api\ActivityAlertsController;
use Solspace\Freeform\Http\Controllers\Api\Ai\AiController;
use Solspace\Freeform\Http\Controllers\Api\AssetCardThumbnailController;
use Solspace\Freeform\Http\Controllers\Api\AssetsController;
use Solspace\Freeform\Http\Controllers\Api\AssetUrlsController;
use Solspace\Freeform\Http\Controllers\Api\AutosuggestBooleanEnvController;
use Solspace\Freeform\Http\Controllers\Api\AutosuggestEnvController;
use Solspace\Freeform\Http\Controllers\Api\ElementOptionTypesController;
use Solspace\Freeform\Http\Controllers\Api\Elements\AssetElementsController;
use Solspace\Freeform\Http\Controllers\Api\Elements\EntryElementsController;
use Solspace\Freeform\Http\Controllers\Api\Elements\GroupElementsController;
use Solspace\Freeform\Http\Controllers\Api\Elements\UserElementsController;
use Solspace\Freeform\Http\Controllers\Api\ElementStatusesController;
use Solspace\Freeform\Http\Controllers\Api\EntriesController;
use Solspace\Freeform\Http\Controllers\Api\Fields\FieldFavoritesController;
use Solspace\Freeform\Http\Controllers\Api\Fields\FieldsFormsController;
use Solspace\Freeform\Http\Controllers\Api\Fields\FieldTypeGroupsController;
use Solspace\Freeform\Http\Controllers\Api\FieldTypesController;
use Solspace\Freeform\Http\Controllers\Api\FieldTypeSectionsController;
use Solspace\Freeform\Http\Controllers\Api\FormCardPreferencesController;
use Solspace\Freeform\Http\Controllers\Api\FormCardsController;
use Solspace\Freeform\Http\Controllers\Api\FormCreationAvailabilityController;
use Solspace\Freeform\Http\Controllers\Api\FormDashboardWidgetsController;
use Solspace\Freeform\Http\Controllers\Api\FormDashboardWidgetsMutationsController;
use Solspace\Freeform\Http\Controllers\Api\FormDashboardWidgetsViewsController;
use Solspace\Freeform\Http\Controllers\Api\FormFieldsController;
use Solspace\Freeform\Http\Controllers\Api\FormGetOneController;
use Solspace\Freeform\Http\Controllers\Api\FormGroupsController;
use Solspace\Freeform\Http\Controllers\Api\FormGroupsMutationsController;
use Solspace\Freeform\Http\Controllers\Api\FormIntegrationsController;
use Solspace\Freeform\Http\Controllers\Api\FormLayoutController;
use Solspace\Freeform\Http\Controllers\Api\FormNotificationsController;
use Solspace\Freeform\Http\Controllers\Api\FormRulesController;
use Solspace\Freeform\Http\Controllers\Api\Forms\FormAiGenerationController;
use Solspace\Freeform\Http\Controllers\Api\Forms\FormBuilderController;
use Solspace\Freeform\Http\Controllers\Api\Forms\FormElementsController;
use Solspace\Freeform\Http\Controllers\Api\Forms\FormModalController;
use Solspace\Freeform\Http\Controllers\Api\Forms\FormPreviewController;
use Solspace\Freeform\Http\Controllers\Api\Forms\FormTranslationsController;
use Solspace\Freeform\Http\Controllers\Api\Forms\FormWizardController;
use Solspace\Freeform\Http\Controllers\Api\FormsActionsController;
use Solspace\Freeform\Http\Controllers\Api\FormSettingsNamespacesController;
use Solspace\Freeform\Http\Controllers\Api\FormsIndexController;
use Solspace\Freeform\Http\Controllers\Api\FormsSaveController;
use Solspace\Freeform\Http\Controllers\Api\IntegrationPropertiesController;
use Solspace\Freeform\Http\Controllers\Api\Integrations\CrmIntegrationsController;
use Solspace\Freeform\Http\Controllers\Api\Integrations\EmailMarketingIntegrationsController;
use Solspace\Freeform\Http\Controllers\Api\IntegrationsIndexController;
use Solspace\Freeform\Http\Controllers\Api\IntegrationsNavigationController;
use Solspace\Freeform\Http\Controllers\Api\IntegrationsSaveController;
use Solspace\Freeform\Http\Controllers\Api\IntegrationStatusController;
use Solspace\Freeform\Http\Controllers\Api\LimitedUsersController;
use Solspace\Freeform\Http\Controllers\Api\LimitedUsersSaveController;
use Solspace\Freeform\Http\Controllers\Api\ModalFormOptionsController;
use Solspace\Freeform\Http\Controllers\Api\NativeApiRoutes;
use Solspace\Freeform\Http\Controllers\Api\NotificationTemplateGetOneController;
use Solspace\Freeform\Http\Controllers\Api\NotificationTemplatesController;
use Solspace\Freeform\Http\Controllers\Api\NotificationTemplatesSaveController;
use Solspace\Freeform\Http\Controllers\Api\NotificationTypesController;
use Solspace\Freeform\Http\Controllers\Api\OptionsGenerateController;
use Solspace\Freeform\Http\Controllers\Api\PageButtonsTypeController;
use Solspace\Freeform\Http\Controllers\Api\PredefinedOptionTypesController;
use Solspace\Freeform\Http\Controllers\Api\SampleDataController;
use Solspace\Freeform\Http\Controllers\Api\SettingsNavigationController;
use Solspace\Freeform\Http\Controllers\Api\SettingsSaveController;
use Solspace\Freeform\Http\Controllers\Api\Setup\SetupGuideController;
use Solspace\Freeform\Http\Controllers\Api\StatusesController;
use Solspace\Freeform\Http\Controllers\Api\SubmissionsChartController;
use Solspace\Freeform\Http\Controllers\Api\Templates\DemoTemplateController;
use Solspace\Freeform\Http\Controllers\Api\Templates\NotificationSuggestionsController;
use Solspace\Freeform\Http\Controllers\Api\Templates\NotificationTemplateToolsController;
use Solspace\Freeform\Http\Controllers\Api\Templates\PdfTemplatesController;
use Solspace\Freeform\Http\Controllers\Api\Templates\WrappersController;
use Solspace\Freeform\Http\Controllers\Api\TwigDiagnosticsController;
use Solspace\Freeform\Http\Controllers\Backup\ExportController;
use Solspace\Freeform\Http\Controllers\Backup\ImportController;
use Solspace\Freeform\Http\Controllers\Backup\ImportExportNavigationController;
use Solspace\Freeform\Http\Controllers\Cp\ActivityPageController;
use Solspace\Freeform\Http\Controllers\Cp\AppShellPageController;
use Solspace\Freeform\Http\Controllers\Cp\CodepackPageController;
use Solspace\Freeform\Http\Controllers\Cp\DiagnosticsPageController;
use Solspace\Freeform\Http\Controllers\Cp\ExportPagesController;
use Solspace\Freeform\Http\Controllers\Cp\FormsPageController;
use Solspace\Freeform\Http\Controllers\Cp\IntegrationsAuthorizeController;
use Solspace\Freeform\Http\Controllers\Cp\McpFieldRemovalController;
use Solspace\Freeform\Http\Controllers\Cp\MergeController;
use Solspace\Freeform\Http\Controllers\Cp\NativeCpRoutes;
use Solspace\Freeform\Http\Controllers\Cp\NotificationsMigrationController;
use Solspace\Freeform\Http\Controllers\Cp\NotificationsPageController;
use Solspace\Freeform\Http\Controllers\Cp\NotificationsSenderController;
use Solspace\Freeform\Http\Controllers\Cp\OverviewController;
use Solspace\Freeform\Http\Controllers\Cp\PdfTemplatesPageController;
use Solspace\Freeform\Http\Controllers\Cp\QuickExportPageController;
use Solspace\Freeform\Http\Controllers\Cp\SecurityCheckupPageController;
use Solspace\Freeform\Http\Controllers\Cp\SettingsPageController;
use Solspace\Freeform\Http\Controllers\Cp\StatusesPageController;
use Solspace\Freeform\Http\Controllers\Cp\SubmissionRepliesController;
use Solspace\Freeform\Http\Controllers\Cp\SubmissionsIndexMutationsController;
use Solspace\Freeform\Http\Controllers\Cp\SubmissionsPageController;
use Solspace\Freeform\Http\Controllers\Cp\WidgetsRefreshController;
use Solspace\Freeform\Http\Controllers\FormMonitor\FormMonitorController;
use Solspace\Freeform\Http\Controllers\Integrations\GoogleSheetsController;
use Solspace\Freeform\Http\Controllers\Integrations\SupabaseController;
use Solspace\Freeform\Http\Controllers\OAuth\OAuth2AuthCallbackController;
use Solspace\Freeform\Http\Controllers\Payments\Stripe\FieldMappingController as StripeFieldMappingController;
use Solspace\Freeform\Http\Controllers\Surveys\ExportController as SurveyExportController;
use Solspace\Freeform\Http\Controllers\Surveys\SurveyPreferencesController;
use Solspace\Freeform\Http\Controllers\Surveys\SurveysController;
use Solspace\Freeform\Http\Controllers\Surveys\SurveySettingsController;
use Solspace\Freeform\Library\Cp\SettingsPageContext;

Route::prefix('freeform/api/native')->middleware('can:accessPlugin-freeform')->group(static function () {
    Route::post('twig/inspect', TwigDiagnosticsController::class)
        ->middleware('throttle:120,1')
        ->name('freeform.api.native.twig.inspect')
    ;

    Route::get('forms', FormsIndexController::class)
        ->name('freeform.api.native.forms')
    ;

    Route::get('forms/settings', FormSettingsNamespacesController::class)
        ->name('freeform.api.native.forms.settings')
    ;

    Route::get('forms/{id}', FormGetOneController::class)
        ->whereNumber('id')
        ->name('freeform.api.native.forms.get-one')
    ;

    Route::get('statuses', StatusesController::class)
        ->name('freeform.api.native.statuses')
    ;

    Route::get('fields/types', FieldTypesController::class)
        ->name('freeform.api.native.fields.types')
    ;

    Route::get('fields/types/sections', FieldTypeSectionsController::class)
        ->name('freeform.api.native.fields.types.sections')
    ;

    Route::get('notifications/types', NotificationTypesController::class)
        ->name('freeform.api.native.notifications.types')
    ;

    Route::get('types/page-buttons', PageButtonsTypeController::class)
        ->name('freeform.api.native.types.page-buttons')
    ;

    Route::get('settings/navigation', SettingsNavigationController::class)
        ->name('freeform.api.native.settings.navigation')
    ;

    Route::get('types/options/elements', ElementOptionTypesController::class)
        ->name('freeform.api.native.types.options.elements')
    ;

    Route::get('types/options/predefined', PredefinedOptionTypesController::class)
        ->name('freeform.api.native.types.options.predefined')
    ;

    Route::get('integrations', IntegrationsIndexController::class)
        ->name('freeform.api.native.integrations')
    ;

    Route::get('integrations/navigation', IntegrationsNavigationController::class)
        ->name('freeform.api.native.integrations.navigation')
    ;

    Route::get('autosuggest/env', AutosuggestEnvController::class)
        ->name('freeform.api.native.autosuggest.env')
    ;

    Route::get('autosuggest/boolean-env', AutosuggestBooleanEnvController::class)
        ->name('freeform.api.native.autosuggest.boolean-env')
    ;

    Route::get('sample-data', SampleDataController::class)
        ->name('freeform.api.native.sample-data')
    ;

    Route::get('entries', EntriesController::class)
        ->name('freeform.api.native.entries')
    ;

    Route::get('assets', AssetsController::class)
        ->name('freeform.api.native.assets')
    ;

    Route::get('assets/urls', AssetUrlsController::class)
        ->name('freeform.api.native.assets.urls')
    ;

    Route::get('assets/thumb/card/{assetId}', AssetCardThumbnailController::class)
        ->whereNumber('assetId')
        ->name('freeform.api.native.assets.thumb.card')
    ;

    Route::get('elements/statuses', ElementStatusesController::class)
        ->name('freeform.api.native.elements.statuses')
    ;

    Route::get('notifications/templates', NotificationTemplatesController::class)
        ->name('freeform.api.native.notifications.templates')
    ;

    // Phase 3 slice 3 — builder GET endpoints (paths mirror `freeform/api/...` without the prefix).
    Route::get('forms/creation-availability', FormCreationAvailabilityController::class)
        ->name('freeform.api.native.forms.creation-availability')
    ;

    Route::get('forms/groups', FormGroupsController::class)
        ->name('freeform.api.native.forms.groups')
    ;

    Route::get('forms/{formId}/layout', FormLayoutController::class)
        ->whereNumber('formId')
        ->name('freeform.api.native.forms.layout')
    ;

    Route::get('forms/{formId}/fields', FormFieldsController::class)
        ->whereNumber('formId')
        ->name('freeform.api.native.forms.fields')
    ;

    Route::get('forms/{formId}/integrations', FormIntegrationsController::class)
        ->whereNumber('formId')
        ->name('freeform.api.native.forms.integrations')
    ;

    Route::get('forms/{formId}/notifications', [FormNotificationsController::class, 'index'])
        ->whereNumber('formId')
        ->name('freeform.api.native.forms.notifications')
    ;

    Route::get('forms/{formId}/notifications/templates', [FormNotificationsController::class, 'templates'])
        ->whereNumber('formId')
        ->name('freeform.api.native.forms.notifications.templates')
    ;

    Route::get('forms/{formId}/rules', [FormRulesController::class, 'index'])
        ->whereNumber('formId')
        ->name('freeform.api.native.forms.rules')
    ;

    Route::get('forms/{formId}/rules/notifications', [FormRulesController::class, 'notifications'])
        ->whereNumber('formId')
        ->name('freeform.api.native.forms.rules.notifications')
    ;

    Route::get('forms/{formId}/rules/integrations', [FormRulesController::class, 'integrations'])
        ->whereNumber('formId')
        ->name('freeform.api.native.forms.rules.integrations')
    ;

    Route::get('limited-users', [LimitedUsersController::class, 'index'])
        ->name('freeform.api.native.limited-users')
    ;

    Route::get('limited-users/{id}', [LimitedUsersController::class, 'show'])
        ->where('id', 'new|\d+')
        ->name('freeform.api.native.limited-users.show')
    ;

    // Phase 3 slice 4 — AI, templates, activity alerts, form cards, dashboard widgets (GET only).
    Route::get('ai/solspace-ai-status', [AiController::class, 'status'])
        ->name('freeform.api.native.ai.status')
    ;

    Route::get('ai/usage', [AiController::class, 'usage'])
        ->name('freeform.api.native.ai.usage')
    ;

    Route::get('ai/plans', [AiController::class, 'plans'])
        ->name('freeform.api.native.ai.plans')
    ;

    Route::get('ai/spend-report', [AiController::class, 'spendReport'])
        ->name('freeform.api.native.ai.spend-report')
    ;

    Route::get('templates/pdf', PdfTemplatesController::class)
        ->name('freeform.api.native.templates.pdf')
    ;

    Route::get('templates/wrappers', WrappersController::class)
        ->name('freeform.api.native.templates.wrappers')
    ;

    Route::get('templates/notifications/suggestions', NotificationSuggestionsController::class)
        ->name('freeform.api.native.templates.notifications.suggestions')
    ;

    Route::get('notifications/templates/get-default-metadata', [NotificationTemplateGetOneController::class, 'defaults'])
        ->name('freeform.api.native.notifications.templates.defaults')
    ;

    Route::get('notifications/templates/{id}', [NotificationTemplateGetOneController::class, 'show'])
        ->whereNumber('id')
        ->name('freeform.api.native.notifications.templates.get-one')
    ;

    Route::get('activity-alerts', ActivityAlertsController::class)
        ->name('freeform.api.native.activity-alerts')
    ;

    Route::get('forms/cards/stats', [FormCardsController::class, 'stats'])
        ->name('freeform.api.native.forms.cards.stats')
    ;

    Route::get('forms/{id}/card-fields', [FormCardsController::class, 'fields'])
        ->whereNumber('id')
        ->name('freeform.api.native.forms.card-fields')
    ;

    Route::get('forms/{id}/card-field-summary', [FormCardsController::class, 'fieldSummary'])
        ->whereNumber('id')
        ->name('freeform.api.native.forms.card-field-summary')
    ;

    Route::get('forms/widgets', FormDashboardWidgetsController::class)
        ->name('freeform.api.native.forms.widgets')
    ;

    // Phase 3 slice 5 — persist: forms save + settings POSTs (the save half of the vertical GET+save path).
    Route::post('forms', FormsSaveController::class)
        ->name('freeform.api.native.forms.create')
    ;

    Route::post('forms/{id}', FormsSaveController::class)
        ->whereNumber('id')
        ->name('freeform.api.native.forms.update')
    ;

    Route::post('settings/general', [SettingsSaveController::class, 'general'])
        ->name('freeform.api.native.settings.general')
    ;

    Route::post('settings/spam', [SettingsSaveController::class, 'spam'])
        ->name('freeform.api.native.settings.spam')
    ;

    Route::post('settings/reliability', [SettingsSaveController::class, 'reliability'])
        ->name('freeform.api.native.settings.reliability')
    ;

    // Phase 3 slice 6 — import/export (data utility) JSON endpoints, plus the SSE streams
    // (`export`, `import` → Laravel StreamedResponse). Tokens live in the Yii cache, shared with the Yii routes.
    Route::get('import-export/navigation', ImportExportNavigationController::class)
        ->name('freeform.api.native.import-export.navigation')
    ;

    Route::get('export/forms/data', [ExportController::class, 'preview'])
        ->name('freeform.api.native.export.forms.data')
    ;

    Route::post('export/forms/init', [ExportController::class, 'init'])
        ->name('freeform.api.native.export.forms.init')
    ;

    Route::get('export/download', [ExportController::class, 'download'])
        ->name('freeform.api.native.export.download')
    ;

    Route::get('export', [ExportController::class, 'stream'])
        ->name('freeform.api.native.export.stream')
    ;

    Route::get('import', [ImportController::class, 'stream'])
        ->name('freeform.api.native.import.stream')
    ;

    Route::get('import/express-forms/data', [ImportController::class, 'expressForms'])
        ->name('freeform.api.native.import.express-forms.data')
    ;

    Route::get('import/formie/v3/data', [ImportController::class, 'formie3'])
        ->name('freeform.api.native.import.formie3.data')
    ;

    Route::post('import/prepare', [ImportController::class, 'prepareImport'])
        ->name('freeform.api.native.import.prepare')
    ;

    Route::post('import/file', [ImportController::class, 'prepareFile'])
        ->name('freeform.api.native.import.file')
    ;

    // Phase 3 slice 6 — POST/DELETE CRUD: groups, cards, widgets, limited users, forms actions, integrations, templates.
    Route::post('forms/groups', [FormGroupsMutationsController::class, 'save'])
        ->name('freeform.api.native.forms.groups.save')
    ;

    Route::post('forms/groups/move', [FormGroupsMutationsController::class, 'move'])
        ->name('freeform.api.native.forms.groups.move')
    ;

    Route::post('forms/cards/size', [FormCardPreferencesController::class, 'size'])
        ->name('freeform.api.native.forms.cards.size')
    ;

    Route::post('forms/cards/range', [FormCardPreferencesController::class, 'range'])
        ->name('freeform.api.native.forms.cards.range')
    ;

    Route::post('forms/cards/preferences', [FormCardPreferencesController::class, 'preferences'])
        ->name('freeform.api.native.forms.cards.preferences')
    ;

    Route::post('forms/widgets/layout', [FormDashboardWidgetsMutationsController::class, 'layout'])
        ->name('freeform.api.native.forms.widgets.layout')
    ;

    Route::post('forms/widgets/remove', [FormDashboardWidgetsMutationsController::class, 'remove'])
        ->name('freeform.api.native.forms.widgets.remove')
    ;

    Route::post('limited-users/{id}', [LimitedUsersSaveController::class, 'store'])
        ->where('id', 'new|\d+')
        ->name('freeform.api.native.limited-users.save')
    ;

    // The builder client calls `DELETE …/{id}/delete`; Yii answered every verb, so POST is accepted too.
    Route::match(['DELETE', 'POST'], 'limited-users/{id}/delete', [LimitedUsersSaveController::class, 'destroy'])
        ->whereNumber('id')
        ->name('freeform.api.native.limited-users.delete')
    ;

    Route::delete('limited-users/{id}', [LimitedUsersSaveController::class, 'destroy'])
        ->whereNumber('id')
        ->name('freeform.api.native.limited-users.destroy')
    ;

    Route::post('forms/sort', [FormsActionsController::class, 'sort'])
        ->name('freeform.api.native.forms.sort')
    ;

    Route::match(['GET', 'POST'], 'forms/trash', [FormsActionsController::class, 'trash'])
        ->name('freeform.api.native.forms.trash')
    ;

    Route::post('forms/delete', [FormsActionsController::class, 'delete'])
        ->name('freeform.api.native.forms.delete')
    ;

    Route::post('forms/{id}/clone', [FormsActionsController::class, 'cloneForm'])
        ->whereNumber('id')
        ->name('freeform.api.native.forms.clone')
    ;

    Route::post('forms/{id}/archive', [FormsActionsController::class, 'archive'])
        ->whereNumber('id')
        ->name('freeform.api.native.forms.archive')
    ;

    Route::get('forms/{id}/preview-templates', [FormsActionsController::class, 'previewTemplates'])
        ->whereNumber('id')
        ->name('freeform.api.native.forms.preview-templates')
    ;

    Route::get('forms/{id}/stats', [FormsActionsController::class, 'stats'])
        ->whereNumber('id')
        ->name('freeform.api.native.forms.stats')
    ;

    Route::post('integrations', [IntegrationsSaveController::class, 'store'])
        ->name('freeform.api.native.integrations.create')
    ;

    Route::post('integrations/models', [IntegrationsSaveController::class, 'models'])
        ->name('freeform.api.native.integrations.models')
    ;

    Route::post('integrations/{id}', [IntegrationsSaveController::class, 'store'])
        ->whereNumber('id')
        ->name('freeform.api.native.integrations.update')
    ;

    Route::post('integrations/{id}/delete', [IntegrationsSaveController::class, 'destroy'])
        ->whereNumber('id')
        ->name('freeform.api.native.integrations.delete')
    ;

    Route::delete('integrations/{id}', [IntegrationsSaveController::class, 'destroy'])
        ->whereNumber('id')
        ->name('freeform.api.native.integrations.destroy')
    ;

    Route::get('integrations/integration-status', [IntegrationStatusController::class, 'notices'])
        ->name('freeform.api.native.integrations.notices')
    ;
    Route::post('integrations/affected-forms', [IntegrationStatusController::class, 'affectedForms'])
        ->name('freeform.api.native.integrations.affected-forms')
    ;
    Route::get('integrations/provider-updates', [IntegrationStatusController::class, 'providerUpdates'])
        ->name('freeform.api.native.integrations.provider-updates')
    ;

    Route::get('integrations/{id}/status', IntegrationStatusController::class)
        ->whereNumber('id')
        ->name('freeform.api.native.integrations.status')
    ;

    Route::get('integrations/properties/{id}', [IntegrationPropertiesController::class, 'show'])
        ->whereNumber('id')
        ->name('freeform.api.native.integrations.properties')
    ;

    Route::get('integrations/properties/{type}/{integration}', [IntegrationPropertiesController::class, 'forType'])
        ->where(['type' => '[a-zA-Z0-9\-]+', 'integration' => '[a-zA-Z0-9\-_]+'])
        ->name('freeform.api.native.integrations.properties.type')
    ;

    Route::post('notifications/templates', NotificationTemplatesSaveController::class)
        ->name('freeform.api.native.notifications.templates.save')
    ;

    // Phase 3 slice 7 — builder: field favorites / type groups / forms picker, form modal + wizard, AI generation,
    // form usage (elements) and translations.
    Route::get('fields/forms', FieldsFormsController::class)
        ->name('freeform.api.native.fields.forms')
    ;

    Route::get('fields/favorites', [FieldFavoritesController::class, 'index'])
        ->name('freeform.api.native.fields.favorites')
    ;

    Route::post('fields/favorites', [FieldFavoritesController::class, 'store'])
        ->name('freeform.api.native.fields.favorites.create')
    ;

    Route::post('fields/favorites/update', [FieldFavoritesController::class, 'update'])
        ->name('freeform.api.native.fields.favorites.update')
    ;

    Route::post('fields/favorites/delete', [FieldFavoritesController::class, 'destroy'])
        ->name('freeform.api.native.fields.favorites.delete')
    ;

    Route::get('fields/types/groups', [FieldTypeGroupsController::class, 'index'])
        ->name('freeform.api.native.fields.types.groups')
    ;

    Route::post('fields/types/groups', [FieldTypeGroupsController::class, 'store'])
        ->name('freeform.api.native.fields.types.groups.save')
    ;

    Route::get('forms/modal', [FormModalController::class, 'index'])
        ->name('freeform.api.native.forms.modal')
    ;

    Route::post('forms/modal', [FormModalController::class, 'store'])
        ->name('freeform.api.native.forms.modal.create')
    ;

    Route::get('modal/forms/options', ModalFormOptionsController::class)
        ->name('freeform.api.native.modal.forms.options')
    ;

    Route::get('forms/wizard', [FormWizardController::class, 'options'])
        ->name('freeform.api.native.forms.wizard')
    ;

    Route::post('forms/wizard/preview', [FormWizardController::class, 'preview'])
        ->name('freeform.api.native.forms.wizard.preview')
    ;

    Route::post('forms/wizard/create', [FormWizardController::class, 'create'])
        ->name('freeform.api.native.forms.wizard.create')
    ;

    Route::post('forms/wizard/create-starting-point', [FormWizardController::class, 'createStartingPoint'])
        ->name('freeform.api.native.forms.wizard.create-starting-point')
    ;

    Route::get('forms/ai-options', [FormAiGenerationController::class, 'options'])
        ->name('freeform.api.native.forms.ai-options')
    ;

    Route::post('forms/generate-from-ai', [FormAiGenerationController::class, 'generate'])
        ->name('freeform.api.native.forms.generate-from-ai')
    ;

    Route::get('forms/ai-generation-status/{requestId}', [FormAiGenerationController::class, 'status'])
        ->where('requestId', '[a-f0-9]{32}')
        ->name('freeform.api.native.forms.ai-generation-status')
    ;

    Route::post('forms/ai-generation-progress/{requestId}', [FormAiGenerationController::class, 'progress'])
        ->where('requestId', '[a-f0-9]{32}')
        ->name('freeform.api.native.forms.ai-generation-progress')
    ;

    Route::get('forms/{id}/elements', FormElementsController::class)
        ->whereNumber('id')
        ->name('freeform.api.native.forms.elements')
    ;

    Route::get('forms/{formId}/translations', FormTranslationsController::class)
        ->whereNumber('formId')
        ->name('freeform.api.native.forms.translations')
    ;

    // Phase 3 slice 8 — the remaining JSON endpoints of the Yii `BaseApiController` family (everything in
    // `Bundles/Routing/routes/cp/api.php` + the `cp/*` API rules), see NATIVE-CRAFT-6.md.
    Route::get('forms/{id}/builder', FormBuilderController::class)
        ->whereNumber('id')
        ->name('freeform.api.native.forms.builder')
    ;

    Route::post('forms/{id}/preview', FormPreviewController::class)
        ->whereNumber('id')
        ->name('freeform.api.native.forms.preview')
    ;

    Route::get('forms/{id}/card-activity', [FormCardsController::class, 'activity'])
        ->whereNumber('id')
        ->name('freeform.api.native.forms.card-activity')
    ;

    Route::get('modal/forms', [FormsIndexController::class, 'compact'])
        ->name('freeform.api.native.modal.forms')
    ;

    // Dashboard widget iframes (HTML, not JSON).
    Route::get('forms/widgets/{uid}/body', [FormDashboardWidgetsViewsController::class, 'widgetBody'])
        ->where('uid', '[a-f0-9-]+')
        ->name('freeform.api.native.forms.widgets.body')
    ;

    Route::match(['GET', 'POST'], 'forms/widgets/editor', [FormDashboardWidgetsViewsController::class, 'editor'])
        ->name('freeform.api.native.forms.widgets.editor')
    ;

    Route::post('ai/create-checkout-session', [AiController::class, 'createCheckoutSession'])
        ->name('freeform.api.native.ai.create-checkout-session')
    ;

    Route::post('submissions/get-submission-data', SubmissionsChartController::class)
        ->name('freeform.api.native.submissions.get-submission-data')
    ;

    Route::post('options', OptionsGenerateController::class)
        ->name('freeform.api.native.options')
    ;

    // Templates: preview / send-test / delete / demo.
    Route::post('templates/preview', [NotificationTemplateToolsController::class, 'preview'])
        ->name('freeform.api.native.templates.preview')
    ;

    Route::post('templates/send-test', [NotificationTemplateToolsController::class, 'sendTest'])
        ->name('freeform.api.native.templates.send-test')
    ;

    Route::post('templates/notifications/delete', [NotificationTemplateToolsController::class, 'destroy'])
        ->name('freeform.api.native.templates.notifications.delete')
    ;

    Route::post('templates/demo', DemoTemplateController::class)
        ->name('freeform.api.native.templates.demo')
    ;

    // Element pickers + element-integration mapping targets.
    Route::get('elements/assets/fields', [AssetElementsController::class, 'fieldOptions'])
        ->name('freeform.api.native.elements.assets.fields')
    ;

    Route::get('elements/entries/entry-types', [EntryElementsController::class, 'entryTypes'])
        ->name('freeform.api.native.elements.entries.entry-types')
    ;

    Route::get('elements/entries/fields', [EntryElementsController::class, 'fieldOptions'])
        ->name('freeform.api.native.elements.entries.fields')
    ;

    Route::get('elements/entries/attributes', [EntryElementsController::class, 'attributes'])
        ->name('freeform.api.native.elements.entries.attributes')
    ;

    Route::get('elements/entries/custom-fields', [EntryElementsController::class, 'customFields'])
        ->name('freeform.api.native.elements.entries.custom-fields')
    ;

    Route::get('elements/users/fields', [UserElementsController::class, 'fieldOptions'])
        ->name('freeform.api.native.elements.users.fields')
    ;

    Route::get('elements/users/attributes/mapping', [UserElementsController::class, 'attributeMapping'])
        ->name('freeform.api.native.elements.users.attributes.mapping')
    ;

    Route::get('elements/users/fields/mapping', [UserElementsController::class, 'fieldMapping'])
        ->name('freeform.api.native.elements.users.fields.mapping')
    ;

    Route::get('elements/categories/fields', [GroupElementsController::class, 'categoryFields'])
        ->name('freeform.api.native.elements.categories.fields')
    ;

    Route::get('elements/tags/fields', [GroupElementsController::class, 'tagFields'])
        ->name('freeform.api.native.elements.tags.fields')
    ;

    // CRM / email marketing remote data.
    Route::get('integrations/crm/fields/{category}', [CrmIntegrationsController::class, 'fields'])
        ->where('category', '[a-zA-Z0-9_\-]+')
        ->name('freeform.api.native.integrations.crm.fields')
    ;

    Route::get('integrations/email-marketing/lists', [EmailMarketingIntegrationsController::class, 'lists'])
        ->name('freeform.api.native.integrations.email-marketing.lists')
    ;

    Route::get('integrations/email-marketing/fields/{category}', [EmailMarketingIntegrationsController::class, 'fields'])
        ->where('category', '[a-zA-Z0-9_\-]+')
        ->name('freeform.api.native.integrations.email-marketing.fields')
    ;

    // A/B tests (`statistics` / `dashboard` before the numeric `{id}` routes).
    Route::get('ab-tests', [AbTestsController::class, 'index'])
        ->name('freeform.api.native.ab-tests')
    ;

    Route::get('ab-tests/statistics', [AbTestsController::class, 'statistics'])
        ->name('freeform.api.native.ab-tests.statistics')
    ;

    Route::get('ab-tests/dashboard', [AbTestsController::class, 'dashboard'])
        ->name('freeform.api.native.ab-tests.dashboard')
    ;

    Route::get('ab-tests/{id}', [AbTestsController::class, 'show'])
        ->whereNumber('id')
        ->name('freeform.api.native.ab-tests.get-one')
    ;

    Route::post('ab-tests', [AbTestsController::class, 'store'])
        ->name('freeform.api.native.ab-tests.create')
    ;

    Route::post('ab-tests/{id}', [AbTestsController::class, 'store'])
        ->whereNumber('id')
        ->name('freeform.api.native.ab-tests.update')
    ;

    Route::post('ab-tests/{id}/delete', [AbTestsController::class, 'destroy'])
        ->whereNumber('id')
        ->name('freeform.api.native.ab-tests.delete')
    ;

    // Setup guide.
    Route::get('setup/options', [SetupGuideController::class, 'options'])
        ->name('freeform.api.native.setup.options')
    ;

    Route::post('setup/save', [SetupGuideController::class, 'save'])
        ->name('freeform.api.native.setup.save')
    ;

    // Soft Stripe field-mapping (Yii FieldMappingController deleted).
    Route::get('stripe/fields/{category}', [StripeFieldMappingController::class, 'show'])
        ->where('category', '[a-zA-Z0-9_]+')
        ->name('freeform.api.native.stripe.fields')
    ;

    // Soft Google Sheets / Supabase option APIs (Yii controllers deleted).
    Route::get('google-sheets/sheets', [GoogleSheetsController::class, 'sheets'])
        ->name('freeform.api.native.google-sheets.sheets')
    ;
    Route::get('google-sheets/column-fields', [GoogleSheetsController::class, 'columnFields'])
        ->name('freeform.api.native.google-sheets.column-fields')
    ;
    Route::get('supabase/tables', [SupabaseController::class, 'tables'])
        ->name('freeform.api.native.supabase.tables')
    ;
    Route::get('supabase/fields', [SupabaseController::class, 'fields'])
        ->name('freeform.api.native.supabase.fields')
    ;

    // Soft Surveys API (Yii Surveys controllers deleted).
    Route::get('surveys/preferences/{id}', [SurveyPreferencesController::class, 'show'])
        ->where('id', '[a-zA-Z0-9\-_]+')
        ->name('freeform.api.native.surveys.preferences.show')
    ;
    Route::put('surveys/preferences', [SurveyPreferencesController::class, 'update'])
        ->name('freeform.api.native.surveys.preferences.update')
    ;
    Route::get('surveys/form/{handle}', [SurveysController::class, 'results'])
        ->where('handle', '[a-zA-Z0-9\-_]+')
        ->name('freeform.api.native.surveys.form')
    ;
    Route::get('surveys/chart/{handle}', [SurveysController::class, 'chartData'])
        ->where('handle', '[a-zA-Z0-9\-_]+')
        ->name('freeform.api.native.surveys.chart')
    ;

    // Soft Form Monitor API (Yii FormMonitorController deleted).
    Route::get('form-monitor/forms', [FormMonitorController::class, 'availableForms'])
        ->name('freeform.api.native.form-monitor.forms')
    ;
    Route::get('form-monitor/forms/{id}/stats', [FormMonitorController::class, 'stats'])->whereNumber('id')
        ->name('freeform.api.native.form-monitor.stats')
    ;
    Route::get('form-monitor/forms/{id}/tests', [FormMonitorController::class, 'tests'])->whereNumber('id')
        ->name('freeform.api.native.form-monitor.tests')
    ;
    Route::delete('form-monitor/forms/{id}/tests/{testId}', [FormMonitorController::class, 'deleteTest'])
        ->whereNumber(['id', 'testId'])
        ->name('freeform.api.native.form-monitor.delete-test')
    ;
    Route::post('form-monitor/forms/{id}/enable', [FormMonitorController::class, 'enable'])->whereNumber('id')
        ->name('freeform.api.native.form-monitor.enable')
    ;
    Route::post('form-monitor/forms/{id}/disable', [FormMonitorController::class, 'disable'])->whereNumber('id')
        ->name('freeform.api.native.form-monitor.disable')
    ;
    Route::post('form-monitor/forms/{id}/disable-and-clear', [FormMonitorController::class, 'disableAndClear'])->whereNumber('id')
        ->name('freeform.api.native.form-monitor.disable-and-clear')
    ;
    Route::post('form-monitor/forms/{id}/tests/all', [FormMonitorController::class, 'clearAllTests'])->whereNumber('id')
        ->name('freeform.api.native.form-monitor.clear-all-tests')
    ;
    Route::post('form-monitor/test-email', [FormMonitorController::class, 'sendTestEmail'])
        ->name('freeform.api.native.form-monitor.test-email')
    ;
    Route::get('form-monitor/test-email/history', [FormMonitorController::class, 'testEmailHistory'])
        ->name('freeform.api.native.form-monitor.test-email-history')
    ;
    Route::get('form-monitor/test-email/status', [FormMonitorController::class, 'testEmailStatus'])
        ->name('freeform.api.native.form-monitor.test-email-status')
    ;
    Route::get('form-monitor/mailer-info', [FormMonitorController::class, 'mailerInfo'])
        ->name('freeform.api.native.form-monitor.mailer-info')
    ;
});

// Real-path Soft remounts (Yii deleted — always on).
Route::get(NativeApiRoutes::REAL_PREFIX.'/stripe/fields/{category}', [StripeFieldMappingController::class, 'show'])
    ->where('category', '[a-zA-Z0-9_]+')
    ->name('freeform.api.stripe.fields')
;

Route::get(NativeApiRoutes::REAL_PREFIX.'/google-sheets/sheets', [GoogleSheetsController::class, 'sheets'])
    ->name('freeform.api.google-sheets.sheets')
;
Route::get(NativeApiRoutes::REAL_PREFIX.'/google-sheets/column-fields', [GoogleSheetsController::class, 'columnFields'])
    ->name('freeform.api.google-sheets.column-fields')
;
Route::get(NativeApiRoutes::REAL_PREFIX.'/supabase/tables', [SupabaseController::class, 'tables'])
    ->name('freeform.api.supabase.tables')
;
Route::get(NativeApiRoutes::REAL_PREFIX.'/supabase/fields', [SupabaseController::class, 'fields'])
    ->name('freeform.api.supabase.fields')
;

Route::get(NativeApiRoutes::REAL_PREFIX.'/surveys/preferences/{id}', [SurveyPreferencesController::class, 'show'])
    ->where('id', '[a-zA-Z0-9\-_]+')
    ->name('freeform.api.surveys.preferences.show')
;
Route::put(NativeApiRoutes::REAL_PREFIX.'/surveys/preferences', [SurveyPreferencesController::class, 'update'])
    ->name('freeform.api.surveys.preferences.update')
;
Route::get(NativeApiRoutes::REAL_PREFIX.'/surveys/form/{handle}', [SurveysController::class, 'results'])
    ->where('handle', '[a-zA-Z0-9\-_]+')
    ->name('freeform.api.surveys.form')
;
Route::get(NativeApiRoutes::REAL_PREFIX.'/surveys/chart/{handle}', [SurveysController::class, 'chartData'])
    ->where('handle', '[a-zA-Z0-9\-_]+')
    ->name('freeform.api.surveys.chart')
;

Route::get(NativeApiRoutes::REAL_PREFIX.'/form-monitor/forms', [FormMonitorController::class, 'availableForms'])
    ->name('freeform.api.form-monitor.forms')
;
Route::get(NativeApiRoutes::REAL_PREFIX.'/form-monitor/forms/{id}/stats', [FormMonitorController::class, 'stats'])->whereNumber('id');
Route::get(NativeApiRoutes::REAL_PREFIX.'/form-monitor/forms/{id}/tests', [FormMonitorController::class, 'tests'])->whereNumber('id');
Route::match(['DELETE', 'POST'], NativeApiRoutes::REAL_PREFIX.'/form-monitor/forms/{id}/tests/{testId}', [FormMonitorController::class, 'deleteTest'])
    ->whereNumber(['id', 'testId'])
;
Route::post(NativeApiRoutes::REAL_PREFIX.'/form-monitor/forms/{id}/enable', [FormMonitorController::class, 'enable'])->whereNumber('id');
Route::post(NativeApiRoutes::REAL_PREFIX.'/form-monitor/forms/{id}/disable', [FormMonitorController::class, 'disable'])->whereNumber('id');
Route::post(NativeApiRoutes::REAL_PREFIX.'/form-monitor/forms/{id}/disable-and-clear', [FormMonitorController::class, 'disableAndClear'])->whereNumber('id');
Route::post(NativeApiRoutes::REAL_PREFIX.'/form-monitor/forms/{id}/tests/all', [FormMonitorController::class, 'clearAllTests'])->whereNumber('id');
Route::post(NativeApiRoutes::REAL_PREFIX.'/form-monitor/test-email', [FormMonitorController::class, 'sendTestEmail']);
Route::get(NativeApiRoutes::REAL_PREFIX.'/form-monitor/test-email/history', [FormMonitorController::class, 'testEmailHistory']);
Route::get(NativeApiRoutes::REAL_PREFIX.'/form-monitor/test-email/status', [FormMonitorController::class, 'testEmailStatus']);
Route::get(NativeApiRoutes::REAL_PREFIX.'/form-monitor/mailer-info', [FormMonitorController::class, 'mailerInfo']);

// CP HTML pages (Phase 3 CP HTML strangler): Forms shell, Settings, Statuses, Diagnostics, React-only shells, export
// profiles/notifications, email notifications, PDF templates. Always mounted under
// `freeform/native/…` for side-by-side smoke tests; with FREEFORM_NATIVE_CP=1 also at the real `freeform/…` URLs.
$registerCpPages = static function (string $namePrefix): void {
    Route::get('forms', [FormsPageController::class, 'index'])->name($namePrefix.'forms');

    Route::match(['GET', 'POST'], 'forms/mcp-field-removal', [McpFieldRemovalController::class, 'review'])
        ->name($namePrefix.'forms.mcp-field-removal')
    ;
    Route::match(['GET', 'POST'], 'forms/mcp-field-change', [McpFieldRemovalController::class, 'reviewChange'])
        ->name($namePrefix.'forms.mcp-field-change')
    ;

    Route::match(['GET', 'POST'], 'forms/mcp-notification', [McpFieldRemovalController::class, 'reviewNotification'])
        ->name($namePrefix.'forms.mcp-notification')
    ;

    Route::get('forms/{path}', [FormsPageController::class, 'index'])
        ->where('path', NativeCpRoutes::FORMS_PATH_PATTERN)
        ->name($namePrefix.'forms.path')
    ;

    Route::post('forms/reset-spam-counter', [FormsPageController::class, 'resetSpamCounter'])
        ->name($namePrefix.'forms.reset-spam-counter')
    ;

    Route::get('settings/setup', [FormsPageController::class, 'setup'])->name($namePrefix.'settings.setup');

    Route::get('settings', [SettingsPageController::class, 'index'])->name($namePrefix.'settings');
    Route::get('settings/form-monitor', [SettingsPageController::class, 'formMonitor'])->name($namePrefix.'settings.form-monitor');
    Route::get('settings/{section}', [SettingsPageController::class, 'section'])
        ->where('section', implode('|', SettingsPageContext::SECTIONS))
        ->name($namePrefix.'settings.section')
    ;
    Route::post('settings/save-settings', [SettingsPageController::class, 'saveSettings'])->name($namePrefix.'settings.save');
    // Craft's bridged full-page form posts to the current section URL.
    Route::post('settings/{section}', [SettingsPageController::class, 'saveSettings'])
        ->where('section', implode('|', array_diff(SettingsPageContext::SECTIONS, ['external-integrations'])))
        ->name($namePrefix.'settings.section.save')
    ;
    Route::post('settings/add-email-template', [SettingsPageController::class, 'addEmailTemplate'])->name($namePrefix.'settings.add-email-template');
    Route::post('settings/add-success-template', [SettingsPageController::class, 'addSuccessTemplate'])->name($namePrefix.'settings.add-success-template');
    Route::post('settings/disable-pinger', [SettingsPageController::class, 'disablePinger'])->name($namePrefix.'settings.disable-pinger');
    Route::post('settings/delete-pinger', [SettingsPageController::class, 'deletePinger'])->name($namePrefix.'settings.delete-pinger');
    Route::post('migrate/notifications/db-to-file', [NotificationsMigrationController::class, 'dbToFile'])
        ->name($namePrefix.'migrate.notifications.db-to-file')
    ;

    Route::get('settings/demo-templates', [CodepackPageController::class, 'listContents'])->name($namePrefix.'settings.demo-templates');
    Route::post('settings/demo-templates/install', [CodepackPageController::class, 'install'])->name($namePrefix.'settings.demo-templates.install');
    Route::post('settings/demo-templates/check-destination', [CodepackPageController::class, 'checkDestination'])->name($namePrefix.'settings.demo-templates.check-destination');

    Route::get('settings/diagnostics', [DiagnosticsPageController::class, 'index'])->name($namePrefix.'settings.diagnostics');
    Route::get('settings/security-checkup', [SecurityCheckupPageController::class, 'index'])
        ->middleware('cache.headers:private;no_store')->name($namePrefix.'settings.security-checkup')
    ;
    Route::get('settings/security-checkup/versions', [SecurityCheckupPageController::class, 'versions'])
        ->middleware('cache.headers:private;no_store')->name($namePrefix.'settings.security-checkup.versions')
    ;
    Route::match(['get', 'post'], 'settings/security-checkup/twig-scan', [SecurityCheckupPageController::class, 'scan'])
        ->middleware('cache.headers:private;no_store')->name($namePrefix.'settings.security-checkup.twig-scan')
    ;
    Route::get('settings/craft-preflight', [DiagnosticsPageController::class, 'craftPreflight'])->name($namePrefix.'settings.craft-preflight');
    Route::post('settings/diagnostics/check-database-integrity', [DiagnosticsPageController::class, 'checkDatabaseIntegrity'])->name($namePrefix.'settings.diagnostics.check-database');
    Route::post('settings/diagnostics/scan-orphaned-submissions', [DiagnosticsPageController::class, 'scanOrphanedSubmissions'])->name($namePrefix.'settings.diagnostics.scan-orphans');
    Route::post('settings/diagnostics/scan-related-data', [DiagnosticsPageController::class, 'scanRelatedData'])->name($namePrefix.'settings.diagnostics.scan-related');
    Route::post('settings/diagnostics/scan-uploaded-files', [DiagnosticsPageController::class, 'scanUploadedFiles'])->name($namePrefix.'settings.diagnostics.scan-uploads');
    Route::post('settings/diagnostics/scan-notifications', [DiagnosticsPageController::class, 'scanNotifications'])->name($namePrefix.'settings.diagnostics.scan-notifications');
    Route::post('settings/diagnostics/scan-integrations', [DiagnosticsPageController::class, 'scanIntegrations'])->name($namePrefix.'settings.diagnostics.scan-integrations');
    Route::post('settings/diagnostics/scan-queue', [DiagnosticsPageController::class, 'scanQueue'])->name($namePrefix.'settings.diagnostics.scan-queue');

    Route::match(['get', 'post'], 'banners/dismiss/demo', [AppShellPageController::class, 'dismissDemoBanner'])->name($namePrefix.'banners.dismiss-demo');

    Route::get('settings/statuses', [StatusesPageController::class, 'index'])->name($namePrefix.'settings.statuses');
    Route::get('settings/statuses/new', [StatusesPageController::class, 'create'])->name($namePrefix.'settings.statuses.new');
    Route::get('settings/statuses/{id}', [StatusesPageController::class, 'edit'])
        ->whereNumber('id')
        ->name($namePrefix.'settings.statuses.edit')
    ;
    Route::post('settings/statuses/save', [StatusesPageController::class, 'save'])->name($namePrefix.'settings.statuses.save');
    Route::post('settings/statuses/reorder', [StatusesPageController::class, 'reorder'])->name($namePrefix.'settings.statuses.reorder');
    Route::post('settings/statuses/delete', [StatusesPageController::class, 'delete'])->name($namePrefix.'settings.statuses.delete');

    // React-client-only pages (Yii `freeform/app`). `segment` picks the highlighted sub-nav item.
    $shell = static fn (string $uri, string $name, string $segment) => Route::get($uri, [AppShellPageController::class, 'show'])
        ->defaults('segment', $segment)
        ->name($namePrefix.$name)
    ;

    $shell('welcome', 'welcome', 'forms');
    $shell('ab-tests', 'ab-tests', 'ab-tests');
    $shell('ab-tests/{id}', 'ab-tests.edit', 'ab-tests')->whereNumber('id');
    $shell('settings/ai', 'settings.ai', 'settings');
    $shell('settings/ai/{path}', 'settings.ai.path', 'settings')->where('path', '.+');
    $shell('settings/limited-users', 'settings.limited-users', 'settings');
    $shell('settings/limited-users/new', 'settings.limited-users.new', 'settings');
    $shell('settings/limited-users/{id}', 'settings.limited-users.edit', 'settings')->whereNumber('id');
    $shell('import/forms', 'import.forms', 'import');
    $shell('import/express-forms', 'import.express-forms', 'import');
    $shell('import/formie/v3', 'import.formie-v3', 'import');
    $shell('export/forms', 'export.forms', 'export');
    $shell('form-monitor', 'form-monitor', 'form-monitor');
    $shell('form-monitor/{id}/tests', 'form-monitor.tests', 'form-monitor')->whereNumber('id');
    $shell('integrations', 'integrations', 'integrations');
    Route::get('integrations/{id}/authorize', [IntegrationsAuthorizeController::class, 'authorize'])
        ->whereNumber('id')
        ->name($namePrefix.'integrations.authorize')
    ;
    $shell('integrations/{path}', 'integrations.path', 'integrations')
        ->where('path', NativeCpRoutes::INTEGRATIONS_PATH_PATTERN)
    ;
    $shell('surveys/{handle}', 'surveys', 'forms')->where('handle', '.+');

    // Soft Surveys settings + export (Yii Surveys controllers deleted).
    Route::match(['get', 'post'], 'settings/surveys', static function (Request $request) {
        $controller = app(SurveySettingsController::class);

        return $request->isMethod('POST') ? $controller->save($request) : $controller->index($request);
    })->name($namePrefix.'settings.surveys');
    Route::post('export/surveys/pdf', [SurveyExportController::class, 'pdf'])->name($namePrefix.'export.surveys.pdf');
    Route::post('export/surveys/images', [SurveyExportController::class, 'images'])->name($namePrefix.'export.surveys.images');

    // Soft Form Monitor account mutations (non-api paths).
    Route::post('form-monitor/delete/me', [FormMonitorController::class, 'deleteMe'])->name($namePrefix.'form-monitor.delete-me');
    Route::post('form-monitor/disable/me', [FormMonitorController::class, 'disableMe'])->name($namePrefix.'form-monitor.disable-me');

    // Legacy CP OAuth2 callback alias (`freeform/oauth/authorize` → Soft callback).
    Route::get('oauth/authorize', [OAuth2AuthCallbackController::class, 'callback'])
        ->name($namePrefix.'oauth.authorize')
    ;

    // Activity log + logging settings (+ badge / export / clear / resolve).
    Route::get('activity', [ActivityPageController::class, 'index'])->name($namePrefix.'activity');
    Route::get('activity/badge', [ActivityPageController::class, 'badge'])->name($namePrefix.'activity.badge');
    Route::get('activity/export', [ActivityPageController::class, 'export'])->name($namePrefix.'activity.export');
    Route::post('activity/clear', [ActivityPageController::class, 'clear'])->name($namePrefix.'activity.clear');
    Route::post('activity/resolve', [ActivityPageController::class, 'resolve'])->name($namePrefix.'activity.resolve');
    Route::match(['get', 'post'], 'settings/activity', static function (Request $request) {
        $controller = app(ActivityPageController::class);

        return $request->isMethod('POST') ? $controller->saveSettings($request) : $controller->settings();
    })->name($namePrefix.'settings.activity');

    // Craft dashboard widget refresh (Recent / Quick Form).
    Route::post('widgets/refresh', [WidgetsRefreshController::class, 'refresh'])->name($namePrefix.'widgets.refresh');

    // Submissions + spam: Soft index mutations + index/edit HTML + export/save/delete/allow/block-ip.
    Route::match(['GET', 'POST'], 'submissions', [SubmissionsPageController::class, 'index'])
        ->defaults('spam', false)
        ->name($namePrefix.'submissions')
    ;
    Route::post('submissions/export', [SubmissionsPageController::class, 'export'])
        ->name($namePrefix.'submissions.export')
    ;
    Route::post('submissions/validate-export', [SubmissionsPageController::class, 'validateExport'])
        ->name($namePrefix.'submissions.validate-export')
    ;
    Route::post('submission-replies/send', [SubmissionRepliesController::class, 'send'])
        ->name($namePrefix.'submission-replies.send')
    ;
    Route::post('submission-replies/set-reply-needed', [SubmissionRepliesController::class, 'setReplyNeeded'])
        ->name($namePrefix.'submission-replies.set-reply-needed')
    ;

    Route::post('submissions/save', [SubmissionsPageController::class, 'save'])
        ->name($namePrefix.'submissions.save')
    ;
    Route::post('submissions/delete', [SubmissionsPageController::class, 'delete'])
        ->defaults('spam', false)
        ->name($namePrefix.'submissions.delete')
    ;
    Route::get('submissions/{id}/uploads/{fieldId}/{assetId}', [SubmissionsPageController::class, 'downloadUpload'])
        ->whereNumber(['id', 'fieldId', 'assetId'])
        ->name($namePrefix.'submissions.download-upload')
    ;
    Route::get('submissions/{id}', [SubmissionsPageController::class, 'edit'])
        ->whereNumber('id')
        ->defaults('spam', false)
        ->name($namePrefix.'submissions.edit')
    ;
    Route::get('submissions/{formHandle}', [SubmissionsPageController::class, 'index'])
        ->where('formHandle', NativeCpRoutes::SUBMISSIONS_HANDLE_PATTERN)
        ->defaults('spam', false)
        ->name($namePrefix.'submissions.handle')
    ;
    Route::post('submissions/set-status', [SubmissionsIndexMutationsController::class, 'setStatus'])
        ->defaults('spam', false)
        ->name($namePrefix.'submissions.set-status')
    ;
    Route::get('submissions/undo-history', [SubmissionsIndexMutationsController::class, 'undoHistory'])
        ->name($namePrefix.'submissions.undo-history')
    ;
    Route::post('submissions/undo', [SubmissionsIndexMutationsController::class, 'undo'])
        ->name($namePrefix.'submissions.undo')
    ;

    Route::match(['GET', 'POST'], 'spam', [SubmissionsPageController::class, 'index'])
        ->defaults('spam', true)
        ->name($namePrefix.'spam')
    ;
    Route::post('spam/allow', [SubmissionsPageController::class, 'allow'])
        ->name($namePrefix.'spam.allow')
    ;
    Route::post('spam/delete', [SubmissionsPageController::class, 'delete'])
        ->defaults('spam', true)
        ->name($namePrefix.'spam.delete')
    ;
    Route::post('spam/block-ip-address', [SubmissionsPageController::class, 'blockIpAddress'])
        ->name($namePrefix.'spam.block-ip')
    ;
    Route::get('spam/{id}', [SubmissionsPageController::class, 'edit'])
        ->whereNumber('id')
        ->defaults('spam', true)
        ->name($namePrefix.'spam.edit')
    ;
    Route::get('spam/{formHandle}', [SubmissionsPageController::class, 'index'])
        ->where('formHandle', NativeCpRoutes::SPAM_HANDLE_PATTERN)
        ->defaults('spam', true)
        ->name($namePrefix.'spam.handle')
    ;

    Route::post('spam-submissions/set-status', [SubmissionsIndexMutationsController::class, 'setStatus'])
        ->defaults('spam', true)
        ->name($namePrefix.'spam-submissions.set-status')
    ;
    Route::post('spam-submissions/review', [SubmissionsIndexMutationsController::class, 'review'])
        ->name($namePrefix.'spam-submissions.review')
    ;

    // Export profiles / export notifications (+ mutations + quick-export).
    Route::get('export/export-dialogue', [QuickExportPageController::class, 'dialogue'])->name($namePrefix.'export.dialogue');
    Route::get('export', OverviewController::class)->name($namePrefix.'export.overview');
    Route::match(['GET', 'POST'], 'export/merge', MergeController::class)->name($namePrefix.'export.merge');
    Route::post('export/quick-export', [QuickExportPageController::class, 'export'])->name($namePrefix.'export.quick-export');
    Route::get('export/profiles', [ExportPagesController::class, 'profiles'])->name($namePrefix.'export.profiles');
    Route::get('export/profiles/new/{formHandle}', [ExportPagesController::class, 'createProfile'])
        ->where('formHandle', '[0-9a-zA-Z_\-]+')
        ->name($namePrefix.'export.profiles.new')
    ;
    Route::get('export/profiles/{id}', [ExportPagesController::class, 'editProfile'])
        ->whereNumber('id')
        ->name($namePrefix.'export.profiles.edit')
    ;
    Route::post('export/profiles/save', [ExportPagesController::class, 'saveProfile'])->name($namePrefix.'export.profiles.save');
    Route::post('export/profiles/delete', [ExportPagesController::class, 'deleteProfile'])->name($namePrefix.'export.profiles.delete');
    Route::post('export/profiles/export', [ExportPagesController::class, 'exportProfile'])->name($namePrefix.'export.profiles.export');
    Route::get('export/notifications', [ExportPagesController::class, 'notifications'])->name($namePrefix.'export.notifications');
    Route::get('export/notifications/new', [ExportPagesController::class, 'createNotification'])->name($namePrefix.'export.notifications.new');
    Route::get('export/notifications/{id}', [ExportPagesController::class, 'editNotification'])
        ->whereNumber('id')
        ->name($namePrefix.'export.notifications.edit')
    ;
    Route::post('export/notifications/save', [ExportPagesController::class, 'saveNotification'])->name($namePrefix.'export.notifications.save');
    Route::post('export/notifications/delete', [ExportPagesController::class, 'deleteNotification'])->name($namePrefix.'export.notifications.delete');

    // Notification templates (+ mutations + sender dialogue/send).
    Route::match(['get', 'post'], 'notifications/send-notification-dialogue', [NotificationsSenderController::class, 'dialogue'])
        ->name($namePrefix.'notifications.sender.dialogue')
    ;
    Route::post('notifications/send-notification', [NotificationsSenderController::class, 'send'])
        ->name($namePrefix.'notifications.sender.send')
    ;
    Route::get('notifications', [NotificationsPageController::class, 'redirectToNav'])->name($namePrefix.'notifications');
    Route::get('notifications/shared', [NotificationsPageController::class, 'sharedIndex'])->name($namePrefix.'notifications.shared');
    Route::get('notifications/shared/new', [NotificationsPageController::class, 'sharedCreate'])->name($namePrefix.'notifications.shared.new');
    Route::post('notifications/shared/save', [NotificationsPageController::class, 'sharedSave'])->name($namePrefix.'notifications.shared.save');
    Route::get('notifications/form-templates', [NotificationsPageController::class, 'formTemplatesIndex'])->name($namePrefix.'notifications.form-templates');
    Route::get('notifications/database', [NotificationsPageController::class, 'redirectToShared'])->name($namePrefix.'notifications.database');
    Route::get('notifications/database/new', [NotificationsPageController::class, 'redirectToCreate'])->name($namePrefix.'notifications.database.new');
    Route::get('notifications/shared/database/{id}', [NotificationsPageController::class, 'databaseEdit'])
        ->whereNumber('id')
        ->name($namePrefix.'notifications.database.edit')
    ;
    Route::get('notifications/database/{id}', [NotificationsPageController::class, 'redirectToSharedEditor'])
        ->whereNumber('id')
        ->defaults('type', 'database')
    ;
    Route::post('notifications/database/save', [NotificationsPageController::class, 'databaseSave'])->name($namePrefix.'notifications.database.save');
    Route::post('notifications/database/delete', [NotificationsPageController::class, 'databaseDelete'])->name($namePrefix.'notifications.database.delete');
    Route::post('notifications/database/duplicate', [NotificationsPageController::class, 'databaseDuplicate'])->name($namePrefix.'notifications.database.duplicate');
    Route::get('notifications/files', [NotificationsPageController::class, 'redirectToShared'])->name($namePrefix.'notifications.files');
    Route::get('notifications/files/new', [NotificationsPageController::class, 'redirectToCreate'])->name($namePrefix.'notifications.files.new');
    Route::get('notifications/shared/files/{id}', [NotificationsPageController::class, 'filesEdit'])
        ->where('id', NativeCpRoutes::NOTIFICATION_FILE_PATTERN)
        ->name($namePrefix.'notifications.files.edit')
    ;
    Route::get('notifications/files/{id}', [NotificationsPageController::class, 'redirectToSharedEditor'])
        ->where('id', NativeCpRoutes::NOTIFICATION_FILE_PATTERN)
        ->defaults('type', 'files')
    ;
    Route::post('notifications/files/save', [NotificationsPageController::class, 'filesSave'])->name($namePrefix.'notifications.files.save');
    Route::post('notifications/files/delete', [NotificationsPageController::class, 'filesDelete'])->name($namePrefix.'notifications.files.delete');
    Route::post('notifications/files/duplicate', [NotificationsPageController::class, 'filesDuplicate'])->name($namePrefix.'notifications.files.duplicate');
    Route::get('notifications/wrappers', [NotificationsPageController::class, 'wrappersIndex'])->name($namePrefix.'notifications.wrappers');
    Route::get('notifications/wrappers/new', [NotificationsPageController::class, 'wrappersCreate'])->name($namePrefix.'notifications.wrappers.new');
    Route::get('notifications/wrappers/{id}', [NotificationsPageController::class, 'wrappersEdit'])
        ->whereNumber('id')
        ->name($namePrefix.'notifications.wrappers.edit')
    ;
    Route::post('notifications/wrappers/save', [NotificationsPageController::class, 'wrappersSave'])->name($namePrefix.'notifications.wrappers.save');
    Route::post('notifications/wrappers/delete', [NotificationsPageController::class, 'wrappersDelete'])->name($namePrefix.'notifications.wrappers.delete');
    Route::post('notifications/wrappers/duplicate', [NotificationsPageController::class, 'wrappersDuplicate'])->name($namePrefix.'notifications.wrappers.duplicate');

    // PDF templates (+ mutations / preview).
    Route::get('notifications/pdf-templates', [PdfTemplatesPageController::class, 'index'])->name($namePrefix.'notifications.pdf-templates');
    Route::get('notifications/pdf-templates/new', [PdfTemplatesPageController::class, 'create'])->name($namePrefix.'notifications.pdf-templates.new');
    Route::get('notifications/pdf-templates/{id}', [PdfTemplatesPageController::class, 'edit'])
        ->whereNumber('id')
        ->name($namePrefix.'notifications.pdf-templates.edit')
    ;
    Route::post('notifications/pdf-templates/save', [PdfTemplatesPageController::class, 'save'])->name($namePrefix.'notifications.pdf-templates.save');
    Route::post('notifications/pdf-templates/delete', [PdfTemplatesPageController::class, 'delete'])->name($namePrefix.'notifications.pdf-templates.delete');
    Route::post('notifications/pdf-templates/duplicate', [PdfTemplatesPageController::class, 'duplicate'])->name($namePrefix.'notifications.pdf-templates.duplicate');
    Route::post('notifications/pdf-templates/preview', [PdfTemplatesPageController::class, 'preview'])->name($namePrefix.'notifications.pdf-templates.preview');
    Route::post('notifications/pdf-templates/preview-submissions', [PdfTemplatesPageController::class, 'previewSubmissions'])->name($namePrefix.'notifications.pdf-templates.preview-submissions');
    Route::get('settings/pdf-templates', [PdfTemplatesPageController::class, 'legacy'])->name($namePrefix.'settings.pdf-templates');
    Route::get('settings/pdf-templates/new', [PdfTemplatesPageController::class, 'legacy'])
        ->defaults('id', 'new')
        ->name($namePrefix.'settings.pdf-templates.new')
    ;
    Route::get('settings/pdf-templates/{id}', [PdfTemplatesPageController::class, 'legacy'])
        ->whereNumber('id')
        ->name($namePrefix.'settings.pdf-templates.edit')
    ;
};

Route::prefix(NativeCpRoutes::PARALLEL_PREFIX)->group(static fn () => $registerCpPages('freeform.cp.native.'));

if (NativeCpRoutes::isEnabled()) {
    Route::prefix(NativeCpRoutes::REAL_PREFIX)->group(static function () use ($registerCpPages) {
        $registerCpPages('freeform.cp.');

        // The bare `freeform` CP URL resolves the user's default view.
        Route::get('/', [SettingsPageController::class, 'defaultView'])->name('freeform.cp.default-view');
    });
}

Route::get(NativeCpRoutes::PARALLEL_PREFIX.'/default-view', [SettingsPageController::class, 'defaultView'])
    ->name('freeform.cp.native.default-view')
;
