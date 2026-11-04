<?php
/**
 * PharmacistPrescriptionController - the prescription queue and review.
 *
 *   index()            GET  /pharmacist/prescriptions?status=&q=&page=   the queue
 *   show()             GET  /pharmacist/prescriptions/{id}               review screen
 *   file()             GET  /pharmacist/prescriptions/{id}/file          the image/PDF
 *   addItem()          POST /pharmacist/prescriptions/{id}/items
 *   removeItem()       POST /pharmacist/prescriptions/{id}/items/{item}/remove
 *   substituteForm()   GET  /pharmacist/prescriptions/{id}/items/{item}/substitute
 *   setSubstitute()    POST /pharmacist/prescriptions/{id}/items/{item}/substitute
 *   clearSubstitute()  POST /pharmacist/prescriptions/{id}/items/{item}/clear-substitute
 *   approve()          POST /pharmacist/prescriptions/{id}/approve
 *   reject()           POST /pharmacist/prescriptions/{id}/reject
 *
 * Every rule (Pending only, interactions, valid-until) is in
 * PharmacistPrescription; this controller checks the form and reports.
 */
class PharmacistPrescriptionController extends PharmacistBaseController
{
    protected string $viewBase = 'pharmacist';

    public function index(): void
    {
        $this->requireRole(Status::ROLE_PHARMACIST);

        $status = (string) $this->input('status', '');
        if (!in_array($status, Status::RX_STATUSES, true)) {
            $status = '';
        }
        $filters = ['status' => $status, 'q' => mb_substr($this->text('q'), 0, 100)];

        $model = new PharmacistPrescription();
        $total = $model->queueCount($filters);
        $pages = max(1, (int) ceil($total / PharmacistPrescription::PER_PAGE));
        $page  = min(max(1, (int) $this->input('page', 1)), $pages);

        $this->render('prescription.queue', [
            'queue'           => $model->queue($filters, PharmacistPrescription::PER_PAGE, ($page - 1) * PharmacistPrescription::PER_PAGE),
            'filters'         => $filters,
            'page'            => $page,
            'pages'           => $pages,
            'total'           => $total,
            'page_title'      => 'Prescription Queue',
            'active_page'     => 'prescriptions',
            'page_css'        => 'prescriptionQueue.css',
            'container_class' => 'dashboard-container',
        ]);
    }

    public function show($id): void
    {
        $this->requireRole(Status::ROLE_PHARMACIST);

        $model        = new PharmacistPrescription();
        $prescription = $this->findOr404($model, $id);

        $this->render('prescription.review', [
            'prescription'    => $prescription,
            'flags'           => $model->healthFlags($prescription),
            'items'           => $model->items((int) $prescription['prescription_id']),
            'interactions'    => $model->interactions((int) $prescription['prescription_id']),
            'pickerMedicines' => (new PharmacistMedicine())->pickerList(),
            'validHours'      => (new SystemSetting())->prescriptionValidHours(),
            'page_title'      => 'Review Prescription #' . (int) $prescription['prescription_id'],
            'active_page'     => 'prescriptions',
            'page_css'        => 'prescriptionReview.css',
            'container_class' => 'container',
        ]);
    }

    /** The file, through the shared safe helper. */
    public function file($id): void
    {
        $this->requireRole(Status::ROLE_PHARMACIST);

        $prescription = $this->findOr404(new PharmacistPrescription(), $id);
        if (!PrescriptionFile::serve((string) $prescription['image_path'])) {
            $this->notFound();
        }
    }

