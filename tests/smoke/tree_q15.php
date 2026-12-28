<?php
// Regresní test issue #3: více svazků jednoho rodiče nesmí způsobit překryv spojů
// ani převrátit chronologické pořadí dětí. Druhý bezdětný partner stojí na volné straně.

declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';

$fails = [];
$member = static function (string $id, ?string $birth, ?string $father = null,
    ?string $mother = null, array $partners = [], bool $otherFamily = false): array {
    return [
        'id' => $id, 'gender' => null, 'gender_label' => null,
        'birth' => $birth, 'death' => null, 'father' => $father, 'mother' => $mother,
        'partners' => $partners, 'labels' => ['cs' => $id], 'wd' => null, 'titles' => [],
        'other_families' => $otherFamily
            ? [['id' => 'Q9000', 'labels' => ['cs' => 'Jiný rod']]] : [],
    ];
};

// Q10 má nejprve děti Q100–Q103 s Q11 a později Q104 s Q12. Q102 má vlastní
// podstrom, takže jeho předem vypočtená pozice nesmí posunout starší sourozence za něj.
$multi = TreeBuilder::layout([
    $member('Q104', '1872-09-04', 'Q10', 'Q12'),
    $member('Q102', '1854-11-17', 'Q10', 'Q11', ['Q102S']),
    $member('Q10', '1823-05-26', 'Q1', 'Q2', ['Q11', 'Q12']),
    $member('Q100', '1850-08-29', 'Q10', 'Q11'),
    $member('Q12', '1836-10-16', null, null, ['Q10'], true),
    $member('Q1', '1780-01-01', null, null, ['Q2']),
    $member('Q103', '1856-12-11', 'Q10', 'Q11'),
    $member('Q11', '1824-05-17', null, null, ['Q10'], true),
    $member('Q102C', '1880-01-01', 'Q102', 'Q102S'),
    $member('Q2', '1785-01-01', null, null, ['Q1']),
    $member('Q101', '1853-03-17', 'Q10', 'Q11'),
    $member('Q102S', '1855-01-01', null, null, ['Q102'], true),
]);

$children = ['Q100', 'Q101', 'Q102', 'Q103', 'Q104'];
$previousX = null;
$childY = $multi['people']['Q100']['y'] ?? null;
foreach ($children as $cid) {
    $pos = $multi['people'][$cid] ?? null;
    if ($pos === null) {
        $fails[] = "Dítě $cid nemá pozici.";
        continue;
    }
    if ($pos['y'] !== $childY) {
        $fails[] = "Dítě $cid je na y={$pos['y']}, očekáváno y=$childY.";
    }
    if ($previousX !== null && $pos['x'] <= $previousX) {
        $fails[] = "Děti nejsou v chronologickém pořadí zleva doprava: $cid má x={$pos['x']} po x=$previousX.";
    }
    $previousX = $pos['x'];
}

// Sběrnice obou svazků musejí být disjunktní, ne jen opticky slabě překryté.
$buses = [];
foreach ($multi['families'] as $fi => $fam) {
    if ($fam['f'] !== 'Q10') {
        continue;
    }
    foreach (TreeBuilder::edges([$fam], $multi['people']) as $edge) {
        if ($edge['cls'] !== 'child'
            || preg_match('/^M (\d+),(\d+) L (\d+),(\d+)$/', $edge['d'], $m) !== 1
            || $m[2] !== $m[4] || $m[1] === $m[3]
        ) {
            continue;
        }
        $buses[] = ['fi' => $fi, 'x1' => min((int) $m[1], (int) $m[3]),
            'x2' => max((int) $m[1], (int) $m[3]), 'y' => (int) $m[2]];
    }
}
if (count($buses) !== 2) {
    $fails[] = 'Očekávány dvě vodorovné sběrnice svazků Q10, nalezeno ' . count($buses) . '.';
}
for ($i = 0; $i < count($buses); $i++) {
    for ($j = $i + 1; $j < count($buses); $j++) {
        $a = $buses[$i];
        $b = $buses[$j];
        if ($a['y'] === $b['y'] && min($a['x2'], $b['x2']) > max($a['x1'], $b['x1'])) {
            $fails[] = "Sběrnice svazků {$a['fi']} a {$b['fi']} se překrývají na y={$a['y']}.";
        }
    }
}

// Druhé partnerství bez dětí: pravou stranu obsazuje první partnerka, proto Q33
// patří bezprostředně nalevo od Q30. Čára tak neprochází přes Q31 ani jiné osoby.
$childless = TreeBuilder::layout([
    $member('Q33', '1840-01-01', null, null, ['Q30'], true),
    $member('Q30', '1810-01-01', 'Q20', 'Q21', ['Q31', 'Q33']),
    $member('Q32', '1845-01-01', 'Q30', 'Q31'),
    $member('Q20', '1770-01-01', null, null, ['Q21']),
    $member('Q31', '1815-01-01', null, null, ['Q30'], true),
    $member('Q21', '1775-01-01', null, null, ['Q20']),
]);
$shared = $childless['people']['Q30'] ?? null;
$firstWife = $childless['people']['Q31'] ?? null;
$secondWife = $childless['people']['Q33'] ?? null;
if ($shared === null || $firstWife === null || $secondWife === null) {
    $fails[] = 'Bezdětný partnerský scénář neumístil všechny tři osoby.';
} else {
    if ($firstWife['x'] !== $shared['x'] + 1 || $firstWife['y'] !== $shared['y']) {
        $fails[] = 'První partnerka Q31 není bezprostředně vpravo od společného partnera Q30.';
    }
    if ($secondWife['x'] !== $shared['x'] - 1 || $secondWife['y'] !== $shared['y']) {
        $fails[] = 'Druhá bezdětná partnerka Q33 není bezprostředně vlevo od Q30: '
            . json_encode($secondWife) . ' versus Q30 ' . json_encode($shared) . '.';
    }
}

// Neznámá data jsou na konci, shodná data se řadí podle QID a ne podle vstupu.
$ties = TreeBuilder::layout([
    $member('Q201', null, 'Q40', 'Q41'),
    $member('Q202', '1900-01-01', 'Q40', 'Q41'),
    $member('Q40', '1850-01-01', null, null, ['Q41']),
    $member('Q200', '1900-01-01', 'Q40', 'Q41'),
    $member('Q203', '1899-12-31', 'Q40', 'Q41'),
    $member('Q41', '1855-01-01', null, null, ['Q40']),
]);
$expectedOrder = ['Q203', 'Q200', 'Q202', 'Q201'];
$actualOrder = $ties['families'][0]['c'] ?? null;
if ($actualOrder !== $expectedOrder) {
    $fails[] = 'Řazení shodných a neznámých dat je '
        . json_encode($actualOrder) . ', očekáváno ' . json_encode($expectedOrder) . '.';
}
$previousX = null;
foreach ($expectedOrder as $cid) {
    $x = $ties['people'][$cid]['x'] ?? null;
    if ($x === null || ($previousX !== null && $x <= $previousX)) {
        $fails[] = "Vizuální pořadí dítěte $cid neodpovídá řazení podle data a QID.";
    }
    $previousX = $x;
}

if ($fails) {
    foreach ($fails as $fail) {
        fwrite(STDERR, "FAIL: $fail\n");
    }
    exit(1);
}
echo "OK\n";
exit(0);
