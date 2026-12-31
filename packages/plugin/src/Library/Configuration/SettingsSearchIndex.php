<?php

namespace Solspace\Freeform\Library\Configuration;

use CraftCms\Cms\Cms;
use Solspace\Freeform\Freeform;

class SettingsSearchIndex
{
    private const PAGE_ONLY = ['setup', 'limited-users', 'statuses', 'content-integrations', 'demo-templates', 'ai', 'form-monitor', 'security-checkup', 'diagnostics'];

    private const LABELS = [
        'setup' => ['Plugin Name', 'Formatting Templates', 'Default Formatting Template', 'Email Notifications', 'AJAX'],
        'general' => [
            'Plugin Name',
            'Default View',
            'Plugin Badge',
            'Site-Aware Forms',
            'A/B Testing',
            'Update Submission Search Indexes',
            'Automatically Delete Old Submissions',
            'Apply to Forms',
            'Automatically Delete Old Unsubmitted Uploads',
        ],
        'submission-replies' => [
            'Allow Email Responses in the Control Panel',
            'Reply workflow',
            'Default Subject',
            'Default Opening Greeting',
            'Default Signature',
        ],
        'form-behavior' => [
            'Automatically Scroll to Form',
            'Prevent Duplicate Submissions (Idempotency Keys)',
            'Script Insert Location',
            'Save & Continue Later',
        ],
        'queue-processing' => [
            'Process Submissions in the Background',
            'Queue Job Priority',
        ],
        'form-builder' => [
            'Include Sample Formatting Templates',
            'Render HTML in Builder Previews',
            'HTML Block Twig Access',
            'Rich Text Toolbar',
            'Notification Template Toolbar',
            'Allowed Upload Volumes',
            'Creation Methods',
            'Allow Starting Points in Quick Setup',
            'Default AI Integration',
        ],
        'limited-users' => ['User Groups', 'Limited Functionality', 'Fields', 'Layout', 'Notifications', 'Integrations', 'Rules'],
        'spam' => [
            'Spam Protection Behavior',
            'Simulate Success',
            'Display Errors',
            'Bypass All Spam Checks for Logged in Users',
            'Use Spam Folder',
            'Automatically Purge Spam Submissions',
            'Days After Submission Date to Purge',
            'Form Submission Throttling',
            'Minimum Submit Time',
            'Form Submit Expiration',
        ],
        'template-manager' => [
            'Formatting Templates',
            'Success Templates',
            'Directory Path',
            'Email Notification Templates',
            'Template Method',
            'Template Storage Type',
            'Allow New Templates to be created inside the Form Builder',
            'New Template Type for Form Builder',
            'Control Panel Management for File-based Email Templates',
            'File Directory Path',
            'Default From Email for New Templates',
            'Default From Name for New Templates',
            'Template Conversion Utility',
        ],
        'statuses' => ['Name', 'Handle', 'Default Status', 'Color'],
        'content-integrations' => ['Content tools', 'Integration Icon', 'Field Containers', 'Matrix', 'Neo', 'Content Block'],
        'demo-templates' => ['Sample Templates', 'Formatting Templates', 'Code Pack'],
        'ai' => ['Usage', 'Credits', 'Billing', 'Purchase History'],
        'surveys' => ['Highlight Highest Ranking Option', 'Default Chart Types'],
        'notices-and-alerts' => [
            'Error Alert Recipients',
            'Developer Digest Email',
            'Developer Digest Email Frequency',
            'Stats Digest Email',
            'Stats Digest Email Frequency',
        ],
        'form-monitor' => ['Form Monitoring', 'Submission Checks', 'Email Delivery', 'Alerts'],
        'diagnostics' => [
            'Health Checks',
            'Database Integrity',
            'Project Configuration',
            'System Information',
        ],
        'activity' => [
            'Logging Style',
            'Activity Logging',
            'Recording mode',
            'Recorded events',
            'Storage limits',
            'Keep events for',
            'Event storage limit',
        ],
    ];

