<?php
/**
 * InventoryManagerReportController - Inventory, Expiry and Stock Movement
 * reports. No libraries:
 *   - the screen is an HTML table built from SQL (InventoryReport model)
 *   - "Print / Save as PDF" is the browser's own print (window.print())
 *   - "Download CSV" is PHP's fputcsv() with download headers
 *
 *   index()                  the three report cards
 *   inventory() / inventoryCsv()
 *   expiry() / expiryCsv()
 *   stockMovement() / stockMovementCsv()
 *
 * The HTML and CSV actions read the same filters and call the same model
 * method, so the two always show the same numbers. Each report generated
 * writes a "Generate_report" row to the audit log.
 */
class InventoryManagerReportController extends InventoryManagerBaseController
{
    /** Expiry windows offered in the dropdown (days). */
    private const EXPIRY_WINDOWS = [30, 60, 90, 180];

    /** GET /InventoryManager/reports */
    public function index(): void
    {
        $this->requireRole(Status::ROLE_INVENTORY_MANAGER);

        $medicines = new InventoryMedicine();

        $this->render('report/index', [
            'categories'     => $medicines->categories(),
            'statuses'       => Status::MEDICINE_STATUSES,
            'medicines'      => $medicines->options(),
            'windows'        => $this->expiryWindows(),
            'default_from'   => date('Y-m-01'),
            'default_to'     => date('Y-m-d'),
            'recent'         => (new InventoryReport())->recentForUser((int) Session::id()),
            'page_title'     => 'Reports',
            'active_page'    => 'reports',
            'page_css'       => 'reports.css',
        ]);
    }

    /* ==================================================================
     * Inventory report
     * ================================================================== */

    /** GET /InventoryManager/reports/inventory?category_id=&status= */
    public function inventory(): void
    {
        $this->requireRole(Status::ROLE_INVENTORY_MANAGER);

        (new InventoryBatch())->refreshStatuses();
        $filters = $this->inventoryFilters();
        $report  = (new InventoryReport())->inventory($filters);
        $this->logReport('Inventory report', $filters);

        $this->render('report/inventory', [
            'report'      => $report,
            'filters'     => $filters,
            'categories'  => (new InventoryMedicine())->categories(),
            'statuses'    => Status::MEDICINE_STATUSES,
            'csv_url'     => url('/InventoryManager/reports/inventory/csv') . $this->query($filters),
            'page_title'  => 'Inventory Report',
            'active_page' => 'reports',
            'page_css'    => 'report_view.css',
        ]);
    }

    /** GET /InventoryManager/reports/inventory/csv?category_id=&status= */
    public function inventoryCsv(): void
    {
        $this->requireRole(Status::ROLE_INVENTORY_MANAGER);

        (new InventoryBatch())->refreshStatuses();
        $filters = $this->inventoryFilters();
        $report  = (new InventoryReport())->inventory($filters);
        $this->logReport('Inventory report (CSV)', $filters);

        $rows = [];
        foreach ($report['rows'] as $row) {
            $rows[] = [$row['name'], $row['category_name'], (int) $row['stock'], (int) $row['reorder_level'],
                       $row['status'], number_format((float) $row['stock_value'], 2, '.', '')];
        }
        $rows[] = ['TOTAL (' . $report['totals']['medicines'] . ' medicines)', '', (int) $report['totals']['stock'], '', '',
                   number_format((float) $report['totals']['stock_value'], 2, '.', '')];

        $this->sendCsv('inventory_report_' . date('Y-m-d') . '.csv',
            ['Medicine', 'Category', 'Sellable stock', 'Reorder level', 'Status', 'Stock value (Rs.)'], $rows);
    }

    /* ==================================================================
     * Expiry report
     * ================================================================== */

    /** GET /InventoryManager/reports/expiry?days= */
    public function expiry(): void
    {
        $this->requireRole(Status::ROLE_INVENTORY_MANAGER);

        (new InventoryBatch())->refreshStatuses();
        $days   = $this->expiryDays();
        $report = (new InventoryReport())->expiry($days);
        $this->logReport('Expiry report', ['days' => $days]);

        $this->render('report/expiry', [
            'report'      => $report,
            'days'        => $days,
            'windows'     => $this->expiryWindows(),
            'csv_url'     => url('/InventoryManager/reports/expiry/csv') . $this->query(['days' => $days]),
            'page_title'  => 'Expiry Report',
            'active_page' => 'reports',
            'page_css'    => 'report_view.css',
        ]);
    }

