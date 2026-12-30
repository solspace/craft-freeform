<?php

namespace Solspace\Freeform\Library\Configuration;

use Composer\InstalledVersions;
use Composer\Semver\Semver;

final class VersionCompatibility
{
    // Craft 5 database requirements. Tested lines come from migration CI and local QA.
    private const DATABASES = [
        'MySQL' => ['8.0.17', ['8.0', '8.4']],
        'MariaDB' => ['10.4.6', ['11.8']],
        'PostgreSQL' => ['13.0', ['16']],
    ];

    // Craft 5.12 and PHP 8.2 through 8.5 are covered by release QA.
    private const TESTED_CRAFT = ['5.12'];
    private const TESTED_PHP = ['8.2', '8.3', '8.4', '8.5'];

    public static function getInstalledChecks(): array
    {
        return self::assess(
            VersionStatus::getInstalledVersions(),
            self::requirements('solspace/craft-freeform'),
            self::requirements('craftcms/cms'),
        );
    }

    public static function assess(array $versions, array $freeformRequirements, array $craftRequirements): array
    {
        $craft = self::checkConstraint($versions['craft']['version'], [$freeformRequirements['craftcms/cms'] ?? null], self::TESTED_CRAFT, flagNewer: true);
        $craft['tested'] = 'Craft '.implode(', ', self::TESTED_CRAFT);
        $craft['testedLabel'] = 'Tested through {versions}';
        $php = self::checkConstraint($versions['php']['version'], [$freeformRequirements['php'] ?? null, $craftRequirements['php'] ?? null], self::TESTED_PHP, flagNewer: true);
        $php['tested'] = 'PHP '.self::TESTED_PHP[0].'–'.self::TESTED_PHP[array_key_last(self::TESTED_PHP)];
        $php['testedLabel'] = 'Tested with {versions}';
        $database = ['compatibility' => 'unverified'];
        $info = $versions['database'];
        if ($info['version'] && isset(self::DATABASES[$info['engine']])) {
            [$minimum, $tested] = self::DATABASES[$info['engine']];
            $database = self::checkConstraint($info['version'], ['>='.$minimum], $tested);
            $database['requirement'] = $minimum.'+';
            $database['tested'] = $info['engine'].' '.implode(', ', $tested);
        }

        $checks = [$craft['compatibility'], $php['compatibility'], $database['compatibility']];
        $versions['freeform']['compatibility'] = match (true) {
            \in_array('incompatible', $checks, true) => 'incompatible',
            \in_array('unverified', $checks, true) => 'unverified',
            default => 'compatible',
        };
        $versions['craft'] += $craft;
        $versions['php'] += $php;
        $versions['database'] += $database;

        return $versions;
    }

    private static function checkConstraint(string $version, array $constraints, array $tested, bool $flagNewer = false): array
    {
        $requirements = array_values(array_unique(array_filter($constraints, static fn ($constraint) => \is_string($constraint) && '' !== $constraint)));
        $result = ['compatibility' => 'unverified', 'requirement' => implode(' & ', $requirements), 'tested' => implode(', ', $tested)];
        if ('' === $version || !$requirements) {
            return $result;
        }

        try {
            foreach ($requirements as $requirement) {
                if (!Semver::satisfies($version, $requirement)) {
                    $result['compatibility'] = 'incompatible';

                    return $result;
                }
            }
        } catch (\UnexpectedValueException) {
            return $result;
        }

        if (\in_array(null, $constraints, true)) {
            return $result;
        }

        $stable = preg_match('/\A\d+(?:\.\d+){1,3}\z/', $version);
        $testedConstraint = implode(' || ', array_map(static fn ($line) => $line.'.*', $tested));
        $newerReleaseLine = $flagNewer
            && preg_match('/\A(\d+\.\d+)\b/', $version, $line)
            && version_compare($line[1], $tested[array_key_last($tested)], '>');
        $result['compatibility'] = match (true) {
            $stable && Semver::satisfies($version, $testedConstraint) => 'tested',
            $newerReleaseLine => 'untested',
            default => 'compatible',
        };

        return $result;
    }

    private static function requirements(string $package): array
    {
        $path = InstalledVersions::isInstalled($package) ? InstalledVersions::getInstallPath($package) : null;
        if (!$path || !is_readable($path.'/composer.json')) {
            return [];
        }

        $requirements = json_decode(file_get_contents($path.'/composer.json') ?: '', true)['require'] ?? null;

        return \is_array($requirements) ? $requirements : [];
    }
}
