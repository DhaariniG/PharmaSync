<?php
/**
 * Personal mail settings - copy this file to config/local.php and fill in
 * your own Mailtrap sandbox SMTP credentials. config/local.php is
 * git-ignored, so your credentials never get committed.
 */

define('MAIL_ENABLED',   true);
define('MAIL_HOST',      'sandbox.smtp.mailtrap.io');
define('MAIL_PORT',      587);
define('MAIL_USERNAME',  '');
define('MAIL_PASSWORD',  '');
define('MAIL_FROM',      'no-reply@pharmasync.test');
define('MAIL_FROM_NAME', 'PharmaSync');

/*
 * Optional, for a server other people can reach (not needed on XAMPP):
 *
 * define('APP_ENV',  'prod');                 // hide error details
 * define('BASE_URL', 'https://pharmasync.example');
 * define('DB_USER',  'pharmasync_app');       // a user without DROP/ALTER rights
 * define('DB_PASS',  'a-long-random-password');
 */
