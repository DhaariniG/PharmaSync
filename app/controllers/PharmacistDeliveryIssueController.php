<?php
/**
 * PharmacistDeliveryIssueController - the list of all delivery issues
 * reported by Delivery Partners. READ ONLY: there is no POST action.
 * The Admin re-assigns a failed delivery; the Pharmacist only sees why it
 * failed (SPEC decision 5).
 *
 *   index()  GET /pharmacist/delivery-issues?type=&date_from=&date_to=&page=
 *
 * Each row links to the existing order details page.
 */
class PharmacistDeliveryIssueController extends PharmacistBaseController
{
    public function index(): void
    {
        $this->requireRole(Status::ROLE_PHARMACIST);

        $type = $this->text('type');
        $from = $this->text('date_from');
        $to   = $this->text('date_to');

        // A date that is not a real YYYY-MM-DD date is simply not used.
        $filters = [
            'type'      => in_array($type, Status::ISSUE_TYPES, true) ? $type : '',
            'date_from' => $this->isDate($from) ? $from : '',
            'date_to'   => $this->isDate($to) ? $to : '',
        ];

        $error = '';
        if ($filters['date_from'] !== '' && $filters['date_to'] !== '' && $filters['date_from'] > $filters['date_to']) {
            $error = 'The start date must not be after the end date.';
        }

        $model = new PharmacistDeliveryIssue();
        $total = $error === '' ? $model->count($filters) : 0;
        $pages = max(1, (int) ceil($total / PharmacistDeliveryIssue::PER_PAGE));
        $page  = min(max(1, (int) $this->input('page', 1)), $pages);

        $this->render('delivery-issues.index', [
            'issues'          => $error === '' ? $model->list($filters, PharmacistDeliveryIssue::PER_PAGE, ($page - 1) * PharmacistDeliveryIssue::PER_PAGE) : [],
            'filters'         => $filters,
            'error'           => $error,
            'page'            => $page,
            'pages'           => $pages,
            'total'           => $total,
            'page_title'      => 'Delivery Issues',
            'active_page'     => 'delivery-issues',
            'page_css'        => 'deliveryIssues.css',
            'container_class' => 'dashboard-container',
        ]);
    }
}
