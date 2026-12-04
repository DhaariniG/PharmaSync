<?php
/**
 * AdminPaymentIssueController - money to settle by hand (migration 029).
 *
 *   index()     list (status filter, 15 per page), open issues first
 *   resolve()   POST: Open -> Resolved, with a note saying what was done
 *
 * The rows are written by the order code (refunds due, PayHere payments
 * that could not count, cash shortfalls). The Admin cannot edit or delete
 * them; marking one resolved is the only action, and it is audit logged.
 */
class AdminPaymentIssueController extends AdminBaseController
{
    /** GET /admin/payment-issues?status=&page= */
    public function index(): void
    {
        $this->requireRole(Status::ROLE_ADMIN);

        $status = $this->text('status', Status::PAYMENT_ISSUE_OPEN);
        if ($status !== 'all' && !in_array($status, Status::PAYMENT_ISSUE_STATUSES, true)) {
            $status = Status::PAYMENT_ISSUE_OPEN;
        }
        $filter = $status === 'all' ? '' : $status;

        $model   = new PaymentIssue();
        $perPage = PaymentIssue::PER_PAGE;
        $total   = $model->count($filter);
        $pages   = max(1, (int) ceil($total / $perPage));
        $page    = $this->pageNumber($pages);

        $this->render('payment-issues/index', [
            'issues'      => $model->list($filter, $perPage, ($page - 1) * $perPage),
            'summary'     => $model->openSummary(),
            'status'      => $status,
            'statuses'    => Status::PAYMENT_ISSUE_STATUSES,
            'total'       => $total,
            'page'        => $page,
            'pages'       => $pages,
            'per_page'    => $perPage,
            'page_title'  => 'Payment Issues',
            'active_page' => 'payment-issues',
            'page_css'    => 'feedback.css',
        ]);
    }

    /** POST /admin/payment-issues/resolve (issue_id, resolution_note) */
    public function resolve(): void
    {
        $this->verifyCsrf();
        $this->requireRole(Status::ROLE_ADMIN);

        try {
            $reference = (new PaymentIssue())->resolve((int) $this->text('issue_id'), (int) Session::id(), $this->text('resolution_note'));
            (new AuditLog())->record(Status::ACTION_UPDATE, Status::MODULE_ORDER,
                'Resolved payment issue #' . (int) $this->text('issue_id') . ' (order ' . $reference . '): ' . $this->text('resolution_note'));
            $this->flash('success', 'Marked as resolved.');
        } catch (RuntimeException $e) {
            $this->flash('error', $e->getMessage());
        } catch (Throwable $e) {
            error_log('Resolve payment issue failed: ' . $e->getMessage());
            $this->flash('error', 'It could not be marked resolved. Nothing was changed.');
        }

        header('Location: ' . $this->safeReferer('/admin/payment-issues'));
        exit;
    }
}