    public function addItem($id): void
    {
        $this->requireRole(Status::ROLE_PHARMACIST);
        $this->verifyCsrf();

        $model        = new PharmacistPrescription();
        $prescription = $this->findOr404($model, $id);
        $back         = $this->reviewPath($prescription);

        $quantity     = filter_var($this->input('quantity'), FILTER_VALIDATE_INT,
                            ['options' => ['min_range' => 1, 'max_range' => PharmacistPrescription::MAX_QUANTITY]]);
        $dosage       = $this->text('dosage');
        $instructions = $this->text('instructions');
        $medicineId   = filter_var($this->input('medicine_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        // Typed text with no chosen row sends no id. The model then checks
        // that a sent id is an existing Active medicine.
        if ($medicineId === false) {
            $this->fail($back, 'Choose a medicine from the list. Typing a name without choosing it is not enough.');
        }
        if ($quantity === false) {
            $this->fail($back, 'Quantity must be a whole number from 1 to ' . PharmacistPrescription::MAX_QUANTITY . '.');
        }
        if (mb_strlen($dosage) > PharmacistPrescription::DOSAGE_MAX) {
            $this->fail($back, 'Dosage can be at most ' . PharmacistPrescription::DOSAGE_MAX . ' characters.');
        }
        if (mb_strlen($instructions) > PharmacistPrescription::NOTES_MAX) {
            $this->fail($back, 'Instructions can be at most ' . PharmacistPrescription::NOTES_MAX . ' characters.');
        }

        try {
            $model->addItem((int) $prescription['prescription_id'], $medicineId, $quantity, $dosage, $instructions);
        } catch (RuntimeException $e) {
            $this->fail($back, $e->getMessage());
        }

        $this->audit(Status::ACTION_UPDATE, 'Added a medicine to prescription #' . (int) $prescription['prescription_id']);
        $this->flash('success', 'Medicine added.');
        $this->redirect($back);
    }

    public function removeItem($id, $itemId): void
    {
        $this->requireRole(Status::ROLE_PHARMACIST);
        $this->verifyCsrf();

        $model        = new PharmacistPrescription();
        $prescription = $this->findOr404($model, $id);
        $back         = $this->reviewPath($prescription);

        try {
            $name = $model->removeItem((int) $prescription['prescription_id'], (int) $itemId);
        } catch (RuntimeException $e) {
            $this->fail($back, $e->getMessage());
        }

        $this->audit(Status::ACTION_UPDATE, 'Removed ' . $name . ' from prescription #' . (int) $prescription['prescription_id']);
        $this->flash('success', $name . ' removed.');
        $this->redirect($back);
    }

    /** The Alternative Review screen: same-generic, in-stock choices. */
    public function substituteForm($id, $itemId): void
    {
        $this->requireRole(Status::ROLE_PHARMACIST);

        $model        = new PharmacistPrescription();
        $prescription = $this->findOr404($model, $id);
        $item         = $model->findItem((int) $prescription['prescription_id'], (int) $itemId);
        if ($item === null) {
            $this->notFound();
        }

        $this->render('medicine.alternate', [
            'prescription'    => $prescription,
            'item'            => $item,
            'options'         => $model->substituteOptions($item),
            'page_title'      => 'Alternative Review',
            'active_page'     => 'prescriptions',
            'page_css'        => 'alternateMedicine.css',
            'container_class' => 'container',
        ]);
    }

    public function setSubstitute($id, $itemId): void
    {
        $this->requireRole(Status::ROLE_PHARMACIST);
        $this->verifyCsrf();

        $model        = new PharmacistPrescription();
        $prescription = $this->findOr404($model, $id);
        $back         = $this->reviewPath($prescription);

        try {
            $name = $model->setSubstitute((int) $prescription['prescription_id'], (int) $itemId, (int) $this->input('substitute_id'));
        } catch (RuntimeException $e) {
            $this->fail('/pharmacist/prescriptions/' . (int) $prescription['prescription_id'] . '/items/' . (int) $itemId . '/substitute', $e->getMessage());
        }

        $this->audit(Status::ACTION_UPDATE, 'Chose substitute ' . $name . ' on prescription #' . (int) $prescription['prescription_id']);
        $this->flash('success', $name . ' will be given instead.');
        $this->redirect($back);
    }

    public function clearSubstitute($id, $itemId): void
    {
        $this->requireRole(Status::ROLE_PHARMACIST);
        $this->verifyCsrf();

        $model        = new PharmacistPrescription();
        $prescription = $this->findOr404($model, $id);
        $back         = $this->reviewPath($prescription);

        try {
            $model->clearSubstitute((int) $prescription['prescription_id'], (int) $itemId);
        } catch (RuntimeException $e) {
            $this->fail($back, $e->getMessage());
        }

        $this->audit(Status::ACTION_UPDATE, 'Removed a substitute on prescription #' . (int) $prescription['prescription_id']);
        $this->flash('success', 'Substitute removed.');
        $this->redirect($back);
    }

    public function approve($id): void
    {
        $this->requireRole(Status::ROLE_PHARMACIST);
        $this->verifyCsrf();

        $model        = new PharmacistPrescription();
        $prescription = $this->findOr404($model, $id);
        $back         = $this->reviewPath($prescription);

        $notes    = $this->text('pharmacist_notes');
        $override = $this->text('override');
        if (mb_strlen($notes) > PharmacistPrescription::NOTES_MAX || mb_strlen($override) > PharmacistPrescription::NOTES_MAX) {
            $this->fail($back, 'Notes can be at most ' . PharmacistPrescription::NOTES_MAX . ' characters.');
        }

        try {
            $validUntil = $model->approve(
                (int) $prescription['prescription_id'],
                (int) Session::id(),
                $notes,
                $override,
                (new SystemSetting())->prescriptionValidHours()
            );
        } catch (RuntimeException $e) {
            $this->fail($back, $e->getMessage());
        } catch (Throwable $e) {
            error_log('Approve prescription failed: ' . $e->getMessage());
            $this->fail($back, 'The prescription could not be approved. Nothing was changed.');
        }

        $this->audit(Status::ACTION_APPROVE, 'Approved prescription #' . (int) $prescription['prescription_id']
            . ($override !== '' ? ' (interaction override)' : ''));
        $this->flash('success', 'Prescription approved. Valid until ' . dt($validUntil) . '. The customer was notified.');
        $this->redirect($back);
    }

    public function reject($id): void
    {
        $this->requireRole(Status::ROLE_PHARMACIST);
        $this->verifyCsrf();

        $model        = new PharmacistPrescription();
        $prescription = $this->findOr404($model, $id);
        $back         = $this->reviewPath($prescription);

        $reason = $this->text('reason');
        if ($reason === '') {
            $this->fail($back, 'A reason is required to reject a prescription.');
        }
        if (mb_strlen($reason) > PharmacistPrescription::NOTES_MAX) {
            $this->fail($back, 'The reason can be at most ' . PharmacistPrescription::NOTES_MAX . ' characters.');
        }

        try {
            $model->reject((int) $prescription['prescription_id'], (int) Session::id(), $reason);
        } catch (RuntimeException $e) {
            $this->fail($back, $e->getMessage());
        } catch (Throwable $e) {
            error_log('Reject prescription failed: ' . $e->getMessage());
            $this->fail($back, 'The prescription could not be rejected. Nothing was changed.');
        }

        $this->audit(Status::ACTION_REJECT, 'Rejected prescription #' . (int) $prescription['prescription_id']);
        $this->flash('success', 'Prescription rejected. The customer was notified with your reason.');
        $this->redirect($back);
    }

    /* ------------------------------------------------------------------ */

    /** The prescription for a URL id, or a 404. */
    private function findOr404(PharmacistPrescription $model, $id): array
    {
        $prescription = $model->find((int) $id);
        if ($prescription === null) {
            $this->notFound();
        }
        return $prescription;
    }

    private function reviewPath(array $prescription): string
    {
        return '/pharmacist/prescriptions/' . (int) $prescription['prescription_id'];
    }

    private function fail(string $path, string $message): void
    {
        $this->flash('error', $message);
        $this->redirect($path);
    }

    private function audit(string $action, string $description): void
    {
        (new AuditLog())->record($action, Status::MODULE_PRESCRIPTION, $description);
    }
}
