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
$generatedAt = IntegrityReport::generatedAt('2026-12-08T20:23:22Z');
$html = View::render('check', ['checks' => $checks, 'qleverLinks' => $qleverLinks, 'generatedAt' => $generatedAt]);
$expect(substr_count($html, 'class="integrity-check"') === 6, 'Stránka musí mít šest sekcí.');
$expect(substr_count($html, 'class="flash integrity-empty"') === 2, 'Dvě prázdné kontroly musí mít prázdný stav.');
$expect(strpos($html, 'https://gotha-wb.daelba.eu/wiki/Item:Q854') !== false, 'QID musí odkazovat do Gotha Wikibase.');
$expect(strpos($html, 'https://www.wikidata.org/wiki/Q322501') !== false, 'Wikidata ID musí odkazovat na Wikidata.');
$expect(strpos($html, '&lt;script&gt;alert(1)&lt;/script&gt;') !== false, 'Text hodnoty musí být escapovaný.');
$expect(strpos($html, '<script>alert(1)</script>') === false, 'Nikdy se nesmí vykreslit HTML z API.');
$expect(substr_count($html, 'class="integrity-query-link"') === 6, 'Každá kontrola musí mít odkaz do QLever UI.');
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

try {
    IntegrityReport::generatedAt('2026-12-08');
    $expect(false, 'Neplatný čas načtení musí být odmítnut.');
} catch (ApiException $e) {
    $expect($e->kind() === ApiException::KIND_UPSTREAM, 'Neplatný čas musí skončit upstream chybou.');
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
