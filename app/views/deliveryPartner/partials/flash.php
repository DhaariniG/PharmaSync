<?php
// One-time messages set by a controller with $this->flash('success', '...')
// before a redirect. Reading them here also clears them.
foreach (Session::takeFlash() as $type => $message):
?>
<div class="flash <?= $type === 'error' ? 'flash-error' : 'flash-success' ?>"><?= e($message) ?></div>
<?php endforeach; ?>
