<?php
/**
 * Make placeholder prescription images for the demo data.
 *
 * WHY: storage/prescriptions/ is git-ignored (real prescriptions are
 * private), so a fresh clone has no image files even though the
 * `prescriptions` table points at rx_101.jpg ... rx_108.jpg. This
 * script draws one simple JPG per prescription row so the review
 * screens have something to show.
 *
 * Run from the project folder (command line only):
 *
 *     C:\xampp\php\php.exe -d extension=gd database\make_placeholder_prescriptions.php
 *
 * "-d extension=gd" switches on PHP's built-in image library for this
 * one run. XAMPP ships it but leaves it off in php.ini.
 *
 * Existing files are never overwritten, so a real upload is safe.
 */

if (PHP_SAPI !== 'cli') {
    exit('Run this from the command line.');
}

if (!function_exists('imagecreatetruecolor')) {
    exit("The GD image library is off. Run:\n"
       . "  C:\\xampp\\php\\php.exe -d extension=gd database\\make_placeholder_prescriptions.php\n");
}

require_once dirname(__DIR__) . '/config/config.php';
require_once APP_PATH . '/core/Database.php';

$pdo  = Database::getConnection();
$rows = $pdo->query(
    'SELECT p.prescription_id, p.image_path, p.status, u.full_name
       FROM prescriptions p
       JOIN users u ON u.user_id = p.customer_id
      ORDER BY p.prescription_id'
)->fetchAll();

if (!is_dir(PRESCRIPTION_UPLOAD_DIR)) {
    mkdir(PRESCRIPTION_UPLOAD_DIR, 0755, true);
}

$made = 0;

foreach ($rows as $row) {
    // basename() keeps only the file name, so a bad path in the
    // database can never write outside storage/prescriptions/.
    $file = PRESCRIPTION_UPLOAD_DIR . basename($row['image_path']);

    if (is_file($file)) {
        echo "skip  {$row['image_path']} (already exists)\n";
        continue;
    }

    makeImage($file, (int) $row['prescription_id'], $row['full_name'], $row['status']);
    echo "made  {$row['image_path']}\n";
    $made++;
}

echo "Done: $made new image(s) in " . PRESCRIPTION_UPLOAD_DIR . "\n";

/** Draw a 600x800 "paper" with a few text lines and save it as JPG. */
function makeImage(string $file, int $id, string $customer, string $status): void
{
    $img   = imagecreatetruecolor(600, 800);
    $paper = imagecolorallocate($img, 255, 255, 255);
    $ink   = imagecolorallocate($img, 40, 40, 40);
    $teal  = imagecolorallocate($img, 0, 139, 139);   // project secondary colour
    $grey  = imagecolorallocate($img, 200, 200, 200);

    imagefill($img, 0, 0, $paper);
    imagefilledrectangle($img, 0, 0, 599, 70, $teal);
    imagerectangle($img, 0, 0, 599, 799, $grey);

    // Font 5 is the largest of PHP's built-in fonts (no font file needed).
    imagestring($img, 5, 30, 25, 'SAMPLE PRESCRIPTION - DEMO ONLY', $paper);
    imagestring($img, 5, 30, 110, 'Prescription #' . $id, $ink);
    imagestring($img, 4, 30, 150, 'Patient account: ' . $customer, $ink);
    imagestring($img, 4, 30, 180, 'Status when created: ' . $status, $ink);

    // Some ruled lines so it looks like a doctor's pad.
    for ($y = 260; $y <= 700; $y += 40) {
        imageline($img, 30, $y, 570, $y, $grey);
    }
    imagestring($img, 3, 30, 740, 'Placeholder made by database/make_placeholder_prescriptions.php', $ink);

    imagejpeg($img, $file, 80);
    imagedestroy($img);
}
