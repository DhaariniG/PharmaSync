<?php
/**
 * AdminBaseController - the parent of every Admin controller.
 *
 * WHY: the Admin sidebar on every page shows how many purchase orders are
 * waiting for approval and how many notifications are unread. This class
 * adds those numbers once, in render(), so no action has to remember them
 * and views stay display-only.
 *
 * It also holds three small input helpers that several Admin screens
 * need (dates in filters, the page number, a date range), so each
 * controller does not keep its own copy.
 */
class AdminBaseController extends Controller
{
    protected string $viewBase = 'admin';

    protected function render(string $view, array $data = [], ?string $base = null): void
    {
        $data['po_pending_count']     = (new InventoryPurchaseOrder())->countByStatus(Status::PO_PENDING);
        $data['unread_notifications'] = (new AdminNotification())->unreadCount((int) Session::id());

        parent::render($view, $data, $base);
    }

    /** A GET/POST date field if it is a real YYYY-MM-DD date, otherwise ''. */
    protected function dateInput(string $key): string
    {
        $value = $this->text($key);
        $date  = DateTime::createFromFormat('Y-m-d', $value);

        return ($date !== false && $date->format('Y-m-d') === $value) ? $value : '';
    }

    /**
     * date_from / date_to for a report. Default: this month so far.
     * A back-to-front range is swapped instead of showing nothing.
     */
    protected function dateRange(): array
    {
        $from = $this->dateInput('date_from') ?: date('Y-m-01');
        $to   = $this->dateInput('date_to') ?: date('Y-m-d');

        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }
        return ['date_from' => $from, 'date_to' => $to];
    }

    /** The ?page= number, kept between 1 and $pages. */
    protected function pageNumber(int $pages): int
    {
        return min($pages, max(1, (int) ($_GET['page'] ?? 1)));
    }
}