    /** GET /InventoryManager/reports/expiry/csv?days= */
    public function expiryCsv(): void
    {
        $this->requireRole(Status::ROLE_INVENTORY_MANAGER);

        (new InventoryBatch())->refreshStatuses();
        $days   = $this->expiryDays();
        $report = (new InventoryReport())->expiry($days);
        $this->logReport('Expiry report (CSV)', ['days' => $days]);

        $rows = [];
        foreach ($report['rows'] as $row) {
            $rows[] = [$row['medicine_name'], $row['batch_number'], $row['supplier_name'], $row['expiry_date'],
                       (int) $row['days_left'], (int) $row['quantity'],
                       number_format((float) $row['value_at_risk'], 2, '.', '')];
        }
        $rows[] = ['TOTAL (' . $report['totals']['batches'] . ' batches)', '', '', '', '', (int) $report['totals']['quantity'],
                   number_format((float) $report['totals']['value_at_risk'], 2, '.', '')];

        $this->sendCsv('expiry_report_' . $days . '_days_' . date('Y-m-d') . '.csv',
            ['Medicine', 'Batch number', 'Supplier', 'Expiry date', 'Days left', 'Quantity at risk', 'Value at risk (Rs.)'], $rows);
    }

    /* ==================================================================
     * Stock movement report
     * ================================================================== */

    /** GET /InventoryManager/reports/stock-movement?date_from=&date_to=&medicine_id= */
    public function stockMovement(): void
    {
        $this->requireRole(Status::ROLE_INVENTORY_MANAGER);

        $filters = $this->movementFilters();
        $report  = (new InventoryReport())->stockMovement($filters['date_from'], $filters['date_to'], (int) $filters['medicine_id']);
        $this->logReport('Stock movement report', $filters);

        $this->render('report/stock_movement', [
            'report'      => $report,
            'filters'     => $filters,
            'medicines'   => (new InventoryMedicine())->options(),
            'csv_url'     => url('/InventoryManager/reports/stock-movement/csv') . $this->query($filters),
            'page_title'  => 'Stock Movement Report',
            'active_page' => 'reports',
            'page_css'    => 'report_view.css',
        ]);
    }

    /** GET /InventoryManager/reports/stock-movement/csv?date_from=&date_to=&medicine_id= */
    public function stockMovementCsv(): void
    {
        $this->requireRole(Status::ROLE_INVENTORY_MANAGER);

        $filters = $this->movementFilters();
        $report  = (new InventoryReport())->stockMovement($filters['date_from'], $filters['date_to'], (int) $filters['medicine_id']);
        $this->logReport('Stock movement report (CSV)', $filters);

        $rows = [];
        foreach ($report['rows'] as $row) {
            $rows[] = [$row['medicine_name'], (int) $row['movements'], (int) $row['units_in'], (int) $row['units_out'], (int) $row['net']];
        }
        $totals = $report['totals'];
        $rows[] = ['TOTAL', (int) $totals['movements'], (int) $totals['units_in'], (int) $totals['units_out'], (int) $totals['net']];

        $this->sendCsv('stock_movement_' . $filters['date_from'] . '_to_' . $filters['date_to'] . '.csv',
            ['Medicine', 'Movements', 'Units in', 'Units out', 'Net change'], $rows);
    }

    /* ------------------------------------------------------------------
     * Private helpers
     * ------------------------------------------------------------------ */

    /**
     * Status is Active unless the user picks another one, or 'all'.
     * Active by default so "below reorder level" matches Low Stock Alerts
     * (which only looks at Active medicines).
     */
    private function inventoryFilters(): array
    {
        $status = $this->text('status', Status::MEDICINE_ACTIVE);
        return [
            'category_id' => (int) $this->text('category_id') ?: '',
            'status'      => in_array($status, Status::MEDICINE_STATUSES, true) ? $status : 'all',
        ];
    }

    /** The expiry window in days: 1 to 3650, default = the near-expiry setting. */
    private function expiryDays(): int
    {
        $days = (int) $this->text('days');
        return $days >= 1 && $days <= 3650 ? $days : (new SystemSetting())->nearExpiryDays();
    }

    /** The dropdown windows plus the Admin's near-expiry setting, smallest first. */
    private function expiryWindows(): array
    {
        $windows   = self::EXPIRY_WINDOWS;
        $windows[] = (new SystemSetting())->nearExpiryDays();
        $windows   = array_values(array_unique($windows));
        sort($windows);
        return $windows;
    }

    /** Date range (default: this month so far) and optional medicine. */
    private function movementFilters(): array
    {
        $from = $this->text('date_from');
        $to   = $this->text('date_to');
        $from = $this->isDate($from) ? $from : date('Y-m-01');
        $to   = $this->isDate($to) ? $to : date('Y-m-d');

        if ($from > $to) {
            [$from, $to] = [$to, $from];   // swap a back-to-front range
        }

        return [
            'date_from'   => $from,
            'date_to'     => $to,
            'medicine_id' => (int) $this->text('medicine_id') ?: '',
        ];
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
        fwrite($out, "\xEF\xBB\xBF");   // UTF-8 marker so Excel shows "Rs." and names correctly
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

    /** True if $value is a real date written as YYYY-MM-DD. */
    private function isDate(string $value): bool
    {
        $date = DateTime::createFromFormat('Y-m-d', $value);
        return $date !== false && $date->format('Y-m-d') === $value;
    }
}
