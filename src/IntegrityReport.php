<?php
declare(strict_types=1);

/**
 * Kontrakt a validace výsledků 25 kontrol z gotha-api.
 * Neplatný nebo neúplný JSON se nesmí zobrazit jako datově bezchybný stav.
 */
final class IntegrityReport
{
    /** @var array<string,array<int,string>> Kontroly v pořadí ze zadání. */
    public const CHECKS = [
        'duplicate_wikidata' => ['item1_qid', 'item2_qid', 'wikidata_id'],
        'spouse_parent'      => ['item1_qid', 'item2_qid'],
        'one_way_marriage'   => ['item1_qid', 'item2_qid'],
        'multiple_births'    => ['item_qid', 'date1', 'date2'],
        'multiple_deaths'    => ['item_qid', 'date1', 'date2'],
        'birth_after_death'  => ['item_qid', 'birth_date', 'death_date'],
        'multiple_fathers'   => ['child_qid', 'father1_qid', 'father2_qid'],
        'multiple_mothers'   => ['child_qid', 'mother1_qid', 'mother2_qid'],
        'female_fathers'     => ['father_qid'],
        'male_mothers'       => ['mother_qid'],
        'self_parent'        => ['item_qid'],
        'self_spouse'        => ['item_qid'],
        'same_father_mother' => ['child_qid', 'parent_qid'],
        'multiple_genders'   => ['item_qid', 'gender1_qid', 'gender2_qid'],
        'parent_cycle'       => ['item_qid'],
        'relative_not_person' => ['item1_qid', 'item2_qid'],
        'child_born_before_parent' => ['child_qid', 'parent_qid', 'child_birth_date', 'parent_birth_date'],
        'child_born_after_mother_death' => ['child_qid', 'parent_qid', 'child_birth_date', 'parent_death_date'],
        'child_long_after_father_death' => ['child_qid', 'parent_qid', 'child_birth_date', 'parent_death_date'],
        'future_births'      => ['item_qid', 'birth_date'],
        'future_deaths'      => ['item_qid', 'death_date'],
        'extreme_lifespan'   => ['item_qid', 'birth_date', 'death_date'],
        'young_parents'      => ['child_qid', 'parent_qid', 'child_birth_date', 'parent_birth_date'],
        'old_mothers'        => ['child_qid', 'parent_qid', 'child_birth_date', 'parent_birth_date'],
        'old_fathers'        => ['child_qid', 'parent_qid', 'child_birth_date', 'parent_birth_date'],
    ];

    /** @var array<int,string> Kontroly, které jsou pouze upozorněním k posouzení. */
    public const WARNINGS = [
        'child_long_after_father_death',
        'future_births',
        'future_deaths',
        'extreme_lifespan',
        'young_parents',
        'old_mothers',
        'old_fathers',
    ];

    /**
     * @param array<string,mixed> $data Rozbalené data z gotha-api.
     * @return array<string,array<int,array<string,string>>>
     * @throws ApiException Při porušení kontraktu odpovědi.
     */
    public static function normalize(array $data): array
    {
        $checks = [];
        foreach (self::CHECKS as $name => $fields) {
            if (!array_key_exists($name, $data) || !is_array($data[$name])) {
                throw self::invalidResponse();
            }
            $checks[$name] = [];
            foreach ($data[$name] as $row) {
                if (!is_array($row)) {
                    throw self::invalidResponse();
                }
                $normalized = [];
                foreach ($fields as $field) {
                    $value = $row[$field] ?? null;
                    if (!is_string($value) || trim($value) === '') {
                        throw self::invalidResponse();
                    }
                    $value = trim($value);
                    $isQid = $field === 'wikidata_id' || substr($field, -4) === '_qid';
                    if ($isQid && preg_match('/^Q[1-9][0-9]*$/', $value) !== 1) {
                        throw self::invalidResponse();
                    }
                    $normalized[$field] = $value;
                }
                $checks[$name][] = $normalized;
            }
        }
        return $checks;
    }

    /**
     * Ověří úrovně všech kontrol; upozornění nesmí být prezentována jako jistá chyba.
     * @param array<string,mixed> $severities Úrovně z gotha-api.
     * @return array<string,string>
     */
    public static function severities(array $severities): array
    {
        $normalized = [];
        foreach (self::CHECKS as $name => $_fields) {
            $expected = in_array($name, self::WARNINGS, true) ? 'warning' : 'error';
            if (($severities[$name] ?? null) !== $expected) {
                throw self::invalidResponse();
            }
            $normalized[$name] = $expected;
        }
        return $normalized;
    }

    /**
     * Ověří odkazy na předvyplněný dotaz a jeho spuštění v centrálním QLever UI.
     * @param array<string,mixed> $links
     * @return array<string,string>
     */
    public static function qleverLinks(array $links): array
    {
        $normalized = [];
        foreach (self::CHECKS as $name => $_fields) {
            $url = $links[$name] ?? null;
            if (!is_string($url) || filter_var($url, FILTER_VALIDATE_URL) === false) {
                throw self::invalidResponse();
            }
            $uri = parse_url($url);
            if (
                !is_array($uri)
                || ($uri['scheme'] ?? '') !== 'https'
                || ($uri['host'] ?? '') !== 'qlever.daelba.eu'
                || ($uri['path'] ?? '') !== '/gotha'
                || isset($uri['user']) || isset($uri['pass']) || isset($uri['port']) || isset($uri['fragment'])
            ) {
                throw self::invalidResponse();
            }
            parse_str($uri['query'] ?? '', $params);
            $query = $params['query'] ?? null;
            if (!is_string($query) || trim($query) === '' || ($params['exec'] ?? null) !== '1') {
                throw self::invalidResponse();
            }
            $normalized[$name] = $url;
        }
        return $normalized;
    }

    /** @param mixed $value Čas UTC ze serveru, např. 2026-12-08T20:23:22Z. */
    public static function generatedAt($value): string
    {
        if (!is_string($value) || strlen($value) !== 20 || preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $value) !== 1) {
            throw self::invalidResponse();
        }
        return $value;
    }

    private static function invalidResponse(): ApiException
    {
        return new ApiException(
            ApiException::KIND_UPSTREAM,
            'Neplatná odpověď kontroly integrity z Gotha API.',
            502
        );
    }
}
