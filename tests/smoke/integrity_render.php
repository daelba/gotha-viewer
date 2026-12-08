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
$html = View::render('check', ['checks' => $checks]);
$expect(substr_count($html, 'class="integrity-check"') === 6, 'Stránka musí mít šest sekcí.');
$expect(substr_count($html, 'class="flash integrity-empty"') === 2, 'Dvě prázdné kontroly musí mít prázdný stav.');
$expect(strpos($html, 'https://gotha-wb.daelba.eu/wiki/Item:Q854') !== false, 'QID musí odkazovat do Gotha Wikibase.');
$expect(strpos($html, 'https://www.wikidata.org/wiki/Q322501') !== false, 'Wikidata ID musí odkazovat na Wikidata.');
$expect(strpos($html, '&lt;script&gt;alert(1)&lt;/script&gt;') !== false, 'Text hodnoty musí být escapovaný.');
$expect(strpos($html, '<script>alert(1)</script>') === false, 'Nikdy se nesmí vykreslit HTML z API.');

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
