<?php
/**
 * One-time NIC backfill (NIC login change, docs/NIC_CHANGE_PLAN.md, D12).
 *
 * WHY: after migration 019 every existing user has nic = NULL, but the
 * NIC becomes the login ID. This script gives every existing user a NIC,
 * so the demo accounts can still log in once the NIC login is switched on.
 *
 * Run from the project folder (command line only), AFTER migrations 019-022:
 *
 *     C:\xampp\php\php.exe database\backfill_nic.php
 *
 * !! The NICs it makes are DEMO PLACEHOLDERS, not real identity numbers.
 * !! They only have to pass Nic::normalize() (valid year and day digits).
 * !! Any match with a real person's NIC would be pure chance, never on
 * !! purpose. Replace them with real NICs (Admin, NIC correction) before
 * !! any real use.
 *
 * What it does, for every user with nic IS NULL and is_walk_in = 0:
 *   1. NIC, built from user_id, so a re-run on a restored copy gives the
 *      SAME numbers (deterministic):
 *        year   = 1980 + (user_id % 20)         -> 1980-1999
 *        day    = 100  + (user_id % 200)        -> 100-299 (a male day number)
 *        ending = user_id as 5 digits           -> 00001, 00012, ...
 *        user 3 -> 1983 + 103 + 00003 = 198310300003
 *      If that NIC is already taken, the day number moves up by one until
 *      a free one is found.
 *   2. Phone (this IS the mobile, decision C1): an existing phone is KEPT,
 *      only rewritten as 07XXXXXXXX when it is written another way. Only an
 *      empty or unusable phone gets a placeholder: 0700 + user_id (6 digits).
 *
 * It NEVER changes password_hash, email, role, status or
 * must_change_password, and never touches the Walk-in row.
 *
 * Safe to run twice: the second run finds no user with nic IS NULL and
 * reports "0 users updated".
 *
 * Output: a table (user_id, role, name, old email, new NIC, phone) printed
 * and saved to backups/nic/backfill_table.txt (the backups folder is
 * git-ignored because it holds personal data), plus ONE summary audit row
 * without personal data.
 */

if (PHP_SAPI !== 'cli') {
    exit('Run this from the command line.');
}

require_once dirname(__DIR__) . '/config/config.php';
require_once APP_PATH . '/core/Database.php';
require_once APP_PATH . '/core/Model.php';
require_once APP_PATH . '/core/Session.php';
require_once APP_PATH . '/core/Status.php';
require_once APP_PATH . '/core/Nic.php';
require_once APP_PATH . '/core/Mobile.php';
require_once APP_PATH . '/models/AuditLog.php';

$tableFile = dirname(__DIR__) . '/backups/nic/backfill_table.txt';

$pdo = Database::getConnection();

/* ------------------------------------------------------------------
 * The rules for the placeholder values
 * ------------------------------------------------------------------ */

/** The first NIC to try for a user: year + day + 5-digit ending. */
function placeholderNic(int $userId, int $dayStep): string
{
    $year   = 1980 + ($userId % 20);
    $day    = 100 + (($userId + $dayStep) % 200);              // stays within 100-299
    $ending = str_pad((string) ($userId % 100000), 5, '0', STR_PAD_LEFT);

    return $year . str_pad((string) $day, 3, '0', STR_PAD_LEFT) . $ending;
}

/** A placeholder mobile for a user with no usable phone: 0700 + 6 digits. */
function placeholderMobile(int $userId): string
{
    return '0700' . str_pad((string) ($userId % 1000000), 6, '0', STR_PAD_LEFT);
}

/* ------------------------------------------------------------------
 * The backfill: one transaction, so it is all or nothing
 * ------------------------------------------------------------------ */

$updated = [];   // one line of the table per updated user

