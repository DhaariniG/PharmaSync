<?php
/**
 * Top of every rewritten Admin page: <head>, sidebar, topbar, flash messages.
 * A page includes this first and partials/layout_bottom.php last, so the
 * page file itself only holds its own content.
 *
 * Variables (from the controller):
 *   $page_title  - browser tab title
 *   $active_page - which sidebar link is highlighted (data-page)
 *   $page_css    - this screen's own stylesheet in assets/css/Admin/ (optional)
 */
$page_title  = $page_title ?? 'Admin';
$active_page = $active_page ?? '';
$page_css    = $page_css ?? '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>PharmaSync — <?= e($page_title) ?></title>
<?php require APP_PATH . '/views/partials/shared_head.php'; ?>
<link rel="stylesheet" href="<?= asset('assets/css/Admin/tokens.css') ?>">
<link rel="stylesheet" href="<?= asset('assets/css/Admin/chrome.css') ?>">
<link rel="stylesheet" href="<?= asset('assets/css/Admin/pages.css') ?>">
<?php if ($page_css !== ''): ?>
<!-- This screen only -->
<link rel="stylesheet" href="<?= asset('assets/css/Admin/' . $page_css) ?>">
<?php endif; ?>
</head>
<body data-page="<?= e($active_page) ?>">

<div class="app-shell">
    <div id="sidebar-root">
        <?php require __DIR__ . '/sidebar.php'; ?>
    </div>

    <div class="main-col">
        <div id="topbar-root">
            <?php require __DIR__ . '/topbar.php'; ?>
        </div>

        <main class="page-content">
            <?php require __DIR__ . '/flash.php'; ?>
