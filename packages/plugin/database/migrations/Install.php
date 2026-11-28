<?php

namespace Solspace\Freeform\Native\Migrations;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

final class Install extends Migration
{
    public function up(): void
    {
        Schema::create('freeform_activity', static function (Blueprint $table): void {
            $table->increments('id');
            $table->string('event', 32);
            $table->string('category', 20);
            $table->string('level', 10);
            $table->integer('formId')->nullable();
            $table->integer('submissionId')->nullable();
            $table->text('metadata')->nullable();
            $table->dateTime('resolvedAt')->nullable();
            $table->dateTime('dateCreated');
            $table->dateTime('dateUpdated');
            $table->uuid('uid')->nullable();
            $table->index(['dateCreated', 'id'], 'freeform_activity_dateCreated_id_idx');
            $table->index(['category', 'id'], 'freeform_activity_category_id_idx');
            $table->index(['level', 'id'], 'freeform_activity_level_id_idx');
            $table->index(['resolvedAt', 'level', 'dateCreated'], 'freeform_activity_resolvedAt_level_dateCreated_idx');
            $table->index(['event', 'id'], 'freeform_activity_event_id_idx');
            $table->index(['formId', 'id'], 'freeform_activity_formId_id_idx');
            $table->index(['submissionId', 'id'], 'freeform_activity_submissionId_id_idx');
        });

        Schema::create('freeform_forms', static function (Blueprint $table): void {
            $table->increments('id');
            $table->string('type', 200);
            $table->string('name', 100);
            $table->string('handle', 100)->unique();
            $table->unsignedInteger('spamBlockCount')->default(0);
            $table->longText('metadata')->nullable();
            $table->integer('order')->nullable();
            $table->unsignedInteger('createdByUserId')->nullable();
            $table->unsignedInteger('updatedByUserId')->nullable();
            $table->dateTime('dateArchived')->nullable();
            $table->dateTime('dateCreated');
            $table->dateTime('dateUpdated');
            $table->uuid('uid')->nullable();
            $table->index(['order'], 'freeform_forms_order_idx');
            $table->foreign('createdByUserId', 'freeform_forms_createdByUserId_fk')
                ->references('id')
                ->on('users')
                ->onDelete('set null')
                ->onUpdate('cascade');
            $table->foreign('updatedByUserId', 'freeform_forms_updatedByUserId_fk')
                ->references('id')
                ->on('users')
                ->onDelete('set null')
                ->onUpdate('cascade');
        });

        Schema::create('freeform_integrations', static function (Blueprint $table): void {
            $table->increments('id');
            $table->boolean('enabled')->nullable()->default(true);
            $table->boolean('legacy')->nullable()->default(false);
            $table->boolean('connectionEstablished')->nullable()->default(false);
            $table->string('name', 255);
            $table->string('handle', 255)->unique();
            $table->string('type', 50);
            $table->string('class', 255)->nullable();
            $table->longText('metadata')->nullable();
            $table->dateTime('dateCreated');
            $table->dateTime('dateUpdated');
            $table->uuid('uid')->nullable();
            $table->index(['type'], 'freeform_integrations_type_idx');
        });

        Schema::create('freeform_favorite_fields', static function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('userId')->nullable();
            $table->string('label', 255);
            $table->string('type', 255);
            $table->longText('metadata')->nullable();
            $table->dateTime('dateCreated');
            $table->dateTime('dateUpdated');
            $table->uuid('uid')->nullable();
            $table->foreign('userId', 'freeform_favorite_fields_userId_fk')
                ->references('id')
                ->on('users')
                ->onDelete('cascade');
        });

