<?php
/**
 * PrescriptionFile - the ONE safe way to send a prescription file to the
 * browser. Used by the Customer, Pharmacist and Admin file routes.
 *
 * The files live in storage/prescriptions/ (outside public/), so nobody
 * can open them by URL. A controller first checks who may see the
 * prescription, then calls PrescriptionFile::serve($storedName):
 *   - Customer   only their OWN prescriptions (CustomerPrescription::find
 *                matches customer_id = the signed-in user)
 *   - Pharmacist any prescription (they review them)
 *   - Admin      any prescription, view only (SPEC section 7)
 * Every other role is stopped by requireRole() before this is reached.
 *
 * Safety rules:
 *   - basename() drops any folder part ("../../config.php" -> "config.php")
 *   - the name may only contain letters, digits, _ . -
 *   - the extension must be one we accept; the Content-Type comes from
 *     that stored extension (it was checked against the real content when
 *     the file was uploaded)
 */
class PrescriptionFile
{
    /** Accepted extensions and the content type each one is sent with. */
    public const TYPES = [
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png'  => 'image/png',
        'pdf'  => 'application/pdf',
    ];

    /** "Scan.JPG" -> "jpg" */
    public static function extensionOf(string $name): string
    {
        return strtolower(pathinfo($name, PATHINFO_EXTENSION));
    }

    /** True for a PDF (the page shows a link instead of an <img>). */
    public static function isPdf(string $storedName): bool
    {
        return self::extensionOf($storedName) === 'pdf';
    }

    /**
     * Send the file and stop. Returns false (and sends nothing) if the
     * stored name is not safe or the file is missing; the caller then
     * shows a 404.
     */
    public static function serve(string $storedName): bool
    {
        $fileName = basename($storedName);
        $type     = self::TYPES[self::extensionOf($fileName)] ?? null;
        $path     = PRESCRIPTION_UPLOAD_DIR . $fileName;

        if ($type === null || !preg_match('/^[A-Za-z0-9_.-]+$/', $fileName) || !is_file($path)) {
            return false;
        }

        header('Content-Type: ' . $type);
        header('Content-Length: ' . filesize($path));
        header('Content-Disposition: inline; filename="' . $fileName . '"');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store');
        readfile($path);
        exit;
    }
}
