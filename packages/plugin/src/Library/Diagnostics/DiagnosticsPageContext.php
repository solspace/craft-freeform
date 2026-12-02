<?php

/**
 * Freeform for Craft CMS.
 *
 * @author        Solspace, Inc.
 * @copyright     Copyright (c) 2008-2026, Solspace, Inc.
 *
 * @see           https://docs.solspace.com/craft/freeform
 *
 * @license       https://docs.solspace.com/license-agreement
 */

namespace Solspace\Freeform\Library\Diagnostics;

use Solspace\Freeform\Freeform;
use Solspace\Freeform\Services\DiagnosticsService;
use Solspace\Freeform\Services\PreflightService;

/**
 * Template context + report/banner compilation for the Diagnostics CP pages ( CP HTML
 * compatibility). Extracted from the Yii `DiagnosticsController` so the Yii action and the native
 * `Http\Controllers\Cp\DiagnosticsPageController` share ONE implementation.
 *
 * Framework-free: only services and `Freeform::t()`.
 */
final class DiagnosticsPageContext
{
    /**
     * Variables for `freeform/settings/_diagnostics`.
     *
     * @return array<string, mixed>
     */
    public static function index(DiagnosticsService $diagnostics): array
    {
        $server = $diagnostics->getServerChecks();
        $site = $diagnostics->getSiteChecks();
        $stats = $diagnostics->getFreeformStats();
        $configurations = $diagnostics->getFreeformConfigurations();
        $integrations = $diagnostics->getFreeformIntegrations();
        $formType = $diagnostics->getFreeformFormType();
        $modules = $diagnostics->getCraftModules();

        $combined = array_merge($server, $site, $stats, $configurations, $integrations, $formType, $modules);
        [$warnings, $suggestions, $notices] = self::compileBanners($combined);

        $report = self::compileReport([
            Freeform::t('Server Checks') => $server,
            Freeform::t('Site Settings') => $site,
            ...$configurations,
            Freeform::t('Statistics') => $stats,
            Freeform::t('Integrations') => $integrations,
            Freeform::t('Form Types') => $formType,
            Freeform::t('Modules') => $modules,
        ]);

        return [
            'server' => $server,
            'site' => $site,
            'stats' => $stats,
            'configurations' => $configurations,
            'integrations' => $integrations,
            'formType' => $formType,
            'modules' => $modules,
            'warnings' => $warnings,
            'suggestions' => $suggestions,
            'notices' => $notices,
            'bannerCounts' => ['error' => \count($warnings), 'warning' => \count($suggestions), 'notice' => \count($notices)],
            'report' => $report,
            'readOnly' => false,
        ];
    }

    /**
     * Variables for `freeform/settings/_craft-preflight`.
     *
     * @return array<string, mixed>
     */
    public static function preflight(PreflightService $preflight): array
    {
        [$warnings, $suggestions, $notices] = self::compileBanners($preflight->getItems());

        return [
            'warnings' => $warnings,
            'suggestions' => $suggestions,
            'notices' => $notices,
            'bannerCounts' => ['error' => \count($warnings), 'warning' => \count($suggestions), 'notice' => \count($notices)],
            'readOnly' => false,
        ];
    }

    /**
     * @param array<int|string, mixed> $sections heading => items
     */
    public static function compileReport(array $sections): string
    {
        $lines = [
            Freeform::t('Freeform Diagnostics'),
            Freeform::t('Generated at {timestamp}', ['timestamp' => gmdate('Y-m-d H:i:s').' UTC']),
        ];

        foreach ($sections as $heading => $items) {
            if (!$items) {
                continue;
            }

            $lines[] = '';
            $lines[] = $heading;
            $lines = array_merge($lines, self::compileReportItems($items));
        }

        return implode("\n", $lines);
    }

    /**
     * @param array<int|string, mixed> $items
     *
     * @return string[]
     */
    public static function compileReportItems(array $items): array
    {
        $lines = [];
        foreach ($items as $heading => $item) {
            if (\is_array($item)) {
                $lines[] = $heading;
                $lines = array_merge($lines, self::compileReportItems($item));

                continue;
            }

            $markup = (string) $item->getMarkup();
            if ('' === $markup) {
                continue;
            }

            $status = null;
            if ($item->getWarnings()) {
                $status = 'Potential issue';
            } elseif ($item->getSuggestions()) {
                $status = 'Warning';
            } elseif ($item->getNotices()) {
                $status = 'Notice';
            } elseif (preg_match('/\bdiag-(enabled|disabled|warning|info)\b/', $markup, $matches)) {
                $status = match ($matches[1]) {
                    'enabled' => 'Enabled / Valid',
                    'disabled' => 'Disabled',
                    'warning' => 'Potential issue',
                    'info' => 'Notice',
                };
            }

            $lines[] = self::reportText($markup).($status ? ' ['.Freeform::t($status).']' : '');
            foreach ($item->getAllValidators() as $validator) {
                $lines[] = '  - '.self::reportText((string) $validator->getMessage());
            }
        }

        return $lines;
    }

    public static function reportText(string $markup): string
    {
        return trim(html_entity_decode(strip_tags($markup), \ENT_QUOTES | \ENT_HTML5, 'UTF-8'));
    }

    /**
     * @param iterable<int|string, mixed> $items
     *
     * @return array{0: array, 1: array, 2: array} [warnings, suggestions, notices]
     */
    public static function compileBanners(iterable $items): array
    {
        $warnings = $suggestions = $notices = [];
        foreach ($items as $item) {
            if (\is_array($item)) {
                [$subWarnings, $subSuggestions, $subNotices] = self::compileBanners($item);
                $warnings = array_merge($warnings, $subWarnings);
                $suggestions = array_merge($suggestions, $subSuggestions);
                $notices = array_merge($notices, $subNotices);

                continue;
            }

            if ($item->getWarnings()) {
                $warnings = array_merge($warnings, $item->getWarnings());
            }

            if ($item->getNotices()) {
                $notices = array_merge($notices, $item->getNotices());
            }

            if ($item->getSuggestions()) {
                $suggestions = array_merge($suggestions, $item->getSuggestions());
            }
        }

        return [$warnings, $suggestions, $notices];
    }
}