    private const DESCRIPTIONS = [
        'Custom Plugin Name' => 'Change the name shown for Freeform in the control panel.',
        'Control Panel Icon' => 'Choose the icon for Freeform in the sidebar, dashboard widgets, and field types.',
        'Default View' => 'Choose the page that opens when you enter Freeform.',
        'Form Creation Options' => 'Choose which options users see when creating a form.',
        'Queue Job Priority' => 'Set the priority of Freeform’s background jobs. Lower numbers run first.',
        'Allowed Upload Volumes' => 'Choose which asset volumes can store files uploaded through forms.',
        'Enable Search Index Updating on New Submissions' => 'Update the search index when a new submission is saved.',
        'Automatically Purge Submission Data' => 'Delete saved submissions after a specified number of days.',
        'Automatically Purge Unfinalized Assets' => 'Remove uploads that were never attached to a completed submission.',
        'Disable Submit Button on Form Submit' => 'Disable the submit button while a form is submitting.',
        'Prevent Duplicate Submissions (Idempotency Keys)' => 'Process repeated submissions from the same form instance only once.',
        'CSRF Token Refresh Method' => 'Choose when Freeform refreshes the form’s CSRF token.',
        'Script Insert Location' => 'Choose where Freeform’s scripts and styles are inserted.',
        'Script Insert Type' => 'Choose whether to load scripts and styles as files or inline.',
        'Freeform Session Context' => 'Choose how form context is stored between submissions.',
        'Session Length' => 'Set how long a form session lasts.',
        'Use Queue for AI Processing' => 'Process AI fields in the background using Craft’s queue.',
        'Use Queue for Email Notifications' => 'Send notification emails through Craft’s queue.',
        'Use Queue for Integrations' => 'Process integrations in the background using Craft’s queue.',
        'Use Queue Pinging Service' => 'Have Form Monitor trigger the queue on a schedule.',
        'Pinging Interval' => 'Set how often Form Monitor triggers the queue.',
        'Include Sample Formatting Templates' => 'Make Freeform’s sample formatting templates available in the form builder.',
        'Render HTML in Builder Previews' => 'Render HTML in field labels, option labels, and HTML blocks in builder previews. Disable this if markup disrupts the preview.',
        'HTML Block Twig Access' => 'Choose whether HTML blocks can use Twig and which variables are available. Twig must also be enabled on each HTML block.',
        'Rich Text Toolbar' => 'Choose the buttons available in rich text fields.',
        'Notification Template Toolbar' => 'Choose the buttons available in notification templates.',
        'Creation Methods' => 'Choose at least one method for Add new form. A single method opens directly without showing the chooser.',
        'Allow Starting Points in Quick Setup' => 'Turn this off to hide the Starting Point picker and always start Quick Setup with a blank form.',
        'Default AI Integration' => 'Preselect an integration for Create with AI. If no default is available, users choose one when creating a form.',
        'Live Render HTML Markup' => 'Preview rendered HTML in the form builder.',
        'Allow Twig to be enabled in HTML blocks' => 'Allow HTML blocks to opt in to Twig rendering.',
        'Spam Protection Behavior' => 'Choose how Freeform responds when it detects spam.',
        'Automatically Purge Spam Submissions' => 'Remove spam submissions after a specified number of days.',
        'Form Submission Throttling' => 'Limit how frequently a user can submit a form.',
        'Formatting Templates' => 'Set the folder for Twig templates that control form markup.',
        'Success Templates' => 'Set the folder for Twig templates that render success messages.',
        'Directory Path' => 'Choose an existing directory inside Craft’s templates folder.',
        'Email Notification Templates' => 'Configure which email templates are available and how they are stored.',
        'Template Method' => 'Choose whether you want to use form-specific templates, shared templates, or both.',
        'Template Storage Type' => 'Choose whether email templates are stored as files, in Craft, or both.',
        'Allow New Templates to be created inside the Form Builder' => 'Choose whether to allow admins to create new email notification templates inside the form builder.',
        'New Template Type for Form Builder' => 'Choose whether new notification templates are stored as files or in the database.',
        'Control Panel Management for File-based Email Templates' => 'Allows users to create and edit file-based email templates from the Notifications area and form builder.',
        'File Directory Path' => 'Choose the directory where file-based notification templates are stored.',
        'Default From Email for New Templates' => 'Set the sender email address for new notification templates.',
        'Default From Name for New Templates' => 'Set the sender name for new notification templates.',
        'Template Conversion Utility' => 'Convert database email templates to files and update the forms that use them.',
        'Default Chart Types' => 'Choose the default chart for each survey field type.',
        'Send Email Alerts for Failed Notifications' => 'Email selected recipients when a notification fails to send.',
        'Developer Digest Email Frequency' => 'Choose how often the developer digest is sent.',
        'Stats Digest Email Frequency' => 'Choose how often the submission stats digest is sent.',
        'Logging Style' => 'Choose how Freeform records new logs.',
        'Recorded events' => 'Choose the events Freeform records in the Activity Log.',
        'Keep events for' => 'Set how many days to keep recorded events.',
        'Event storage limit' => 'Set the maximum number of activity events to retain.',
    ];

    public static function forPage(string $handle, array $additionalLabels = []): array
    {
        $labels = [...(self::LABELS[$handle] ?? []), ...$additionalLabels];
        if ('form-behavior' === $handle && (Cms::config()->asyncCsrfInputs ?? false)) {
            $labels[] = 'CSRF Token Refresh Method';
        }

        $direct = !\in_array($handle, self::PAGE_ONLY, true);

        return array_map(
            static fn (string $label): array => [
                'source' => $label,
                'label' => Freeform::t($label),
                'description' => isset(self::DESCRIPTIONS[$label]) ? Freeform::t(self::DESCRIPTIONS[$label]) : null,
                'direct' => $direct,
            ],
            $labels
        );
    }
}
