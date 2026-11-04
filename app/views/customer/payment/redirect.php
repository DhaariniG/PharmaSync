<?php
/*
 * Sends the browser to PayHere (sandbox). Expects: $action (the PayHere
 * checkout URL) and $fields (name => value, built by PayHere::checkoutFields,
 * including the hash). The form posts itself; the button is there for
 * browsers with JavaScript switched off.
 */
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>PharmaSync - Redirecting to PayHere</title>
  <?php require APP_PATH . '/views/partials/shared_head.php'; ?>
  <style>
    body { font-family: Inter, Arial, sans-serif; font-size: 14px; background: #F5F5F5; color: #1f2937;
           display: flex; align-items: center; justify-content: center; min-height: 100vh; margin: 0; }
    .box { background: #fff; padding: 32px; border-radius: 12px; text-align: center; max-width: 420px; }
    h1 { font-size: 18px; margin: 0 0 8px; }
    button { margin-top: 16px; background: #008B8B; color: #fff; border: 0; border-radius: 8px;
             padding: 10px 20px; font-size: 14px; cursor: pointer; }
  </style>
</head>
<body>
  <div class="box">
    <h1>Taking you to PayHere (test mode)...</h1>
    <p>You will pay <strong><?= e(CURRENCY . ' ' . $fields['amount']) ?></strong> for order <?= e($fields['order_id']) ?>.</p>
    <form id="payhereForm" method="post" action="<?= e($action) ?>">
      <?php foreach ($fields as $name => $value): ?>
        <input type="hidden" name="<?= e($name) ?>" value="<?= e($value) ?>">
      <?php endforeach; ?>
      <noscript><button type="submit">Continue to PayHere</button></noscript>
    </form>
  </div>
  <script>
    document.getElementById('payhereForm').submit();
  </script>
</body>
</html>
