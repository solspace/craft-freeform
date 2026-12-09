<?php

namespace Solspace\Freeform\Library\Submissions;

use Solspace\Freeform\Freeform;

class ReplyNameShortcuts
{
    private const ALIASES = [
        'fullName' => [
            'full name', 'your full name', 'customer full name', 'contact full name', 'first and last name',
            'nom complet', 'votre nom complet', 'nom et prénom', 'prénom et nom',
            'vollständiger name', 'ihr vollständiger name', 'vor und nachname', 'vorname und nachname',
            'nome completo', 'nome e cognome', 'volledige naam', 'voor en achternaam',
            'voornaam en achternaam', 'nombre completo', 'nombres y apellidos', 'nombre y apellidos',
            'nome e sobrenome', 'nome e apelido',
        ],
        'name' => [
            'name', 'your name', 'customer name', 'contact name', 'submitter name',
            'votre nom', 'ihr name', 'dein name', 'il tuo nome', 'jouw naam', 'uw naam', 'naam',
            'tu nombre', 'su nombre', 'seu nome', 'o seu nome',
        ],
        'firstName' => [
            'first name', 'given name', 'forename', 'your first name', 'customer first name', 'contact first name',
            'prénom', 'votre prénom', 'vorname', 'ihr vorname', 'voornaam', 'jouw voornaam',
            'primer nombre', 'nome proprio', 'primeiro nome', 'nome di battesimo',
        ],
        'lastName' => [
            'last name', 'family name', 'surname', 'your last name', 'customer last name', 'contact last name',
            'nom de famille', 'nachname', 'familienname', 'achternaam', 'familienaam',
            'cognome', 'apellido', 'apellidos', 'sobrenome', 'apelido',
        ],
        'firstOrFull' => ['nombre', 'nombres', 'nome'],
        'lastOrFull' => ['nom'],
    ];

    /**
     * @param array<array{handle: string, label: string, value: string}> $fields
     *
     * @return array<array{handle: string, label: string, value: string, shortcut?: bool}>
     */
    public static function prependTo(array $fields): array
    {
        $byHandle = $candidates = [];
        $aliases = self::aliases();
        foreach ($fields as $field) {
            $byHandle[mb_strtolower($field['handle'])] = $field;
            $handle = $aliases[self::normalize($field['handle'])] ?? null;
            $label = $aliases[self::normalize($field['label'])] ?? null;
            if (!$handle && !$label) {
                continue;
            }

            $explicit = ['fullName', 'firstName', 'lastName'];
            $kind = (\in_array($label, $explicit, true) && !\in_array($handle, $explicit, true))
                || ('name' === $handle && \in_array($label, ['firstOrFull', 'lastOrFull'], true))
                ? $label
                : ($handle ?? $label);
            $score = $kind === $handle ? ($handle === $label ? 3 : 2) : 1;
            $candidates[$kind][$score][] = $field['value'];
        }

        $full = self::best($candidates['fullName'] ?? []);
        $given = self::best($candidates['firstName'] ?? []);
        $family = self::best($candidates['lastName'] ?? []);
        $firstOrFull = self::best($candidates['firstOrFull'] ?? []);
        $lastOrFull = self::best($candidates['lastOrFull'] ?? []);

        // A matching other half clarifies labels such as “Prénom / Nom” and “Nombre / Apellidos”.
        if (!isset($candidates['lastName']) && $given) {
            $family = $lastOrFull;
        }
        if (!isset($candidates['firstName']) && $family && $firstOrFull) {
            $given = preg_replace('/\s+'.preg_quote($family, '/').'$/iu', '', $firstOrFull);
        }

        $pairedName = $given && $family ? $given.' '.$family : null;
        $name = $full ?? $pairedName ?? self::best($candidates['name'] ?? []) ?? $firstOrFull ?? $lastOrFull ?? $given;
        if (!isset($candidates['firstName'])) {
            $given ??= self::inferFirstName($name);
        }

        $shortcuts = [];
        foreach ([
            'name' => ['Name', $name],
            'firstName' => ['First Name', $given],
            'lastName' => ['Last Name', $family],
        ] as $handle => [$label, $value]) {
            if (null === $value) {
                continue;
            }

            $key = strtolower($handle);
            if (isset($byHandle[$key]) && $byHandle[$key]['value'] !== $value) {
                continue;
            }

            $shortcuts[] = $byHandle[$key] ?? [
                'handle' => $handle,
                'label' => Freeform::t($label),
                'value' => $value,
                'shortcut' => true,
            ];
            unset($byHandle[$key]);
        }

        return [...$shortcuts, ...array_values($byHandle)];
    }

    private static function best(array $candidates): ?string
    {
        if (!$candidates) {
            return null;
        }

        $strongest = array_values(array_unique($candidates[max(array_keys($candidates))]));

        return 1 === \count($strongest) ? $strongest[0] : null;
    }

    private static function inferFirstName(?string $name): ?string
    {
        // Avoid comma-form names (family name first) and scripts where token order may be reversed.
        if (!$name || str_contains($name, ',') || !preg_match('/^([\p{Latin}][\p{Latin}\p{M}\'’\-]*)\s+\p{Latin}/u', $name, $match)) {
            return null;
        }

        return \in_array(self::normalize($match[1]), ['mr', 'mrs', 'ms', 'dr', 'prof', 'herr', 'frau', 'mme', 'mlle', 'sr', 'sra'], true)
            ? null
            : $match[1];
    }

    private static function aliases(): array
    {
        static $aliases = null;
        if (null === $aliases) {
            foreach (self::ALIASES as $kind => $names) {
                foreach ($names as $name) {
                    $aliases[self::normalize($name)] = $kind;
                }
            }
        }

        return $aliases;
    }

    private static function normalize(string $name): string
    {
        $name = \Normalizer::normalize($name, \Normalizer::FORM_D) ?: $name;

        return preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower($name)) ?? '';
    }
}
