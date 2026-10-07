<?php
/**
 * AdminFeedbackController - customer Feedback and Complaints.
 *
 *   index()     list (type / status filter, 10 per page)
 *   resolve()   POST: Pending -> Resolved (audit logged)
 *
 * Customers create the rows in their own module. The Admin can only read
 * them and mark them resolved; nothing is edited or deleted.
 */
class AdminFeedbackController extends AdminBaseController
{
    /** GET /admin/feedback?type=&status=&page= */
    public function index(): void
    {
        $this->requireRole(Status::ROLE_ADMIN);

        $type    = $this->text('type');
        $status  = $this->text('status');
        $filters = [
            'type'   => in_array($type, Status::FEEDBACK_TYPES, true) ? $type : '',
            'status' => in_array($status, Status::FEEDBACK_STATUSES, true) ? $status : '',
        ];

        $model   = new AdminFeedback();
        $perPage = AdminFeedback::PER_PAGE;
        $total   = $model->count($filters);
        $pages   = max(1, (int) ceil($total / $perPage));
        $page    = $this->pageNumber($pages);

        $this->render('feedback/index', [
            'entries'     => $model->list($filters, $perPage, ($page - 1) * $perPage),
            'open_complaints' => $model->countUnresolvedComplaints(),
            'filters'     => $filters,
            'types'       => Status::FEEDBACK_TYPES,
            'statuses'    => Status::FEEDBACK_STATUSES,
            'total'       => $total,
            'page'        => $page,
            'pages'       => $pages,
            'per_page'    => $perPage,
            'page_title'  => 'Feedback & Complaints',
            'active_page' => 'feedback',
            'page_css'    => 'feedback.css',
        ]);
    }

    /** POST /admin/feedback/resolve (feedback_id) */
    public function resolve(): void
    {
        $this->verifyCsrf();
        $this->requireRole(Status::ROLE_ADMIN);

        try {
            (new AdminFeedback())->resolve((int) $this->text('feedback_id'));
            $this->flash('success', 'Marked as resolved.');
        } catch (RuntimeException $e) {
            $this->flash('error', $e->getMessage());
        } catch (Throwable $e) {
            error_log('Resolve feedback failed: ' . $e->getMessage());
            $this->flash('error', 'It could not be marked resolved. Nothing was changed.');
        }

        // Back to the same filtered page.
        header('Location: ' . $this->safeReferer('/admin/feedback'));
        exit;
    }
}
