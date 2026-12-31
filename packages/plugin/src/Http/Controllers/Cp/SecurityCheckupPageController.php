<?php

namespace Solspace\Freeform\Http\Controllers\Cp;

use CraftCms\Cms\Http\Responses\CpScreenResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Http\Controllers\Cp\Concerns\RendersCpTemplates;
use Solspace\Freeform\Library\Configuration\SecurityCheckup;
use Solspace\Freeform\Library\Configuration\TwigUsageScan;
use Solspace\Freeform\Library\Configuration\VersionStatus;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Library\Resources\SecurityCheckupLegacyAsset;
use Solspace\Freeform\Library\Resources\SoftAssetRegistrar;

final class SecurityCheckupPageController
{
    use RendersCpTemplates;

    public function index(Request $request, VersionStatus $versionStatus, SecurityCheckup $checkup): CpScreenResponse|Response
    {
        $this->requireAdmin();

        $rows = $checkup->rows();
        $categories = SecurityCheckup::CATEGORIES;
        $status = $request->query('status', '');
        $search = $request->query('q', '');
        $category = $request->query('category', '');
        abort_unless(\is_string($status) && \is_string($search) && \is_string($category), 400);
        $search = mb_substr(trim($search), 0, 100);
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
        })->groupBy(4)->map(static fn ($items): array => $items->values()->all())->all();

        $filters = compact('groups', 'categories', 'status', 'search', 'category', 'counts');
        if ('1' === $request->header('X-Freeform-Security-Checkup-Results')) {
            return $this->renderCpTemplate('freeform/settings/_security-checkup-results', $filters);
        }

        $checkedVersions = '1' === $request->query('checkVersions');

        return $this->renderCpScreen(
            'freeform/settings/_security-checkup',
            $filters + ['versions' => $versionStatus->cards($checkedVersions), 'checkedVersions' => $checkedVersions],
            static fn () => SoftAssetRegistrar::register(SecurityCheckupLegacyAsset::class),
        );
    }

    public function versions(VersionStatus $versionStatus): Response
    {
        $this->requireAdmin();

        return $this->renderCpTemplate('freeform/settings/_security-checkup-versions', ['versions' => $versionStatus->cards(true)]);
    }

    public function scan(Request $request, TwigUsageScan $scanner): CpScreenResponse|JsonResponse|Response
    {
        $this->requireAdmin();
        $report = $request->isMethod('POST') ? $scanner->run() : null;
        if (null !== $report) {
            $findings = collect($report['findings']);
            $report['groups'] = $findings->groupBy(['kind', 'category', 'item']);
            $report['issueCount'] = $findings->where('kind', '!=', 'opportunity')->count();

            if ($request->expectsJson()) {
                $panel = $this->renderCpTemplate('freeform/settings/_security-twig-scan-panel', ['report' => $report]);

                return response()->json(['html' => $panel->getContent()]);
            }
        }

        return $this->renderCpScreen(
            'freeform/settings/_security-checkup',
            ['scan' => true, 'report' => $report],
            static fn () => SoftAssetRegistrar::register(SecurityCheckupLegacyAsset::class),
        );
    }

    private function requireAdmin(): void
    {
        abort_unless(PermissionHelper::isAdmin(), 403);
    }
}