        Schema::create('freeform_notification_template_wrappers', static function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name');
            $table->string('handle');
            $table->text('description')->nullable();
            $table->longText('content');
            $table->dateTime('dateCreated');
            $table->dateTime('dateUpdated');
            $table->uuid('uid')->nullable();
            $table->unique(['handle'], 'freeform_notification_template_wrappers_handle');
        });

        Schema::create('freeform_statuses', static function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name', 255);
            $table->string('handle', 255)->unique();
            $table->string('color', 30)->nullable();
            $table->integer('sortOrder')->nullable();
            $table->dateTime('dateCreated');
            $table->dateTime('dateUpdated');
            $table->uuid('uid')->nullable();
        });

        Schema::create('freeform_unfinalized_files', static function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('assetId');
            $table->string('fieldHandle', 255)->nullable();
            $table->string('formToken', 255)->nullable();
            $table->dateTime('dateCreated');
            $table->dateTime('dateUpdated');
            $table->uuid('uid')->nullable();
            $table->index(['fieldHandle', 'formToken'], 'freeform_unfinalized_files_fieldHandle_formToken_idx');
            $table->foreign('assetId', 'freeform_unfinalized_files_assetId_fk')
                ->references('id')
                ->on('assets')
                ->onDelete('cascade');
        });

        Schema::create('freeform_export_settings', static function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('userId');
            $table->longText('setting')->nullable();
            $table->json('formatting')->nullable();
            $table->dateTime('dateCreated');
            $table->dateTime('dateUpdated');
            $table->uuid('uid')->nullable();
            $table->foreign('userId', 'freeform_export_settings_userId_fk')
                ->references('id')
                ->on('users')
                ->onDelete('cascade');
        });

        Schema::create('freeform_notification_log', static function (Blueprint $table): void {
            $table->increments('id');
            $table->string('type', 30);
            $table->string('identifier', 100)->nullable();
            $table->date('digestDate')->nullable();
            $table->string('name')->nullable();
            $table->dateTime('dateCreated');
            $table->dateTime('dateUpdated');
            $table->uuid('uid')->nullable();
            $table->index(['type', 'identifier', 'name', 'digestDate'], 'freeform_notification_log_idx_type_identifier_name_digestDate');
            $table->index(['type', 'dateCreated'], 'freeform_notification_log_type_dateCreated_idx');
        });

        Schema::create('freeform_rules', static function (Blueprint $table): void {
            $table->increments('id');
            $table->string('combinator', 20);
            $table->dateTime('dateCreated');
            $table->dateTime('dateUpdated');
            $table->uuid('uid')->nullable();
        });

        Schema::create('freeform_fields_type_groups', static function (Blueprint $table): void {
            $table->increments('id');
            $table->string('color', 10)->nullable();
            $table->string('label')->nullable();
            $table->longText('types');
            $table->dateTime('dateCreated');
            $table->dateTime('dateUpdated');
            $table->uuid('uid')->nullable();
        });

        Schema::create('freeform_limited_users', static function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name');
            $table->text('description');
            $table->longText('settings');
            $table->dateTime('dateCreated');
            $table->dateTime('dateUpdated');
            $table->uuid('uid')->nullable();
        });

        Schema::create('freeform_forms_groups', static function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('siteId');
            $table->string('label')->nullable();
            $table->integer('order');
            $table->dateTime('dateCreated');
            $table->dateTime('dateUpdated');
            $table->uuid('uid')->nullable();
            $table->foreign('siteId', 'freeform_forms_groups_siteId_fk')
                ->references('id')
                ->on('sites')
                ->onDelete('cascade');
        });

        Schema::create('freeform_pdf_templates', static function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name', 255);
            $table->text('description')->nullable();
            $table->text('fileName');
            $table->longText('body');
            $table->integer('sortOrder')->default(0);
            $table->dateTime('dateCreated');
            $table->dateTime('dateUpdated');
            $table->uuid('uid')->nullable();
        });

        Schema::create('freeform_ab_tests', static function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name', 255);
            $table->string('handle', 255);
            $table->text('description')->nullable();
            $table->dateTime('startDate')->nullable();
            $table->dateTime('endDate')->nullable();
            $table->dateTime('dateCreated');
            $table->dateTime('dateUpdated');
            $table->uuid('uid')->nullable();
            $table->unique(['handle'], 'freeform_ab_tests_idx_ab_tests_handle');
        });

        Schema::create('freeform_forms_sites', static function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('formId');
            $table->unsignedInteger('siteId');
            $table->dateTime('dateCreated');
            $table->dateTime('dateUpdated');
            $table->uuid('uid')->nullable();
            $table->unique(['siteId', 'formId'], 'freeform_forms_sites_siteId_formId_unq_idx');
            $table->foreign('formId', 'freeform_forms_sites_formId_fk')
                ->references('id')
                ->on('freeform_forms')
                ->onDelete('cascade');
            $table->foreign('siteId', 'freeform_forms_sites_siteId_fk')
                ->references('id')
                ->on('sites')
                ->onDelete('cascade');
        });

        Schema::create('freeform_forms_layouts', static function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('formId');
            $table->dateTime('dateCreated');
            $table->dateTime('dateUpdated');
            $table->uuid('uid')->nullable();
            $table->index(['formId'], 'freeform_forms_layouts_formId_idx');
            $table->foreign('formId', 'freeform_forms_layouts_formId_fk')
                ->references('id')
                ->on('freeform_forms')
                ->onDelete('cascade');
        });

        Schema::create('freeform_forms_notifications', static function (Blueprint $table): void {
            $table->increments('id');
            $table->string('class', 255);
            $table->unsignedInteger('formId');
            $table->boolean('enabled')->default(true);
            $table->longText('metadata')->nullable();
            $table->dateTime('dateCreated');
            $table->dateTime('dateUpdated');
            $table->uuid('uid')->nullable();
            $table->foreign('formId', 'freeform_forms_notifications_formId_fk')
                ->references('id')
                ->on('freeform_forms')
                ->onDelete('cascade');
        });

        Schema::create('freeform_export_profiles', static function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('formId');
            $table->string('name', 255)->unique();
            $table->integer('limit')->nullable();
            $table->string('dateRange', 255)->nullable();
            $table->string('rangeStart', 255)->nullable();
            $table->string('rangeEnd', 255)->nullable();
            $table->longText('fields');
            $table->longText('filters')->nullable();
            $table->text('statuses');
            $table->json('allowedExportTypes')->nullable();
            $table->json('formatting')->nullable();
            $table->dateTime('dateCreated');
            $table->dateTime('dateUpdated');
            $table->uuid('uid')->nullable();
            $table->foreign('formId', 'freeform_export_profiles_formId_fk')
                ->references('id')
                ->on('freeform_forms')
                ->onDelete('cascade');
        });

        Schema::create('freeform_saved_forms', static function (Blueprint $table): void {
            $table->increments('id');
            $table->string('sessionId', 100)->nullable();
            $table->unsignedInteger('formId');
            $table->string('token', 100);
            $table->longText('payload')->nullable();
            $table->dateTime('dateCreated');
            $table->dateTime('dateUpdated');
            $table->uuid('uid')->nullable();
            $table->index(['token'], 'freeform_saved_forms_token_idx');
            $table->index(['dateCreated'], 'freeform_saved_forms_dateCreated_idx');
            $table->index(['sessionId'], 'freeform_saved_forms_sessionId_idx');
            $table->foreign('formId', 'freeform_saved_forms_formId_fk')
                ->references('id')
                ->on('freeform_forms')
                ->onDelete('cascade');
        });

        Schema::create('freeform_forms_translations', static function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('formId');
            $table->unsignedInteger('siteId');
            $table->longText('translations');
            $table->dateTime('dateCreated');
            $table->dateTime('dateUpdated');
            $table->uuid('uid')->nullable();
            $table->unique(['formId', 'siteId'], 'freeform_forms_translations_formId_siteId_unq_idx');
            $table->foreign('formId', 'freeform_forms_translations_formId_fk')
                ->references('id')
                ->on('freeform_forms')
                ->onDelete('cascade');
            $table->foreign('siteId', 'freeform_forms_translations_siteId_fk')
                ->references('id')
                ->on('sites')
                ->onDelete('cascade');
        });

        Schema::create('freeform_forms_integrations', static function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('integrationId');
            $table->unsignedInteger('formId');
            $table->boolean('enabled')->default(true);
            $table->longText('metadata')->nullable();
            $table->dateTime('dateCreated');
            $table->dateTime('dateUpdated');
            $table->uuid('uid')->nullable();
            $table->foreign('integrationId', 'freeform_forms_integrations_integrationId_fk')
                ->references('id')
                ->on('freeform_integrations')
                ->onDelete('cascade');
            $table->foreign('formId', 'freeform_forms_integrations_formId_fk')
                ->references('id')
                ->on('freeform_forms')
                ->onDelete('cascade');
        });

        Schema::create('freeform_email_marketing_lists', static function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('integrationId');
            $table->string('resourceId', 255);
            $table->string('name', 255);
            $table->integer('memberCount')->nullable();
            $table->dateTime('dateCreated');
            $table->dateTime('dateUpdated');
            $table->uuid('uid')->nullable();
            $table->unique(['integrationId', 'resourceId'], 'freeform_email_marketing_lists_integrationId_resourceId_unq_idx');
            $table->foreign('integrationId', 'freeform_email_marketing_lists_integrationId_fk')
                ->references('id')
                ->on('freeform_integrations')
                ->onDelete('cascade');
        });

        Schema::create('freeform_crm_fields', static function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('integrationId');
            $table->text('label');
            $table->string('handle', 255);
            $table->string('type', 50);
            $table->string('category', 50)->nullable();
            $table->boolean('required')->nullable()->default(false);
            $table->longText('options')->nullable();
            $table->dateTime('dateCreated');
            $table->dateTime('dateUpdated');
            $table->uuid('uid')->nullable();
            $table->index(['type'], 'freeform_crm_fields_type_idx');
            $table->index(['integrationId', 'category'], 'freeform_crm_fields_integrationId_category_idx');
            $table->foreign('integrationId', 'freeform_crm_fields_integrationId_fk')
                ->references('id')
                ->on('freeform_integrations')
                ->onDelete('cascade');
        });

        Schema::create('freeform_notification_templates', static function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('formId')->nullable();
            $table->unsignedInteger('wrapperId')->nullable();
            $table->text('pdfTemplateIds')->nullable();
            $table->string('name', 255);
            $table->string('handle', 255);
            $table->string('subject', 255);
            $table->text('description')->nullable();
            $table->string('fromName', 255);
            $table->string('fromEmail', 255);
            $table->string('replyToName', 255)->nullable();
            $table->string('replyToEmail', 255)->nullable();
            $table->string('cc', 255)->nullable();
            $table->string('bcc', 255)->nullable();
            $table->mediumText('bodyHtml')->nullable();
            $table->mediumText('bodyText')->nullable();
            $table->boolean('autoText')->default(true);
            $table->boolean('includeAttachments')->nullable()->default(true);
            $table->string('presetAssets', 255)->nullable();
            $table->integer('sortOrder')->nullable();
            $table->dateTime('dateCreated');
            $table->dateTime('dateUpdated');
            $table->uuid('uid')->nullable();
            $table->index(['formId'], 'freeform_notification_templates_formId');
            $table->foreign('formId', 'freeform_notification_templates_formId_fk')
                ->references('id')
                ->on('freeform_forms')
                ->onDelete('cascade');
            $table->foreign('wrapperId', 'fk_wrapperId')
                ->references('id')
                ->on('freeform_notification_template_wrappers')
                ->onDelete('set null');
        });

        Schema::create('freeform_submissions', static function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('incrementalId');
            $table->unsignedInteger('userId')->nullable();
            $table->unsignedInteger('statusId')->nullable();
            $table->unsignedInteger('formId');
            $table->string('token', 100);
            $table->string('ip', 46)->nullable();
            $table->text('sourceUrl')->nullable();
            $table->boolean('isSpam')->nullable()->default(false);
            $table->boolean('isHidden')->nullable()->default(false);
            $table->string('idempotencyKey', 255)->nullable();
            $table->string('duplicateCheckIdentity', 64)->nullable();
            $table->string('requestId', 255)->nullable();
            $table->dateTime('dateCreated');
            $table->dateTime('dateUpdated');
            $table->uuid('uid')->nullable();
            $table->unique(['incrementalId'], 'freeform_submissions_incrementalId_unq_idx');
            $table->unique(['token'], 'freeform_submissions_token_unq_idx');
            $table->index(['idempotencyKey', 'formId', 'dateCreated'], 'freeform_submissions_idempotencyKey_formId_dateCreated_idx');
            $table->index(['formId', 'duplicateCheckIdentity'], 'freeform_submissions_duplicate_identity_idx');
            $table->foreign('id', 'freeform_submissions_id_fk')
                ->references('id')
                ->on('elements')
                ->onDelete('cascade');
            $table->foreign('userId', 'freeform_submissions_userId_fk')
                ->references('id')
                ->on('users')
                ->onDelete('cascade');
            $table->foreign('formId', 'freeform_submissions_formId_fk')
                ->references('id')
                ->on('freeform_forms')
                ->onDelete('cascade');
            $table->foreign('statusId', 'freeform_submissions_statusId_fk')
                ->references('id')
                ->on('freeform_statuses')
                ->onDelete('cascade');
        });

        Schema::create('freeform_rules_submit_form', static function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('formId');
            $table->dateTime('dateCreated');
            $table->dateTime('dateUpdated');
            $table->uuid('uid')->nullable();
            $table->foreign(['id'], 'freeform_fk_cbd843c419311b1d')
                ->references(['id'])
                ->on('freeform_rules')
                ->onDelete('cascade')
                ->onUpdate('cascade');
            $table->foreign(['formId'], 'freeform_fk_628d43d7fe76c4be')
                ->references(['id'])
                ->on('freeform_forms')
                ->onDelete('cascade')
                ->onUpdate('cascade');
        });

        Schema::create('freeform_forms_groups_entries', static function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('groupId');
            $table->unsignedInteger('formId');
            $table->integer('order');
            $table->dateTime('dateCreated');
            $table->dateTime('dateUpdated');
            $table->uuid('uid')->nullable();
            $table->foreign('groupId', 'freeform_forms_groups_entries_groupId_fk')
                ->references('id')
                ->on('freeform_forms_groups')
                ->onDelete('cascade');
            $table->foreign('formId', 'freeform_forms_groups_entries_formId_fk')
                ->references('id')
                ->on('freeform_forms')
                ->onDelete('cascade');
        });

        Schema::create('freeform_ab_tests_variants', static function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('abTestId');
            $table->unsignedInteger('formId');
            $table->integer('weight');
            $table->dateTime('dateCreated');
            $table->dateTime('dateUpdated');
            $table->uuid('uid')->nullable();
            $table->foreign('abTestId', 'fk_ab_tests_variants_abTestId')
                ->references('id')
                ->on('freeform_ab_tests')
                ->onDelete('cascade');
            $table->foreign('formId', 'fk_ab_tests_variants_formId')
                ->references('id')
                ->on('freeform_forms')
                ->onDelete('cascade');
        });

        Schema::create('freeform_forms_pages', static function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('formId');
            $table->unsignedInteger('layoutId');
            $table->string('label', 255);
            $table->integer('order')->nullable();
            $table->longText('metadata')->nullable();
            $table->dateTime('dateCreated');
            $table->dateTime('dateUpdated');
            $table->uuid('uid')->nullable();
            $table->index(['formId', 'order'], 'freeform_forms_pages_formId_order_idx');
            $table->foreign('formId', 'freeform_forms_pages_formId_fk')
                ->references('id')
                ->on('freeform_forms')
                ->onDelete('cascade');
            $table->foreign('layoutId', 'freeform_forms_pages_layoutId_fk')
                ->references('id')
                ->on('freeform_forms_layouts')
                ->onDelete('cascade');
        });

        Schema::create('freeform_forms_rows', static function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('formId');
            $table->unsignedInteger('layoutId');
            $table->integer('order')->nullable();
            $table->dateTime('dateCreated');
            $table->dateTime('dateUpdated');
            $table->uuid('uid')->nullable();
            $table->index(['formId', 'order'], 'freeform_forms_rows_formId_order_idx');
            $table->foreign('formId', 'freeform_forms_rows_formId_fk')
                ->references('id')
                ->on('freeform_forms')
                ->onDelete('cascade');
            $table->foreign('layoutId', 'freeform_forms_rows_layoutId_fk')
                ->references('id')
                ->on('freeform_forms_layouts')
                ->onDelete('cascade');
        });

        Schema::create('freeform_rules_notifications', static function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('notificationId');
            $table->boolean('send');
            $table->dateTime('dateCreated');
            $table->dateTime('dateUpdated');
            $table->uuid('uid')->nullable();
            $table->foreign(['id'], 'fk_notifications_ruleId')
                ->references(['id'])
                ->on('freeform_rules')
                ->onDelete('cascade')
                ->onUpdate('cascade');
            $table->foreign(['notificationId'], 'fk_notificationId')
                ->references(['id'])
                ->on('freeform_forms_notifications')
                ->onDelete('cascade')
                ->onUpdate('cascade');
        });

        Schema::create('freeform_export_notifications', static function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('profileId');
            $table->boolean('enabled')->nullable()->default(true);
            $table->string('name', 255)->unique();
            $table->string('fileType', 30);
            $table->string('fileName', 255)->nullable();
            $table->string('frequency', 20);
            $table->string('cronExpression', 255)->nullable();
            $table->longText('recipients');
            $table->string('subject', 255)->nullable();
            $table->text('message')->nullable();
            $table->dateTime('dateCreated');
            $table->dateTime('dateUpdated');
            $table->uuid('uid')->nullable();
            $table->foreign('profileId', 'freeform_export_notifications_profileId_fk')
                ->references('id')
                ->on('freeform_export_profiles')
                ->onDelete('cascade');
        });

        Schema::create('freeform_rules_integrations', static function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('integrationId');
            $table->boolean('push');
            $table->dateTime('dateCreated');
            $table->dateTime('dateUpdated');
            $table->uuid('uid')->nullable();
            $table->foreign(['id'], 'fk_integrations_ruleId')
                ->references(['id'])
                ->on('freeform_rules')
                ->onDelete('cascade')
                ->onUpdate('cascade');
            $table->foreign(['integrationId'], 'fk_integrationId')
                ->references(['id'])
                ->on('freeform_forms_integrations')
                ->onDelete('cascade')
                ->onUpdate('cascade');
        });

        Schema::create('freeform_email_marketing_fields', static function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('mailingListId');
            $table->string('label', 255);
            $table->string('handle', 255);
            $table->string('type', 50);
            $table->string('category', 50)->nullable();
            $table->boolean('required')->nullable()->default(false);
            $table->longText('options')->nullable();
            $table->dateTime('dateCreated');
            $table->dateTime('dateUpdated');
            $table->uuid('uid')->nullable();
            $table->index(['type'], 'freeform_email_marketing_fields_type_idx');
            $table->index(['mailingListId', 'category'], 'freeform_email_marketing_fields_mailingListId_category_idx');
            $table->foreign('mailingListId', 'freeform_email_marketing_fields_mailingListId_fk')
                ->references('id')
                ->on('freeform_email_marketing_lists')
                ->onDelete('cascade');
        });

        Schema::create('freeform_submissions_tracking_parameters', static function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('submissionId');
            $table->string('name', 255);
            $table->text('value')->nullable();
            $table->dateTime('dateCreated');
            $table->dateTime('dateUpdated');
            $table->uuid('uid')->nullable();
            $table->index(['submissionId', 'name'], 'freeform_submissions_tracking_parameters_submissionId_name');
            $table->foreign('submissionId', 'fk-freeform_submissions_tracking_parameters-submissionId')
                ->references('id')
                ->on('freeform_submissions')
                ->onDelete('cascade');
        });

        Schema::create('freeform_integrations_queue', static function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('submissionId');
            $table->string('integrationType', 50);
            $table->string('status', 50);
            $table->string('fieldHash', 20)->nullable();
            $table->dateTime('dateCreated');
            $table->dateTime('dateUpdated');
            $table->uuid('uid')->nullable();
            $table->index(['status'], 'freeform_integrations_queue_status_idx');
            $table->foreign('submissionId', 'freeform_integrations_queue_submissionId_fk')
                ->references('id')
                ->on('freeform_submissions')
                ->onDelete('cascade');
        });

        Schema::create('freeform_submission_notes', static function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('submissionId');
            $table->text('note')->nullable();
            $table->dateTime('dateCreated');
            $table->dateTime('dateUpdated');
            $table->uuid('uid')->nullable();
            $table->foreign('submissionId', 'freeform_submission_notes_submissionId_fk')
                ->references('id')
                ->on('freeform_submissions')
                ->onDelete('cascade');
        });

        Schema::create('freeform_spam_reason', static function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('submissionId');
            $table->string('reasonType', 100);
            $table->text('reasonMessage')->nullable();
            $table->longText('reasonValue')->nullable();
            $table->dateTime('dateCreated');
            $table->dateTime('dateUpdated');
            $table->uuid('uid')->nullable();
            $table->index(['submissionId', 'reasonType'], 'freeform_spam_reason_submissionId_reasonType_idx');
            $table->foreign('submissionId', 'freeform_spam_reason_submissionId_fk')
                ->references('id')
                ->on('freeform_submissions')
                ->onDelete('cascade');
        });

        Schema::create('freeform_ab_tests_assignments', static function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('userId');
            $table->unsignedInteger('abTestId');
            $table->unsignedInteger('abVariantId');
            $table->dateTime('dateCreated');
            $table->dateTime('dateUpdated');
            $table->uuid('uid')->nullable();
            $table->unique(['userId', 'abTestId'], 'freeform_ab_tests_assignments_idx_userId_abTestId');
            $table->foreign('userId', 'fk_ab_tests_assignments_userId')
                ->references('id')
                ->on('users')
                ->onDelete('cascade');
            $table->foreign('abTestId', 'fk_ab_tests_assignments_abTestId')
                ->references('id')
                ->on('freeform_ab_tests')
                ->onDelete('cascade');
            $table->foreign('abVariantId', 'fk_ab_tests_assignments_abVariantId')
                ->references('id')
                ->on('freeform_ab_tests_variants')
                ->onDelete('cascade');
        });

        Schema::create('freeform_ab_tests_statistics', static function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('abTestId');
            $table->unsignedInteger('abVariantId');
            $table->unsignedInteger('formId');
            $table->string('sessionId');
            $table->string('status', 20);
            $table->text('lastError')->nullable();
            $table->string('lastField', 255)->nullable();
            $table->dateTime('dateCreated');
            $table->dateTime('dateUpdated');
            $table->uuid('uid')->nullable();
            $table->index(['abTestId', 'status'], 'freeform_ab_tests_statistics_abTestId_status');
            $table->index(['abTestId', 'abVariantId', 'formId', 'status'], 'freeform_ab_tests_statistics_testId_variantId_formId_status');
            $table->index(['abTestId', 'abVariantId', 'formId', 'sessionId'], 'freeform_ab_tests_statistics_testId_variantId_formId_sessionId');
            $table->foreign('abTestId', 'fk_ab_tests_stats_abTestId')
                ->references('id')
                ->on('freeform_ab_tests')
                ->onDelete('cascade');
            $table->foreign('abVariantId', 'fk_ab_tests_stats_abVariantId')
                ->references('id')
                ->on('freeform_ab_tests_variants')
                ->onDelete('cascade');
            $table->foreign('formId', 'fk_ab_tests_stats_formId')
                ->references('id')
                ->on('freeform_forms')
                ->onDelete('cascade');
        });

        Schema::create('freeform_rules_pages', static function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('pageId');
            $table->dateTime('dateCreated');
            $table->dateTime('dateUpdated');
            $table->uuid('uid')->nullable();
            $table->foreign(['id'], 'freeform_fk_1108303efbfab575')
                ->references(['id'])
                ->on('freeform_rules')
                ->onDelete('cascade')
                ->onUpdate('cascade');
            $table->foreign(['pageId'], 'freeform_fk_1b428a6c734e1d9e')
                ->references(['id'])
                ->on('freeform_forms_pages')
                ->onDelete('cascade')
                ->onUpdate('cascade');
        });

        Schema::create('freeform_rules_buttons', static function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('pageId');
            $table->string('button', 30);
            $table->string('display', 10);
            $table->dateTime('dateCreated');
            $table->dateTime('dateUpdated');
            $table->uuid('uid')->nullable();
            $table->foreign(['id'], 'freeform_fk_c0f495240828ecdf')
                ->references(['id'])
                ->on('freeform_rules')
                ->onDelete('cascade')
                ->onUpdate('cascade');
            $table->foreign(['pageId'], 'freeform_fk_b9f1f277bdff10e2')
                ->references(['id'])
                ->on('freeform_forms_pages')
                ->onDelete('cascade')
                ->onUpdate('cascade');
        });

        Schema::create('freeform_forms_fields', static function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('formId');
            $table->string('type', 255);
            $table->longText('metadata')->nullable();
            $table->unsignedInteger('rowId')->nullable();
            $table->integer('order')->nullable();
            $table->dateTime('dateCreated');
            $table->dateTime('dateUpdated');
            $table->uuid('uid')->nullable();
            $table->index(['rowId', 'order'], 'freeform_forms_fields_rowId_order_idx');
            $table->foreign('formId', 'freeform_forms_fields_formId_fk')
                ->references('id')
                ->on('freeform_forms')
                ->onDelete('cascade');
            $table->foreign('rowId', 'freeform_forms_fields_rowId_fk')
                ->references('id')
                ->on('freeform_forms_rows')
                ->onDelete('set null');
        });

        Schema::create('freeform_payments', static function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('integrationId');
            $table->unsignedInteger('fieldId');
            $table->unsignedInteger('submissionId');
            $table->string('resourceId', 50)->nullable();
            $table->string('type', 20)->nullable();
            $table->float('amount')->nullable();
            $table->string('currency', 3)->nullable();
            $table->string('status', 40)->nullable();
            $table->string('link', 255)->nullable();
            $table->longText('metadata')->nullable();
            $table->dateTime('dateCreated');
            $table->dateTime('dateUpdated');
            $table->uuid('uid')->nullable();
            $table->unique(['integrationId', 'resourceId'], 'freeform_payments_integrationId_resourceId_unq_idx');
            $table->index(['integrationId', 'type'], 'freeform_payments_integrationId_type_idx');
            $table->index(['resourceId'], 'freeform_payments_resourceId_idx');
            $table->foreign('fieldId', 'freeform_payments_fieldId_fk')
                ->references('id')
                ->on('freeform_forms_fields')
                ->onDelete('cascade');
            $table->foreign('submissionId', 'freeform_payments_submissionId_fk')
                ->references('id')
                ->on('freeform_submissions')
                ->onDelete('cascade');
            $table->foreign('integrationId', 'freeform_payments_integrationId_fk')
                ->references('id')
                ->on('freeform_integrations')
                ->onDelete('cascade');
        });

        Schema::create('freeform_rules_fields', static function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('fieldId');
            $table->string('display', 10);
            $table->dateTime('dateCreated');
            $table->dateTime('dateUpdated');
            $table->uuid('uid')->nullable();
            $table->foreign(['id'], 'freeform_fk_9757be172977b3c0')
                ->references(['id'])
                ->on('freeform_rules')
                ->onDelete('cascade')
                ->onUpdate('cascade');
            $table->foreign(['fieldId'], 'freeform_fk_23f08334f90eb206')
                ->references(['id'])
                ->on('freeform_forms_fields')
                ->onDelete('cascade')
                ->onUpdate('cascade');
        });

        Schema::create('freeform_rules_conditions', static function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('ruleId');
            $table->unsignedInteger('fieldId');
            $table->string('operator', 20);
            $table->text('value');
            $table->dateTime('dateCreated');
            $table->dateTime('dateUpdated');
            $table->uuid('uid')->nullable();
            $table->foreign('ruleId', 'freeform_rules_conditions_ruleId_fk')
                ->references('id')
                ->on('freeform_rules')
                ->onDelete('cascade')
                ->onUpdate('cascade');
            $table->foreign(['fieldId'], 'freeform_fk_3df8d69caf96f82e')
                ->references(['id'])
                ->on('freeform_forms_fields')
                ->onDelete('cascade')
                ->onUpdate('cascade');
        });

        Schema::create('freeform_survey_preferences', static function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('userId');
            $table->unsignedInteger('fieldId');
            $table->string('chartType', 200);
            $table->dateTime('dateCreated');
            $table->dateTime('dateUpdated');
            $table->uuid('uid')->nullable();
            $table->foreign('userId', 'freeform_survey_preferences_userId_fk')
                ->references('id')
                ->on('users')
                ->onDelete('cascade');
            $table->foreign(['fieldId'], 'freeform_fk_6ce4b6aa3b7b995d')
                ->references(['id'])
                ->on('freeform_forms_fields')
                ->onDelete('cascade');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('freeform_survey_preferences');
        Schema::dropIfExists('freeform_rules_conditions');
        Schema::dropIfExists('freeform_rules_fields');
        Schema::dropIfExists('freeform_payments');
        Schema::dropIfExists('freeform_forms_fields');
        Schema::dropIfExists('freeform_rules_buttons');
        Schema::dropIfExists('freeform_rules_pages');
        Schema::dropIfExists('freeform_ab_tests_statistics');
        Schema::dropIfExists('freeform_ab_tests_assignments');
        Schema::dropIfExists('freeform_spam_reason');
        Schema::dropIfExists('freeform_submission_notes');
        Schema::dropIfExists('freeform_integrations_queue');
        Schema::dropIfExists('freeform_submissions_tracking_parameters');
        Schema::dropIfExists('freeform_email_marketing_fields');
        Schema::dropIfExists('freeform_rules_integrations');
        Schema::dropIfExists('freeform_export_notifications');
        Schema::dropIfExists('freeform_rules_notifications');
        Schema::dropIfExists('freeform_forms_rows');
        Schema::dropIfExists('freeform_forms_pages');
        Schema::dropIfExists('freeform_ab_tests_variants');
        Schema::dropIfExists('freeform_forms_groups_entries');
        Schema::dropIfExists('freeform_rules_submit_form');
        Schema::dropIfExists('freeform_submissions');
        Schema::dropIfExists('freeform_notification_templates');
        Schema::dropIfExists('freeform_crm_fields');
        Schema::dropIfExists('freeform_email_marketing_lists');
        Schema::dropIfExists('freeform_forms_integrations');
        Schema::dropIfExists('freeform_forms_translations');
        Schema::dropIfExists('freeform_saved_forms');
        Schema::dropIfExists('freeform_export_profiles');
        Schema::dropIfExists('freeform_forms_notifications');
        Schema::dropIfExists('freeform_forms_layouts');
        Schema::dropIfExists('freeform_forms_sites');
        Schema::dropIfExists('freeform_ab_tests');
        Schema::dropIfExists('freeform_pdf_templates');
        Schema::dropIfExists('freeform_forms_groups');
        Schema::dropIfExists('freeform_limited_users');
        Schema::dropIfExists('freeform_fields_type_groups');
        Schema::dropIfExists('freeform_rules');
        Schema::dropIfExists('freeform_notification_log');
        Schema::dropIfExists('freeform_export_settings');
        Schema::dropIfExists('freeform_unfinalized_files');
        Schema::dropIfExists('freeform_statuses');
        Schema::dropIfExists('freeform_notification_template_wrappers');
        Schema::dropIfExists('freeform_favorite_fields');
        Schema::dropIfExists('freeform_integrations');
        Schema::dropIfExists('freeform_forms');
        Schema::dropIfExists('freeform_activity');
    }
}
