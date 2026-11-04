<?php
/**
 * Header for every Delivery Partner page.
 * Controller::render() puts this BEFORE the page view, so the <html>, <head>,
 * sidebar and top bar are written once here.
 *
 * Variables the controller passes in:
 *   $page_title           - text in the tab and in the top bar
 *   $active_page          - which sidebar link is highlighted
 *   $unread_notifications - number on the bell (DeliveryPartnerBaseController)
 */
$page_title  = $page_title ?? 'Delivery Partner';
$active_page = $active_page ?? '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<title>PharmaSync - <?= e($page_title) ?></title>
<?php require APP_PATH . '/views/partials/shared_head.php'; ?>
<link rel="stylesheet" href="<?= e(asset('assets/css/DeliveryPartner/tokens.css')) ?>" />
<link rel="stylesheet" href="<?= e(asset('assets/css/DeliveryPartner/chrome.css')) ?>" />
<link rel="stylesheet" href="<?= e(asset('assets/css/DeliveryPartner/pages.css')) ?>" />
</head>
<body>

<div class="app">
  <?php require __DIR__ . '/sidebar.php'; ?>
  <div class="main">
    <?php require __DIR__ . '/topbar.php'; ?>

    <main class="content">
      <?php require __DIR__ . '/flash.php'; ?>
