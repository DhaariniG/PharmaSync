<?php
/**
 * PharmacistMedicineController - Medicine Availability (READ ONLY).
 *
 *   index()  GET /pharmacist/medicines?q=&category=&rx=&page=
 *
 * Search, category and Rx/OTC filters, sellable stock, price and the
 * in-stock alternates (same generic name). No create/edit/delete: the
 * Inventory Manager owns medicines (SPEC 2.4).
 */
class PharmacistMedicineController extends PharmacistBaseController
{
    protected string $viewBase = 'pharmacist';

    public function index(): void
    {
        $this->requireRole(Status::ROLE_PHARMACIST);

        $rx = (string) $this->input('rx', '');
        if (!in_array($rx, ['rx', 'otc'], true)) {
            $rx = '';
        }
        $filters = [
            'q'        => mb_substr($this->text('q'), 0, 100),
            'category' => max(0, (int) $this->input('category', 0)),
            'rx'       => $rx,
            'stock'    => $this->input('stock') === 'low' ? 'low' : '',
        ];

        $model = new PharmacistMedicine();
        $total = $model->count($filters);
        $pages = max(1, (int) ceil($total / PharmacistMedicine::PER_PAGE));
        $page  = min(max(1, (int) $this->input('page', 1)), $pages);

        $this->render('medicine.index', [
            'medicines'       => $model->list($filters, PharmacistMedicine::PER_PAGE, ($page - 1) * PharmacistMedicine::PER_PAGE),
            'categories'      => $model->categories(),
            'filters'         => $filters,
            'page'            => $page,
            'pages'           => $pages,
            'total'           => $total,
            'page_title'      => 'Medicine Availability',
            'active_page'     => 'medicines',
            'page_css'        => 'medicineAvailability.css',
            'container_class' => 'container',
        ]);
    }
}
