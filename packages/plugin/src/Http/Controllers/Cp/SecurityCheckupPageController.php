<?php

namespace Solspace\Freeform\Http\Controllers\Cp;

use CraftCms\Cms\Http\Responses\CpScreenResponse;
use CraftCms\Cms\Support\Url;
use CraftCms\Cms\Utility\Utilities;
use CraftCms\Cms\Utility\Utilities\Updates;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Http\Controllers\Cp\Concerns\RendersCpTemplates;
use Solspace\Freeform\Library\Configuration\SecurityCheckup;
use Solspace\Freeform\Library\Configuration\TwigUsageScan;
use Solspace\Freeform\Library\Configuration\VersionStatus;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Library\Resources\SecurityCheckupLegacyAsset;
use Solspace\Freeform\Library\Resources\SoftAssetRegistrar;

use function CraftCms\Cms\craftAuth;

final class SecurityCheckupPageController
{
    use RendersCpTemplates;

    private const PATH = 'freeform/settings/security-checkup';
    private const SCAN_CACHE_PREFIX = 'freeform.security-checkup.twig-scan:';

    public function index(Request $request, VersionStatus $versionStatus, SecurityCheckup $checkup): CpScreenResponse|RedirectResponse|Response
    {
        $this->requireAdmin();

        $tabFilters = $this->filters($request);
        if ('twig-scan' === $request->query('tab')) {
            return redirect()->to(Url::cpUrl(self::PATH.'/twig-scan', $tabFilters));
        }

        $rows = $checkup->rows();
        $categories = SecurityCheckup::CATEGORIES;
        $status = $tabFilters['status'] ?? '';
        $search = $tabFilters['q'] ?? '';
        $category = $tabFilters['category'] ?? '';
        $terms = preg_split('/\s+/u', $search, flags: \PREG_SPLIT_NO_EMPTY) ?: [];
        $matches = $rows->filter(static function (array $row) use ($terms, $category, $categories): bool {
            [$label, , , , $group] = $row;
            $searchable = 'global' === $group
                ? Freeform::t($label).' '.Freeform::t($row[6])
                : $label.' '.($row[9] ?? '').' '.Freeform::t($categories[$group][0]).' '.Freeform::t($categories[$group][2]);

            return ('' === $category || $group === $category)
                && array_all($terms, static fn (string $term): bool => false !== mb_stripos($searchable, $term));
        });
        $enabled = $matches->filter(static fn (array $row): bool => $row[1])->count();
        $counts = ['all' => $matches->count(), 'enabled' => $enabled, 'disabled' => $matches->count() - $enabled];
        $groups = $matches->filter(static fn (array $row): bool => match ($status) {
            'enabled' => $row[1],
            'disabled' => !$row[1],
            default => true,
        })->groupBy(4)->map(static fn ($items): array => $items->sort(static fn (array $a, array $b): int => ($b[1] <=> $a[1]) ?: strnatcasecmp($a[0], $b[0]))->values()->all())->all();
        $group = $request->query('group');
        if (\is_string($group) && $group === $category && 'global' !== $group) {
            return $this->renderCpTemplate('freeform/settings/_security-checkup-rows', [
                'rows' => $groups[$group] ?? [],
                'status' => $status,
            ]);
        }
        $related = [
            'headless' => $rows->filter(static fn (array $row): bool => 'headless' === $row[4] && ($row[1] || 'Inactive' === $row[7]))->count(),
            'file-templates' => $rows->where(4, 'file-templates')->count(),
        ];
        $report = $this->lastScan($request);
        $scanDependencies = $report['dependencies'] ?? [];
        $siteParams = array_intersect_key($tabFilters, ['site' => true]);

        $filters = compact('groups', 'categories', 'status', 'search', 'category', 'counts', 'related', 'report', 'scanDependencies', 'siteParams', 'tabFilters');
        if ('1' === $request->header('X-Freeform-Security-Checkup-Results')) {
            return $this->renderCpTemplate('freeform/settings/_security-checkup-results', $filters);
        }

        $checkedVersions = '1' === $request->query('checkVersions');

        return $this->renderCpScreen(
            'freeform/settings/_security-checkup',
            $filters + ['versions' => $versionStatus->cards($checkedVersions), 'checkedVersions' => $checkedVersions, 'canViewUpdates' => app(Utilities::class)->checkAuthorization(Updates::class)],
            static fn () => SoftAssetRegistrar::register(SecurityCheckupLegacyAsset::class),
        );
    }

