<?php
/**
 * AdminReportController - the six Admin reports. No libraries:
 *   - the screen is an HTML table built from SQL, with a total row
 *   - "Print / Save as PDF" is the browser's own print (window.print())
 *     plus an @media print block in report_view.css
 *   - "Download CSV" is PHP's fputcsv() with download headers
 *
 *   index()                              the report cards
 *   sales() / salesCsv()                 AdminReport::sales()
 *   turnover() / turnoverCsv()           AdminReport::turnover()
 *   stockMovement() / stockMovementCsv() InventoryReport::stockMovement() (reused)
 *   expiry() / expiryCsv()               InventoryReport::expiry() (reused)
 *   userActivity() / userActivityCsv()   AdminReport::userActivity()
 *   delivery() / deliveryCsv()           AdminReport::delivery()
 *
 * The HTML and the CSV action of a report read the same filters and call
 * the same model method, so they always show the same numbers. Every
 * report generated writes a "Generate_report" row to the audit log.
 */
class AdminReportController extends AdminBaseController
{
    /** Expiry windows offered in the dropdown (days), plus the setting. */
    private const EXPIRY_WINDOWS = [30, 60, 90, 180];

    /** GET /admin/reports */
    public function index(): void
    {
        $this->requireRole(Status::ROLE_ADMIN);

        $this->render('reports/index', [
            'default_from' => date('Y-m-01'),
            'default_to'   => date('Y-m-d'),
            'recent'       => (new InventoryReport())->recentForUser((int) Session::id()),
            'page_title'   => 'Reports',
            'active_page'  => 'reports',
            'page_css'     => 'reports.css',
        ]);
    }

    /* ==================================================================
     * Sales
     * ================================================================== */

    /** GET /admin/reports/sales?date_from=&date_to= */
    public function sales(): void
    {
        $this->requireRole(Status::ROLE_ADMIN);

        $filters = $this->dateRange();
        $report  = (new AdminReport())->sales($filters['date_from'], $filters['date_to']);
        $this->logReport('Sales report', $filters);

        $this->showReport('sales', 'Sales Report', $report, $filters);
    }

    /** GET /admin/reports/sales/csv?date_from=&date_to= */
    public function salesCsv(): void
    {
        $this->requireRole(Status::ROLE_ADMIN);

        $filters = $this->dateRange();
        $report  = (new AdminReport())->sales($filters['date_from'], $filters['date_to']);
        $this->logReport('Sales report (CSV)', $filters);

        $rows = [];
        foreach ($report['rows'] as $row) {
            $rows[] = [$row['sale_day'], (int) $row['payments'], $this->amount($row['online']), $this->amount($row['counter']),
                       $this->amount($row['cash']), $this->amount($row['card']), $this->amount($row['gateway']),
                       $this->amount($row['total'])];
        }
        $t = $report['totals'];
        $rows[] = ['TOTAL', (int) $t['payments'], $this->amount($t['online']), $this->amount($t['counter']),
                   $this->amount($t['cash']), $this->amount($t['card']), $this->amount($t['gateway']), $this->amount($t['total'])];

        $this->sendCsv('sales_' . $filters['date_from'] . '_to_' . $filters['date_to'] . '.csv',
            ['Date', 'Payments', 'Online (Rs.)', 'Counter (Rs.)', 'Cash (Rs.)', 'Card (Rs.)', 'PayHere (Rs.)', 'Total (Rs.)'], $rows);
    }

    /* ==================================================================
     * Inventory turnover
     * ================================================================== */

    /** GET /admin/reports/turnover?date_from=&date_to= */
    public function turnover(): void
    {
        $this->requireRole(Status::ROLE_ADMIN);

        (new InventoryBatch())->refreshStatuses();
        $filters = $this->dateRange();
        $report  = (new AdminReport())->turnover($filters['date_from'], $filters['date_to']);
        $this->logReport('Inventory turnover report', $filters);

        $this->showReport('turnover', 'Inventory Turnover Report', $report, $filters);
    }

