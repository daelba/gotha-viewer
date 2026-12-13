<?php
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';
require_once ROOT_DIR . '/src/ApiClient.php';

$data = [
    'duplicate_wikidata' => [[
        'item1_qid' => 'Q854', 'item2_qid' => 'Q914', 'wikidata_id' => 'Q322501',
    ]],
    'spouse_parent' => [],
    'one_way_marriage' => [['item1_qid' => 'Q10', 'item2_qid' => 'Q11']],
    'multiple_births' => [[
        'item_qid' => 'Q12', 'date1' => '1800-01-13', 'date2' => '<script>alert(1)</script>',
    ]],
    'multiple_deaths' => [],
    'birth_after_death' => [[
        'item_qid' => 'Q14', 'birth_date' => '1900-01-01', 'death_date' => '1899-12-31',
    ]],
    'multiple_fathers' => [[
        'child_qid' => 'Q20', 'father1_qid' => 'Q21', 'father2_qid' => 'Q22',
    ]],
    'multiple_mothers' => [[
        'child_qid' => 'Q23', 'mother1_qid' => 'Q24', 'mother2_qid' => 'Q25',
    ]],
    'female_fathers' => [['father_qid' => 'Q26']],
    'male_mothers' => [['mother_qid' => 'Q27']],
    'self_parent' => [['item_qid' => 'Q30']],
    'self_spouse' => [['item_qid' => 'Q31']],
    'same_father_mother' => [['child_qid' => 'Q32', 'parent_qid' => 'Q33']],
    'multiple_genders' => [['item_qid' => 'Q34', 'gender1_qid' => 'Q636', 'gender2_qid' => 'Q637']],
    'parent_cycle' => [['item_qid' => 'Q37']],
    'relative_not_person' => [['item1_qid' => 'Q38', 'item2_qid' => 'Q39']],
    'child_born_before_parent' => [[
        'child_qid' => 'Q40', 'parent_qid' => 'Q41',
        'child_birth_date' => '1900-01-01', 'parent_birth_date' => '1901-01-01',
    ]],
    'child_born_after_mother_death' => [[
        'child_qid' => 'Q42', 'parent_qid' => 'Q43',
        'child_birth_date' => '1901-01-01', 'parent_death_date' => '1900-01-01',
    ]],
    'child_long_after_father_death' => [[
        'child_qid' => 'Q44', 'parent_qid' => 'Q45',
        'child_birth_date' => '1902-01-01', 'parent_death_date' => '1900-01-01',
    ]],
    'future_births' => [['item_qid' => 'Q46', 'birth_date' => '2999-01-01']],
    'future_deaths' => [['item_qid' => 'Q47', 'death_date' => '2998-01-01']],
    'extreme_lifespan' => [[
        'item_qid' => 'Q48', 'birth_date' => '1800-01-01', 'death_date' => '1921-01-01',
    ]],
    'young_parents' => [[
        'child_qid' => 'Q49', 'parent_qid' => 'Q50',
        'child_birth_date' => '1911-01-01', 'parent_birth_date' => '1900-01-01',
    ]],
    'old_mothers' => [[
        'child_qid' => 'Q51', 'parent_qid' => 'Q52',
        'child_birth_date' => '1961-01-01', 'parent_birth_date' => '1900-01-01',
    ]],
    'old_fathers' => [[
        'child_qid' => 'Q53', 'parent_qid' => 'Q54',
        'child_birth_date' => '1981-01-01', 'parent_birth_date' => '1900-01-01',
    ]],
];
$fails = [];
$expect = static function (bool $condition, string $message) use (&$fails): void {
    if (!$condition) {
        $fails[] = $message;
    }
};

$checks = IntegrityReport::normalize($data);
$qleverLinks = [];
foreach (IntegrityReport::CHECKS as $name => $_fields) {
    $qleverLinks[$name] = 'https://qlever.daelba.eu/gotha?query='
        . rawurlencode('SELECT ?' . $name . ' WHERE { ?x ?y ?z & ?a }')
        . '&exec=1';
}
$qleverLinks = IntegrityReport::qleverLinks($qleverLinks);
$severities = [];
foreach (IntegrityReport::CHECKS as $name => $_fields) {
    $severities[$name] = in_array($name, IntegrityReport::WARNINGS, true) ? 'warning' : 'error';
}
$severities = IntegrityReport::severities($severities);
$expect(IntegrityReport::WARNINGS === [
    'child_long_after_father_death',
    'future_births',
    'future_deaths',
    'extreme_lifespan',
    'young_parents',
    'old_mothers',
    'old_fathers',
], 'Seznam upozornění musí odpovídat schváleným sedmi heuristikám.');
$generatedAt = IntegrityReport::generatedAt('2026-12-08T20:23:22Z');
$html = View::render('check', [
    'checks' => $checks,
    'qleverLinks' => $qleverLinks,
    'severities' => $severities,
    'generatedAt' => $generatedAt,
]);
$expect(substr_count($html, 'class="integrity-check"') === 25, 'Stránka musí mít 25 sekcí.');
$expect(substr_count($html, 'class="flash integrity-empty"') === 2, 'Dvě prázdné kontroly musí mít prázdný stav.');
$expect(strpos($html, 'https://gotha-wb.daelba.eu/wiki/Item:Q854') !== false, 'QID musí odkazovat do Gotha Wikibase.');
$expect(strpos($html, 'https://www.wikidata.org/wiki/Q322501') !== false, 'Wikidata ID musí odkazovat na Wikidata.');
$expect(strpos($html, '&lt;script&gt;alert(1)&lt;/script&gt;') !== false, 'Text hodnoty musí být escapovaný.');
$expect(strpos($html, '<script>alert(1)</script>') === false, 'Nikdy se nesmí vykreslit HTML z API.');
$expect(substr_count($html, 'class="integrity-query-link"') === 25, 'Každá kontrola musí mít odkaz do QLever UI.');
$expect(substr_count($html, 'class="integrity-warning"') === 7, 'Sedm kontrol musí být označeno jako upozornění.');
$expect(strpos($html, '&amp;exec=1') !== false, 'Odkaz spustí dotaz a HTML escapuje parametry.');
$expect(strpos($html, 'javascript:') === false, 'Odkaz nesmí povolit JavaScript URL.');
$expect(strpos($html, 'class="muted integrity-generated"') !== false, 'Stránka musí uvádět čas načtení.');
$expect(strpos($html, 'datetime="2026-12-08T20:23:22Z"') !== false, 'Čas načtení musí být ve strojovém ISO formátu.');

