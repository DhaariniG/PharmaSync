<?php
/**
 * PharmacistReportController - the Pharmacist's sales report (read only).
 *
 *   sales()     GET /pharmacist/reports/sales?date_from=&date_to=
 *   salesCsv()  GET /pharmacist/reports/sales/csv?date_from=&date_to=
 *
 * No libraries (CLAUDE.md section 6): the page is an HTML table,
 * "Print / Save as PDF" is window.print() plus @media print in
 * salesReport.css, and the CSV is the shared Controller::sendCsv().
 * Both actions read the same filters and call the same model method, so
 * the page and the file always show the same numbers. Each report
 * generated writes one "Generate_report" audit row, like the Admin and
 * Inventory Manager reports.
 */
class PharmacistReportController extends PharmacistBaseController
{
    public function sales(): void
    {
        $this->requireRole(Status::ROLE_PHARMACIST);

        [$filters, $error] = $this->dateRange();

        // A bad date range shows the message and no numbers (never a crash).
        $report = null;
        if ($error === '') {
            $report = (new PharmacistReport())->sales($filters['date_from'], $filters['date_to']);
            $this->logReport('Pharmacist sales report', $filters);
        }

        $this->render('reports.sales', [
            'report'          => $report,
            'filters'         => $filters,
            'error'           => $error,
            'csv_url'         => url('/pharmacist/reports/sales/csv') . '?' . http_build_query($filters),
            'page_title'      => 'Sales Report',
            'active_page'     => 'reports',
            'page_css'        => 'salesReport.css',
            'container_class' => 'dashboard-container',
        ]);
    }

    public function salesCsv(): void
    {
        $this->requireRole(Status::ROLE_PHARMACIST);

        [$filters, $error] = $this->dateRange();
        if ($error !== '') {
            $this->flash('error', $error);
            $this->redirect('/pharmacist/reports/sales');
        }

        $report = (new PharmacistReport())->sales($filters['date_from'], $filters['date_to']);
        $this->logReport('Pharmacist sales report (CSV)', $filters);

        // Three small tables in one file: summary, payment methods, top medicines.
        $rows   = [];
        $rows[] = ['Completed sales', $report['totals']['sales'], $this->amount($report['totals']['revenue'])];
        $rows[] = ['Cancelled or refunded (not counted)', $report['undone']['sales'], $this->amount($report['undone']['revenue'])];
        $rows[] = [];
        $rows[] = ['Payment method', 'Sales', 'Revenue (Rs.)'];
        foreach ($report['by_method'] as $method => $row) {
            $rows[] = [str_replace('_', ' ', $method), $row['sales'], $this->amount($row['revenue'])];
        }
        $rows[] = [];
        $rows[] = ['Top medicine', 'Quantity sold', 'Revenue (Rs.)'];
        foreach ($report['top'] as $row) {
            $rows[] = [$row['name'], (int) $row['quantity'], $this->amount($row['revenue'])];
        }

        $this->sendCsv('pharmacist_sales_' . $filters['date_from'] . '_to_' . $filters['date_to'] . '.csv',
            ['Item', 'Sales', 'Revenue (Rs.)'], $rows);
    }

    /* ------------------------------------------------------------------ */

    /**
     * [filters, error]. Default: this month so far. Both dates must be real
     * YYYY-MM-DD dates and the start must not be after the end; otherwise
     * the error says what is wrong.
     */
    private function dateRange(): array
    {
        $from = $this->text('date_from') !== '' ? $this->text('date_from') : date('Y-m-01');
        $to   = $this->text('date_to') !== '' ? $this->text('date_to') : date('Y-m-d');

        $error = '';
        if (!$this->isDate($from) || !$this->isDate($to)) {
            $error = 'Please enter real dates (YYYY-MM-DD).';
        } elseif ($from > $to) {
            $error = 'The start date must not be after the end date.';
        }

        return [['date_from' => $from, 'date_to' => $to], $error];
    }

    /** Money for the CSV: plain number with 2 decimals, no "Rs." and no commas. */
    private function amount($value): string
    {
        return number_format((float) $value, 2, '.', '');
    }

    /** One audit row per report generated, with the dates used. */
    private function logReport(string $name, array $filters): void
    {
        (new AuditLog())->record(Status::ACTION_GENERATE_REPORT, Status::MODULE_REPORT,
            $name . ' (' . $filters['date_from'] . ' to ' . $filters['date_to'] . ')');
    }
}