    /** GET /admin/reports/turnover/csv?date_from=&date_to= */
    public function turnoverCsv(): void
    {
        $this->requireRole(Status::ROLE_ADMIN);

        (new InventoryBatch())->refreshStatuses();
        $filters = $this->dateRange();
        $report  = (new AdminReport())->turnover($filters['date_from'], $filters['date_to']);
        $this->logReport('Inventory turnover report (CSV)', $filters);

        $rows = [];
        foreach ($report['rows'] as $row) {
            $rows[] = [$row['name'], $row['category_name'], $row['status'], (int) $row['units_sold'], (int) $row['stock'],
                       $row['turnover'] === null ? 'no stock' : $row['turnover']];
        }
        $t = $report['totals'];
        $rows[] = ['TOTAL (' . $t['medicines'] . ' medicines)', '', '', (int) $t['units_sold'], (int) $t['stock'],
                   $t['turnover'] === null ? 'no stock' : $t['turnover']];

        $this->sendCsv('turnover_' . $filters['date_from'] . '_to_' . $filters['date_to'] . '.csv',
            ['Medicine', 'Category', 'Status', 'Units sold', 'Sellable stock now', 'Turnover'], $rows);
    }

    /* ==================================================================
     * Stock movement (reuses the Inventory Manager's InventoryReport)
     * ================================================================== */

    /** GET /admin/reports/stock-movement?date_from=&date_to=&medicine_id= */
    public function stockMovement(): void
    {
        $this->requireRole(Status::ROLE_ADMIN);

        $filters = $this->dateRange() + ['medicine_id' => (int) $this->text('medicine_id') ?: ''];
        $report  = (new InventoryReport())->stockMovement($filters['date_from'], $filters['date_to'], (int) $filters['medicine_id']);
        $this->logReport('Stock movement report', $filters);

        $this->showReport('stock_movement', 'Stock Movement Report', $report, $filters, [
            'medicines' => (new InventoryMedicine())->options(),
        ]);
    }

    /** GET /admin/reports/stock-movement/csv?date_from=&date_to=&medicine_id= */
    public function stockMovementCsv(): void
    {
        $this->requireRole(Status::ROLE_ADMIN);

        $filters = $this->dateRange() + ['medicine_id' => (int) $this->text('medicine_id') ?: ''];
        $report  = (new InventoryReport())->stockMovement($filters['date_from'], $filters['date_to'], (int) $filters['medicine_id']);
        $this->logReport('Stock movement report (CSV)', $filters);

        $rows = [];
        foreach ($report['rows'] as $row) {
            $rows[] = [$row['medicine_name'], (int) $row['movements'], (int) $row['units_in'], (int) $row['units_out'], (int) $row['net']];
        }
        $t = $report['totals'];
        $rows[] = ['TOTAL', (int) $t['movements'], (int) $t['units_in'], (int) $t['units_out'], (int) $t['net']];

        $this->sendCsv('stock_movement_' . $filters['date_from'] . '_to_' . $filters['date_to'] . '.csv',
            ['Medicine', 'Movements', 'Units in', 'Units out', 'Net change'], $rows);
    }

    /* ==================================================================
     * Expiry (reuses the Inventory Manager's InventoryReport)
     * ================================================================== */

    /** GET /admin/reports/expiry?days= */
    public function expiry(): void
    {
        $this->requireRole(Status::ROLE_ADMIN);

        (new InventoryBatch())->refreshStatuses();
        $filters = ['days' => $this->expiryDays()];
        $report  = (new InventoryReport())->expiry($filters['days']);
        $this->logReport('Expiry report', $filters);

        $this->showReport('expiry', 'Expiry Report', $report, $filters, [
            'windows' => $this->expiryWindows(),
        ]);
    }