    public function versions(VersionStatus $versionStatus): Response
    {
        $this->requireAdmin();

        return $this->renderCpTemplate('freeform/settings/_security-checkup-versions', [
            'versions' => $versionStatus->cards(true),
            'canViewUpdates' => app(Utilities::class)->checkAuthorization(Updates::class),
        ]);
    }

    public function scan(Request $request, TwigUsageScan $scanner): CpScreenResponse|JsonResponse|RedirectResponse|Response
    {
        $this->requireAdmin();
        $tabFilters = $this->filters($request);
        if ($request->isMethod('POST')) {
            $report = $scanner->run();
            // Cache the report separately so concurrent control panel requests cannot overwrite it.
            Cache::put($this->scanKey($request), $report, now()->addMinutes((int) config('session.lifetime', 120)));
            if (!$request->expectsJson()) {
                return redirect()->to(Url::cpUrl(self::PATH.'/twig-scan', $tabFilters), 303);
            }
        } else {
            $report = $this->lastScan($request);
        }
        if (null !== $report) {
            $findings = collect($report['findings']);
            $report['groups'] = $findings->groupBy(['kind', 'category', 'item']);
            $report['issueCount'] = $findings->where('kind', '!=', 'opportunity')->unique('item')->count();
            $report['findingCount'] = $findings->unique(static fn (array $finding): string => $finding['item'].':'.$finding['kind'])->count();

            if ($request->isMethod('POST')) {
                $panel = $this->renderCpTemplate('freeform/settings/_security-twig-scan-panel', compact('report', 'tabFilters'));

                return response()->json(['html' => $panel->getContent()]);
            }
        }

        return $this->renderCpScreen(
            'freeform/settings/_security-checkup',
            ['scan' => true, 'report' => $report, 'tabFilters' => $tabFilters],
            static fn () => SoftAssetRegistrar::register(SecurityCheckupLegacyAsset::class),
        );
    }

    private function lastScan(Request $request): ?array
    {
        $scan = Cache::get($this->scanKey($request));

        return \is_array($scan) ? $scan : null;
    }

    private function scanKey(Request $request): string
    {
        return self::SCAN_CACHE_PREFIX.hash('sha256', implode(':', [
            $request->getSchemeAndHttpHost(), craftAuth()->id(), $request->session()->getId(),
        ]));
    }

    private function filters(Request $request): array
    {
        $status = $request->query('status', '');
        $q = $request->query('q', '');
        $category = $request->query('category', '');
        $site = $request->query('site', '');
        abort_unless(\is_string($status) && \is_string($q) && \is_string($category) && \is_string($site), 400);
        $category = match ($category) {
            'database-notifications' => 'shared-templates',
            'file-notifications' => 'file-templates',
            'html-embeds' => 'embeds',
            'return-url-destinations' => 'legacy-destinations',
            'upload-locations' => 'upload-location-twig',
            default => $category,
        };

        return array_filter([
            'q' => mb_substr(trim($q), 0, 120),
            'category' => isset(SecurityCheckup::CATEGORIES[$category]) ? $category : '',
            'status' => \in_array($status, ['enabled', 'disabled'], true) ? $status : '',
            'site' => $site,
        ], static fn (string $value): bool => '' !== $value);
    }

    private function requireAdmin(): void
    {
        abort_unless(PermissionHelper::isAdmin(), 403);
    }
}
