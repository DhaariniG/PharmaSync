<?php
/**
 * Goes inside the <head> of every layout, BEFORE the module's own CSS, so
 * module CSS still wins on a screen that has not moved to the ui- classes.
 *
 * Inter comes from Google Fonts, the way the Inventory Manager pages already
 * loaded it, so it needs internet. This is the one place to change that.
 */
?>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap">
<link rel="stylesheet" href="<?= e(asset('assets/css/shared/tokens.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('assets/css/shared/components.css')) ?>">
<script src="<?= e(asset('assets/js/ui-shell.js')) ?>" defer></script>