$_GET['check'] = '1';
$layout = View::render('layout', ['content' => $html, 'title' => t('integrity.title')]);
$expect(strpos($layout, '<main class="integrity-page">') !== false, 'Hlavní obsah integrity musí mít vlastní posuvník.');
$css = file_get_contents(ROOT_DIR . '/public/css/style.css');
$expect(strpos($css, 'main.integrity-page { overflow-y: auto; }') !== false, 'Posuvník musí být nastaven v CSS.');
$expect(strpos($css, '.integrity-page .integrity { flex: 0 0 auto; overflow: visible;') !== false, 'Obsah musí určovat výšku scrollovací oblasti.');
unset($_GET['check']);
$otherLayout = View::render('layout', ['content' => '', 'title' => null]);
$expect(strpos($otherLayout, 'integrity-page') === false, 'Scrollovací režim se nesmí projevit na jiných stránkách.');

$invalid = $qleverLinks;
$invalid['duplicate_wikidata'] = 'https://example.com/gotha?query=SELECT&exec=1';
try {
    IntegrityReport::qleverLinks($invalid);
    $expect(false, 'Cizí doména QLever odkazu musí být odmítnuta.');
} catch (ApiException $e) {
    $expect($e->kind() === ApiException::KIND_UPSTREAM, 'Cizí QLever doména musí skončit upstream chybou.');
}
$invalid = $qleverLinks;
$invalid['duplicate_wikidata'] = str_replace('&exec=1', '', $invalid['duplicate_wikidata']);
try {
    IntegrityReport::qleverLinks($invalid);
    $expect(false, 'Odkaz bez parametru exec=1 musí být odmítnut.');
} catch (ApiException $e) {
    $expect($e->kind() === ApiException::KIND_UPSTREAM, 'Chybějící exec=1 musí skončit upstream chybou.');
}

$invalidUrls = [
    'userinfo' => str_replace('https://', 'https://user@', $qleverLinks['duplicate_wikidata']),
    'port' => str_replace('qlever.daelba.eu', 'qlever.daelba.eu:444', $qleverLinks['duplicate_wikidata']),
    'fragment' => $qleverLinks['duplicate_wikidata'] . '#fragment',
];
foreach ($invalidUrls as $label => $invalidUrl) {
    $invalid = $qleverLinks;
    $invalid['duplicate_wikidata'] = $invalidUrl;
    try {
        IntegrityReport::qleverLinks($invalid);
        $expect(false, "QLever odkaz s prvkem $label musí být odmítnut.");
    } catch (ApiException $e) {
        $expect($e->kind() === ApiException::KIND_UPSTREAM, "Prvek $label musí skončit upstream chybou.");
    }
}

try {
    IntegrityReport::generatedAt('2026-12-08');
    $expect(false, 'Neplatný čas načtení musí být odmítnut.');
} catch (ApiException $e) {
    $expect($e->kind() === ApiException::KIND_UPSTREAM, 'Neplatný čas musí skončit upstream chybou.');
}

$invalidSeverities = $severities;
$invalidSeverities['future_births'] = 'error';
try {
    IntegrityReport::severities($invalidSeverities);
    $expect(false, 'Nesprávná úroveň kontroly musí být odmítnuta.');
} catch (ApiException $e) {
    $expect($e->kind() === ApiException::KIND_UPSTREAM, 'Nesprávná úroveň musí skončit upstream chybou.');
}

$invalid = $data;
$invalid['duplicate_wikidata'][0]['item1_qid'] = 'Q854<script>';
try {
    IntegrityReport::normalize($invalid);
    $expect(false, 'Neplatný QID musí být odmítnut.');
} catch (ApiException $e) {
    $expect($e->kind() === ApiException::KIND_UPSTREAM, 'Neplatný QID musí vrátit upstream chybu.');
}

unset($data['multiple_deaths']);
try {
    IntegrityReport::normalize($data);
    $expect(false, 'Chybějící kontrola nesmí být tiše doplněna prázdným seznamem.');
} catch (ApiException $e) {
    $expect(true, '');
}

if ($fails) {
    foreach ($fails as $failure) {
        if ($failure !== '') {
            fwrite(STDERR, "FAIL: $failure\n");
        }
    }
    exit(1);
}
echo "OK\n";