    /** GET /admin/reports/expiry/csv?days= */
    public function expiryCsv(): void
    {
        $this->requireRole(Status::ROLE_ADMIN);

        (new InventoryBatch())->refreshStatuses();
        $days   = $this->expiryDays();
        $report = (new InventoryReport())->expiry($days);
        $this->logReport('Expiry report (CSV)', ['days' => $days]);

        $rows = [];
        foreach ($report['rows'] as $row) {
            $rows[] = [$row['medicine_name'], $row['batch_number'], $row['supplier_name'], $row['expiry_date'],
                       (int) $row['days_left'], (int) $row['quantity'], $this->amount($row['value_at_risk'])];
        }
        $t = $report['totals'];
        $rows[] = ['TOTAL (' . $t['batches'] . ' batches)', '', '', '', '', (int) $t['quantity'], $this->amount($t['value_at_risk'])];

        $this->sendCsv('expiry_' . $days . '_days_' . date('Y-m-d') . '.csv',
            ['Medicine', 'Batch number', 'Supplier', 'Expiry date', 'Days left', 'Quantity at risk', 'Value at risk (Rs.)'], $rows);
    }

    /* ==================================================================
     * User activity (audit log)
     * ================================================================== */

    /** GET /admin/reports/user-activity?date_from=&date_to= */
    public function userActivity(): void
    {
        $this->requireRole(Status::ROLE_ADMIN);

        $filters = $this->dateRange();
        // Log first, so this report counts itself like any other action.
        $this->logReport('User activity report', $filters);
        $report = (new AdminReport())->userActivity($filters['date_from'], $filters['date_to']);

        $this->showReport('user_activity', 'User Activity Report', $report, $filters);
    }

    /** GET /admin/reports/user-activity/csv?date_from=&date_to= */
    public function userActivityCsv(): void
    {
        $this->requireRole(Status::ROLE_ADMIN);

        $filters = $this->dateRange();
        $this->logReport('User activity report (CSV)', $filters);
        $report = (new AdminReport())->userActivity($filters['date_from'], $filters['date_to']);

        // Two small tables in one file: per user, then per module.
        $rows = [];
        foreach ($report['rows'] as $row) {
            $rows[] = [$row['full_name'], str_replace('_', ' ', $row['role']), (int) $row['actions'], (int) $row['logins'], $row['last_action']];
        }
        $t = $report['totals'];
        $rows[] = ['TOTAL (' . $t['users'] . ' users)', '', (int) $t['actions'], (int) $t['logins'], ''];
        $rows[] = [];
        $rows[] = ['Module', 'Users', 'Actions'];
        foreach ($report['by_module'] as $row) {
            $rows[] = [str_replace('_', ' ', $row['module']), (int) $row['users'], (int) $row['actions']];
        }

        $this->sendCsv('user_activity_' . $filters['date_from'] . '_to_' . $filters['date_to'] . '.csv',
            ['User', 'Role', 'Actions', 'Logins', 'Last action'], $rows);
    }

    /* ==================================================================
     * Delivery
     * ================================================================== */

    /** GET /admin/reports/delivery?date_from=&date_to= */
    public function delivery(): void
    {
        $this->requireRole(Status::ROLE_ADMIN);

        $filters = $this->dateRange();
        $report  = (new AdminReport())->delivery($filters['date_from'], $filters['date_to']);
        $this->logReport('Delivery report', $filters);

        $this->showReport('delivery', 'Delivery Report', $report, $filters);
    }

    /** GET /admin/reports/delivery/csv?date_from=&date_to= */
    public function deliveryCsv(): void
    {
        $this->requireRole(Status::ROLE_ADMIN);

        $filters = $this->dateRange();
        $report  = (new AdminReport())->delivery($filters['date_from'], $filters['date_to']);
        $this->logReport('Delivery report (CSV)', $filters);

        $rows = [];
        foreach ($report['rows'] as $row) {
            $rows[] = [$row['partner_name'], (int) $row['total'], (int) $row['delivered'], (int) $row['failed'], (int) $row['open_now'],
                       $row['success_rate'] === null ? '' : $row['success_rate'],
                       $row['avg_minutes'] === null ? '' : round((float) $row['avg_minutes'] / 60, 1)];
        }
        $t = $report['totals'];
        $rows[] = ['TOTAL (all deliveries, ' . $t['unassigned'] . ' not assigned yet)', (int) $t['deliveries'], (int) $t['delivered'],
                   (int) $t['failed'], '', $t['success_rate'] === null ? '' : $t['success_rate'],
                   $t['avg_minutes'] === null ? '' : round($t['avg_minutes'] / 60, 1)];
        $rows[] = [];
        $rows[] = ['Status', 'Deliveries'];
        foreach ($report['by_status'] as $status => $count) {
            $rows[] = [str_replace('_', ' ', $status), (int) $count];
        }

        $this->sendCsv('delivery_' . $filters['date_from'] . '_to_' . $filters['date_to'] . '.csv',
            ['Delivery Partner', 'Deliveries', 'Delivered', 'Failed', 'Open now', 'Success rate (%)', 'Avg hours assigned to delivered'], $rows);
    }