try {
    $pdo->beginTransaction();

    // FOR UPDATE locks these rows until COMMIT, so nothing else can
    // change them while the script works.
    $users = $pdo->query(
        'SELECT user_id, role, full_name, email, phone
           FROM users
          WHERE nic IS NULL AND is_walk_in = 0
          ORDER BY user_id
            FOR UPDATE'
    )->fetchAll();

    $nicTaken = $pdo->prepare('SELECT COUNT(*) FROM users WHERE nic = :nic');
    $save     = $pdo->prepare(
        'UPDATE users SET nic = :nic, phone = :phone
          WHERE user_id = :id AND nic IS NULL AND is_walk_in = 0'
    );

    foreach ($users as $user) {
        $userId = (int) $user['user_id'];

        // 1. Find a free, valid NIC. Try the planned one first; on a clash
        //    move the day number up by one (at most 200 tries: every day 100-299).
        $nic = null;
        for ($step = 0; $step < 200; $step++) {
            $candidate = placeholderNic($userId, $step);
            $nicTaken->execute(['nic' => $candidate]);
            $isFree = (int) $nicTaken->fetchColumn() === 0;

            if ($isFree && Nic::normalize($candidate) === $candidate) {
                $nic = $candidate;
                break;
            }
        }
        if ($nic === null) {
            throw new RuntimeException("No free NIC found for user $userId.");
        }

        // 2. Keep the phone, written as 07XXXXXXXX. Placeholder only if
        //    it is empty or not a usable mobile number.
        $phone = Mobile::normalize((string) ($user['phone'] ?? ''));
        if ($phone === null) {
            $phone = placeholderMobile($userId);
        }

        $save->execute(['nic' => $nic, 'phone' => $phone, 'id' => $userId]);

        $updated[] = [
            $userId,
            $user['role'],
            $user['full_name'],
            $user['email'] ?? '-',
            $nic,
            $phone . ($phone !== ($user['phone'] ?? '') ? '  (changed, was: ' . ($user['phone'] ?? 'NULL') . ')' : ''),
        ];
    }

    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, 'Backfill FAILED, nothing was changed: ' . $e->getMessage() . "\n");
    exit(1);
}

/* ------------------------------------------------------------------
 * Report
 * ------------------------------------------------------------------ */

$count = count($updated);
echo "NIC backfill: $count users updated.\n";

if ($count === 0) {
    // Second run: nothing to do. The table from the first run is kept.
    echo "Nothing to do (every user already has a NIC). backfill_table.txt was not changed.\n";
    exit(0);
}

// A plain-text table with columns padded to the widest value.
$header = ['user_id', 'role', 'name', 'old email', 'new NIC', 'phone'];
$rows   = array_merge([$header], $updated);
$widths = [];
foreach ($rows as $row) {
    foreach ($row as $i => $cell) {
        $widths[$i] = max($widths[$i] ?? 0, mb_strlen((string) $cell));
    }
}
$lines = [];
foreach ($rows as $n => $row) {
    $cells = [];
    foreach ($row as $i => $cell) {
        $cells[] = str_pad((string) $cell, $widths[$i] + (strlen((string) $cell) - mb_strlen((string) $cell)));
    }
    $lines[] = rtrim(implode(' | ', $cells));
    if ($n === 0) {
        $lines[] = str_repeat('-', mb_strlen($lines[0]));
    }
}

$text = "NIC backfill run " . date('Y-m-d H:i:s') . " - $count users updated.\n"
      . "The NICs are DEMO PLACEHOLDERS (see database/backfill_nic.php). Passwords and emails were not changed.\n\n"
      . implode("\n", $lines) . "\n";

echo "\n" . $text;

if (!is_dir(dirname($tableFile))) {
    mkdir(dirname($tableFile), 0755, true);
}
file_put_contents($tableFile, $text);
echo "\nSaved to backups/nic/backfill_table.txt\n";

// ONE summary audit row, without personal data. audit_log.user_id is
// required and nobody is logged in on the command line, so the row is
// recorded under the first Active Admin account.
$findAdmin = $pdo->prepare(
    'SELECT user_id FROM users WHERE role = :role AND status = :status ORDER BY user_id LIMIT 1'
);
$findAdmin->execute(['role' => Status::ROLE_ADMIN, 'status' => Status::USER_ACTIVE]);
$adminId = $findAdmin->fetchColumn();

if ($adminId !== false) {
    (new AuditLog())->record(Status::ACTION_UPDATE, Status::MODULE_USER_MANAGEMENT,
        "NIC backfill: $count users given a placeholder NIC (command line script)", (int) $adminId);
    echo "Audit row written (under Admin user_id $adminId).\n";
}
