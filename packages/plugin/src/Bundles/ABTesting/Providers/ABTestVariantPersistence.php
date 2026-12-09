<?php

namespace Solspace\Freeform\Bundles\ABTesting\Providers;

use CraftCms\Cms\Cms;
use Solspace\Freeform\Models\Eloquent\AbTestRepository;
use Solspace\Freeform\Records\AbTests\AbTestAssignmentRecord;
use Solspace\Freeform\Records\AbTests\AbTestRecord;
use Solspace\Freeform\Records\AbTests\AbTestVariantRecord;

use function CraftCms\Cms\craftAuth;

class ABTestVariantPersistence
{
    public function persistVariation(AbTestVariantRecord $record): bool
    {
        $test = $record->abTest;

        $this->persistCookie($test, $record);
        $this->persistUserAssignment($test, $record);

        return true;
    }

    public function getPersistedVariant(AbTestRecord $test): ?AbTestVariantRecord
    {
        $user = craftAuth()->user();
        if ($user) {
            $assignment = AbTestAssignmentRecord::findOne([
                'userId' => $user->id,
                'abTestId' => $test->id,
            ]);

            if ($assignment) {
                return $assignment->abTestVariant;
            }
        }

        $name = $this->getCookieName($test);
        if (!isset($_COOKIE[$name])) {
            return null;
        }

        $variation = AbTestVariantRecord::findOne([
            'abTestId' => $test->id,
            'uid' => $_COOKIE[$name],
        ]);

        if (!$variation) {
            return null;
        }

        if ($user) {
            $this->persistUserAssignment($test, $variation);
        }

        return $variation;
    }

    private function persistCookie(AbTestRecord $test, AbTestVariantRecord $variant): void
    {
        $name = $this->getCookieName($test);
        $value = $variant->uid;

        $generalConfig = Cms::config();

        setcookie(
            $name,
            $value,
            [
                'expires' => (int) strtotime('+1 year'),
                'path' => '/',
                'domain' => $generalConfig->defaultCookieDomain,
                'secure' => true,
                'httponly' => true,
                'samesite' => $generalConfig->sameSiteCookieValue ?? 'Lax',
            ]
        );
    }

    private function persistUserAssignment(AbTestRecord $test, AbTestVariantRecord $variant): void
    {
        $user = craftAuth()->user();
        if (!$user) {
            return;
        }

        $record = AbTestAssignmentRecord::findOne([
            'userId' => $user->id,
            'abTestId' => $test->id,
        ]);

        if ($record) {
            return;
        }

        $record = new AbTestAssignmentRecord();
        $record->userId = $user->id;
        $record->abTestId = $test->id;
        $record->abVariantId = $variant->id;
        if (AbTestRepository::isAvailable()) {
            $row = (new AbTestRepository())->createAssignmentRow([
                'userId' => (int) $record->userId,
                'abTestId' => (int) $record->abTestId,
                'abVariantId' => (int) $record->abVariantId,
            ]);
            AbTestAssignmentRecord::hydrateFromRow($record, $row);
        } else {
            $record->save();
        }
    }

    private function getCookieName(AbTestRecord $test): string
    {
        return 'freeform_ab_test_'.$test->uid;
    }
}