    /* ------------------------------------------------------------------
     * Private helpers
     * ------------------------------------------------------------------ */

    /** Render one report view with the things every report view needs. */
    private function showReport(string $view, string $title, array $report, array $filters, array $extra = []): void
    {
        $slug = str_replace('_', '-', $view);

        $this->render('reports/' . $view, $extra + [
            'report'      => $report,
            'filters'     => $filters,
            'form_url'    => url('/admin/reports/' . $slug),
            'csv_url'     => url('/admin/reports/' . $slug . '/csv') . $this->query($filters),
            'page_title'  => $title,
            'active_page' => 'reports',
            'page_css'    => 'report_view.css',
        ]);
    }

    /** The expiry window in days: 1 to 3650, default = the near-expiry setting. */
    private function expiryDays(): int
    {
        $days = (int) $this->text('days');
        return $days >= 1 && $days <= 3650 ? $days : (new SystemSetting())->nearExpiryDays();
    }

    /** The dropdown windows plus the near-expiry setting, smallest first. */
    private function expiryWindows(): array
    {
        $windows   = self::EXPIRY_WINDOWS;
        $windows[] = (new SystemSetting())->nearExpiryDays();
        $windows   = array_values(array_unique($windows));
        sort($windows);
        return $windows;
    }

    /** Money for the CSV: plain number with 2 decimals, no "Rs." and no commas. */
    private function amount($value): string
    {
        return number_format((float) $value, 2, '.', '');
    }

    /** "?a=1&b=2" from the non-empty filters, for the CSV link. */
    private function query(array $filters): string
    {
        $filters = array_filter($filters, fn($value) => $value !== '' && $value !== null);
        return $filters ? '?' . http_build_query($filters) : '';
    }

    /** One audit row per report generated, with the filters used. */
    private function logReport(string $name, array $filters): void
    {
        $used = [];
        foreach ($filters as $key => $value) {
            if ($value !== '' && $value !== null) {
                $used[] = $key . '=' . $value;
            }
        }
        (new AuditLog())->record(Status::ACTION_GENERATE_REPORT, Status::MODULE_REPORT,
            $name . ($used ? ' (' . implode(', ', $used) . ')' : ''));
    }

    /**
     * Send rows as a CSV download and stop.
     * Content-Disposition: attachment makes the browser save the file
     * instead of showing it.
     */
    private function sendCsv(string $filename, array $header, array $rows): void
    {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');

        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");   // UTF-8 marker so Excel shows names correctly
        fputcsv($out, $header);
        foreach ($rows as $row) {
            fputcsv($out, array_map([$this, 'csvCell'], $row));
        }
        fclose($out);
        exit;
    }

    /**
     * Stop "CSV injection": Excel runs a cell that starts with = + - or @
     * as a formula. Such TEXT cells get a leading apostrophe so Excel
     * shows them as plain text. Real numbers (e.g. a net change of -10)
     * are left alone - a number cannot hold a formula.
     */
    private function csvCell($value)
    {
        if (is_int($value) || is_float($value) || is_numeric($value)) {
            return $value;
        }
        $value = (string) $value;
        if ($value !== '' && in_array($value[0], ['=', '+', '-', '@'], true)) {
            return "'" . $value;
        }
        return $value;
    }
}
