<?php
/**
 * CustomerPrescriptionController - the customer's prescriptions.
 *
 *   index()       GET  /customer/prescriptions             history, 10 per page
 *   uploadForm()  GET  /customer/prescription/upload       the upload form
 *   upload()      POST /customer/prescription/upload       save file + row (Pending)
 *   show()        GET  /customer/prescription/status/{id}  one prescription
 *   file()        GET  /customer/prescription/file/{id}    the image/PDF, owner only
 *   orderItems()  POST /customer/prescription/order/{id}   "Order these medicines" -> cart
 *
 * Every id from the URL is looked up WITH the logged-in customer's id
 * (CustomerPrescription::find), so nobody can open someone else's.
 * Files live in storage/prescriptions/ (outside public/), so the only way
 * to see one is through file(), which checks the owner first.
 */
class CustomerPrescriptionController extends Controller
{
    protected string $viewBase = 'customer';

    /** Longest customer note we keep (prescriptions.customer_notes). */
    private const NOTES_MAX = 500;

    public function index(): void
    {
        $this->requireRole(Status::ROLE_CUSTOMER);

        $model      = new CustomerPrescription();
        $customerId = (int) Session::id();

        $total = $model->countForCustomer($customerId);
        $pages = max(1, (int) ceil($total / CustomerPrescription::PER_PAGE));
        $page  = min(max(1, (int) $this->input('page', 1)), $pages);

        $this->render('prescription.index', [
            'expiringPrescriptions' => $model->expiringSoon($customerId),
            'prescriptions' => $model->listForCustomer($customerId, CustomerPrescription::PER_PAGE, ($page - 1) * CustomerPrescription::PER_PAGE),
            'page'          => $page,
            'pages'         => $pages,
            'total'         => $total,
        ]);
    }

    public function uploadForm(): void
    {
        $this->requireRole(Status::ROLE_CUSTOMER);

        $this->render('prescription.upload', [
            'members' => (new CustomerFamilyMember())->forUser((int) Session::id()),
        ]);
    }

    public function upload(): void
    {
        $this->requireRole(Status::ROLE_CUSTOMER);
        $this->verifyCsrf();

        $customerId = (int) Session::id();

        // 1. Who it is for: must be one of THIS customer's family members.
        $member = (new CustomerFamilyMember())->find($customerId, (int) $this->input('member_id'));
        if ($member === null) {
            $this->back('Please choose who this prescription is for.');
        }
        // The account holder is stored as NULL (docs/SCHEMA.md).
        $memberId = $member['relationship'] === Status::RELATIONSHIP_SELF ? null : (int) $member['id'];

        $notes = trim((string) $this->input('customer_notes', ''));
        if (mb_strlen($notes) > self::NOTES_MAX) {
            $this->back('The note can be at most ' . self::NOTES_MAX . ' characters.');
        }

        // 2. The file: present, small enough, right extension AND right content.
        $file  = $_FILES['prescription_file'] ?? null;
        $error = $this->checkFile($file);
        if ($error !== null) {
            $this->back($error);
        }

        // 3. Save it under a random name we choose, never the customer's name.
        $extension = PrescriptionFile::extensionOf($file['name']);
        if ($extension === 'jpeg') {
            $extension = 'jpg';
        }
        $fileName = 'rx_' . bin2hex(random_bytes(16)) . '.' . $extension;

        if (!is_dir(PRESCRIPTION_UPLOAD_DIR)) {
            mkdir(PRESCRIPTION_UPLOAD_DIR, 0755, true);
        }
        if (!move_uploaded_file($file['tmp_name'], PRESCRIPTION_UPLOAD_DIR . $fileName)) {
            $this->back('The file could not be saved. Please try again.');
        }

        // 4. The database row. If it fails, remove the file again.
        try {
            $id = (new CustomerPrescription())->create($customerId, $memberId, $fileName, $notes);
        } catch (Throwable $e) {
            @unlink(PRESCRIPTION_UPLOAD_DIR . $fileName);
            error_log('Prescription upload failed: ' . $e->getMessage());
            $this->back('Your prescription could not be saved. Please try again.');
        }

        (new AuditLog())->record(Status::ACTION_CREATE, Status::MODULE_PRESCRIPTION,
            'Uploaded prescription #' . $id . ' for ' . $member['name']);

        $this->flash('success', 'Prescription uploaded. A pharmacist will review it soon.');
        $this->redirect('/customer/prescription/status/' . $id);
    }

