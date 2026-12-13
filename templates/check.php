<?php
/** @var array<string,array<int,array<string,string>>> $checks */
/** @var array<string,string> $qleverLinks */
/** @var array<string,string> $severities */
/** @var string $generatedAt */
?>
<section class="integrity">
    <div class="integrity-heading">
        <h2><?= e(t('integrity.title')) ?></h2>
        <p class="muted"><?= e(t('integrity.intro')) ?></p>
        <p class="muted integrity-generated">
            <?= e(t('integrity.generated_at')) ?>:
            <time datetime="<?= e($generatedAt) ?>"><?= e($generatedAt) ?></time>
        </p>
    </div>

    <?php foreach (IntegrityReport::CHECKS as $name => $fields):
        $rows = $checks[$name];
        $warning = $severities[$name] === 'warning';
    ?>
    <section class="integrity-check" id="integrity-<?= e($name) ?>" aria-labelledby="integrity-<?= e($name) ?>-title">
        <h3 id="integrity-<?= e($name) ?>-title">
            <?= e(t('integrity.' . $name)) ?>
            <?php if ($warning): ?>
                <span class="integrity-warning"><?= e(t('integrity.warning')) ?></span>
            <?php endif; ?>
            <span class="integrity-count"><?= e(t('integrity.found')) ?>: <?= count($rows) ?></span>
            <a class="integrity-query-link" href="<?= e($qleverLinks[$name]) ?>" target="_blank" rel="noopener">
                <?= e(t('integrity.qlever')) ?> ↗
            </a>
        </h3>

        <?php if ($rows === []): ?>
            <p class="flash integrity-empty"><?= e(t('integrity.empty')) ?></p>
        <?php else: ?>
        <div class="integrity-table-wrap">
            <table class="integrity-table">
                <thead>
                    <tr>
                        <?php foreach ($fields as $field): ?>
                            <th scope="col"><?= e(t('integrity.' . $field)) ?></th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($rows as $row): ?>
                    <tr>
                        <?php foreach ($fields as $field):
                            $value = $row[$field];
                            $kind = $field === 'wikidata_id'
                                ? 'wikidata'
                                : (substr($field, -4) === '_qid' ? 'qid' : 'text');
                        ?>
                            <td>
                                <?php if ($kind === 'qid'): ?>
                                    <a href="https://gotha-wb.daelba.eu/wiki/Item:<?= rawurlencode($value) ?>"
                                       target="_blank" rel="noopener"><?= e($value) ?></a>
                                <?php elseif ($kind === 'wikidata'): ?>
                                    <a href="https://www.wikidata.org/wiki/<?= rawurlencode($value) ?>"
                                       target="_blank" rel="noopener"><?= e($value) ?></a>
                                <?php else: ?>
                                    <?= e($value) ?>
                                <?php endif; ?>
                            </td>
                        <?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </section>
    <?php endforeach; ?>
</section>
