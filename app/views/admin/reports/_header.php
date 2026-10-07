<?php
/**
 * Top of every Admin report page: title, "generated" line and the three
 * buttons. Included by each report view after layout_top.php.
 * Variables: $page_title, $subtitle (the filters in words), $csv_url.
 * The buttons have class no-print, so they are hidden on the printout.
 */
?>
<div class="report-header">
    <div>
        <h1><?= e($page_title) ?></h1>
        <p>Generated <?= e(date('d M Y, g:i a')) ?> by <?= e(Session::name() ?? 'Admin') ?> &middot; <?= e($subtitle) ?></p>
    </div>
    <div class="report-actions no-print">
        <a class="btn btn-outline" href="<?= url('/admin/reports') ?>"><i data-lucide="arrow-left"></i> Reports</a>
        <button type="button" class="btn btn-outline" onclick="window.print()"><i data-lucide="printer"></i> Print / Save as PDF</button>
        <a class="btn btn-primary" href="<?= e($csv_url) ?>"><i data-lucide="download"></i> Download CSV</a>
    </div>
</div>