    public function show($id): void
    {
        $this->requireRole(Status::ROLE_CUSTOMER);

        $model        = new CustomerPrescription();
        $customerId   = (int) Session::id();
        $prescription = $model->find($customerId, (int) $id);

        if ($prescription === null) {
            $this->notFound();
        }

        $this->render('prescription.status', [
            'prescription' => $prescription,
            'items'        => $model->items($customerId, (int) $id),
            'orders'       => $model->ordersUsing($customerId, (int) $id),
        ]);
    }

    /**
     * "Order these medicines": put the approved lines of this prescription
     * into the cart (CustomerCart::setFromPrescription), remember the
     * prescription for checkout, and go to the cart with a message.
     */
    public function orderItems($id): void
    {
        $this->requireRole(Status::ROLE_CUSTOMER);
        $this->verifyCsrf();

        $model        = new CustomerPrescription();
        $customerId   = (int) Session::id();
        $prescription = $model->find($customerId, (int) $id);

        // Not this customer's prescription (or no such id): 404.
        if ($prescription === null) {
            $this->notFound();
        }

        // Pending, rejected, expired or already used: say exactly why.
        $problem = $model->orderProblem($prescription);
        if ($problem !== null) {
            $this->flash('error', $problem);
            $this->redirect('/customer/prescription/status/' . (int) $id);
        }

        $result = (new CustomerCart())->setFromPrescription($customerId, $model->items($customerId, (int) $id));

        // Checkout pre-selects this prescription.
        $_SESSION[CustomerPrescription::CHECKOUT_SESSION_KEY] = (int) $id;

        if (empty($result['added']) && empty($result['reduced'])) {
            $this->flash('error', 'Nothing was added to your cart. ' . $this->orderMessage($result));
        } else {
            $this->flash('success', $this->orderMessage($result));
        }
        $this->redirect('/customer/cart');
    }

    /** "Added to your cart: ... Added fewer because of stock: ... Skipped: ..." */
    private function orderMessage(array $result): string
    {
        $parts = [];
        if (!empty($result['added'])) {
            $parts[] = 'Added to your cart: ' . implode(', ', $result['added']) . '.';
        }
        if (!empty($result['reduced'])) {
            $parts[] = 'Added fewer because of stock: ' . implode(', ', $result['reduced']) . '.';
        }
        if (!empty($result['skipped'])) {
            $parts[] = 'Skipped: ' . implode(', ', $result['skipped']) . '.';
        }
        return implode(' ', $parts);
    }

    /** Serve the file, only to its owner. */
    public function file($id): void
    {
        $this->requireRole(Status::ROLE_CUSTOMER);

        $prescription = (new CustomerPrescription())->find((int) Session::id(), (int) $id);
        if ($prescription === null) {
            $this->notFound();
        }

        // Owner checked above; PrescriptionFile does the safe sending.
        if (!PrescriptionFile::serve((string) $prescription['image_path'])) {
            $this->notFound();
        }
    }

    /* ------------------------------------------------------------------ */

    /** Why this upload is not acceptable, or null if it is fine. */
    private function checkFile(?array $file): ?string
    {
        if ($file === null || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return 'Please choose a file to upload.';
        }
        if (in_array($file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
            || $file['size'] > PRESCRIPTION_MAX_SIZE) {
            return 'The file is too large. The maximum is 5 MB.';
        }
        if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
            return 'The upload did not finish. Please try again.';
        }

        // The extension the customer's file name claims.
        $extension = PrescriptionFile::extensionOf($file['name']);
        if (!isset(PrescriptionFile::TYPES[$extension])) {
            return 'Only JPG, PNG or PDF files are accepted.';
        }

        // The REAL content, read from the file's bytes (not the name, not
        // the browser's claim). A .exe renamed to .jpg fails here.
        $finfo    = finfo_open(FILEINFO_MIME_TYPE);
        $realType = finfo_file($finfo, $file['tmp_name']);
        finfo_close($finfo);

        if ($realType !== PrescriptionFile::TYPES[$extension]) {
            return 'That file is not a real ' . strtoupper($extension) . '. Please upload a JPG, PNG or PDF.';
        }

        // Images must also open as images.
        if ($realType !== 'application/pdf' && @getimagesize($file['tmp_name']) === false) {
            return 'That image could not be read. Please upload a clear JPG or PNG.';
        }

        return null;
    }

    /** Back to the upload form with an error message. */
    private function back(string $message): void
    {
        $this->flash('error', $message);
        $this->redirect('/customer/prescription/upload');
    }
}
