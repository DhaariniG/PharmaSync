<?php
/**
 * AdminPrescriptionController - prescriptions, VIEW ONLY for the Admin
 * (SPEC section 7: Prescriptions - Admin "view").
 *
 *   index()  GET /admin/prescriptions?status=&q=&page=
 *   show()   GET /admin/prescriptions/show?id=
 *   file()   GET /admin/prescriptions/file?id=   the image, through PrescriptionFile
 *
 * There is no POST action here on purpose: only the Pharmacist approves,
 * rejects or edits a prescription.
 */
class AdminPrescriptionController extends AdminBaseController
{
    public function index(): void
    {
        $this->requireRole(Status::ROLE_ADMIN);

        $status  = $this->text('status');
        $filters = [
            'status' => in_array($status, Status::RX_STATUSES, true) ? $status : '',
            'q'      => mb_substr($this->text('q'), 0, 100),
        ];

        $model   = new AdminPrescription();
        $perPage = AdminPrescription::PER_PAGE;
        $total   = $model->count($filters);
        $pages   = max(1, (int) ceil($total / $perPage));
        $page    = $this->pageNumber($pages);

        $this->render('prescriptions/index', [
            'prescriptions' => $model->list($filters, $perPage, ($page - 1) * $perPage),
            'counts'        => $model->countsByStatus(),
            'filters'       => $filters,
            'total'         => $total,
            'page'          => $page,
            'pages'         => $pages,
            'per_page'      => $perPage,
            'page_title'    => 'Prescriptions',
            'active_page'   => 'prescriptions',
            'page_css'      => 'prescriptions.css',
        ]);
    }

    public function show(): void
    {
        $this->requireRole(Status::ROLE_ADMIN);

        $id           = (int) $this->text('id');
        $model        = new AdminPrescription();
        $prescription = $model->find($id);

        if ($prescription === null) {
            $this->flash('error', 'That prescription was not found.');
            $this->redirect('/admin/prescriptions');
        }

        $this->render('prescriptions/show', [
            'prescription' => $prescription,
            'items'        => $model->items($id),
            'file_url'     => url('/admin/prescriptions/file?id=' . $id),
            'is_pdf'       => PrescriptionFile::isPdf((string) $prescription['image_path']),
            'page_title'   => 'Prescription #RX-' . $id,
            'active_page'  => 'prescriptions',
            'page_css'     => 'prescriptions.css',
        ]);
    }

    /** The image or PDF. The role is checked first, then the shared safe helper sends it. */
    public function file(): void
    {
        $this->requireRole(Status::ROLE_ADMIN);

        $prescription = (new AdminPrescription())->find((int) $this->text('id'));
        if ($prescription === null || !PrescriptionFile::serve((string) $prescription['image_path'])) {
            $this->notFound();
        }
    }
}
