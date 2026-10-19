<?php
/**
 * CustomerFeedbackController - send feedback or a complaint.
 *
 *   index()  GET  /customer/feedback   the form + the customer's own list
 *   store()  POST /customer/feedback   save as Pending (Admin resolves it)
 *
 * The related order must be one of the customer's own orders; the model
 * checks that, so a different id typed into the form is refused.
 */
class CustomerFeedbackController extends Controller
{
    protected string $viewBase = 'customer';

    public function index(): void
    {
        $this->requireRole(Status::ROLE_CUSTOMER);

        $model      = new CustomerFeedback();
        $customerId = (int) Session::id();

        $this->render('feedback.index', [
            'submissions' => $model->listForCustomer($customerId),
            'orders'      => $model->ordersForCustomer($customerId),
            'old'         => Session::takeOld(),
        ]);
    }

    public function store(): void
    {
        $this->requireRole(Status::ROLE_CUSTOMER);
        $this->verifyCsrf();

        $type    = $this->text('type');
        $message = $this->text('message');
        $orderId = (int) $this->input('order_id', 0);
        $orderId = $orderId > 0 ? $orderId : null;

        Session::keepOld(['type' => $type, 'message' => $message, 'order_id' => (string) ($orderId ?? '')]);

        if (!in_array($type, Status::FEEDBACK_TYPES, true)) {
            $this->back('Please choose Feedback or Complaint.');
        }
        if ($message === '') {
            $this->back('Please write your message.');
        }
        if (mb_strlen($message) > CustomerFeedback::MESSAGE_MAX) {
            $this->back('The message can be at most ' . CustomerFeedback::MESSAGE_MAX . ' characters.');
        }

        $id = (new CustomerFeedback())->create((int) Session::id(), $type, $orderId, $message);
        if ($id === null) {
            $this->back('That order is not one of your orders.');
        }

        Session::takeOld();
        (new AuditLog())->record(Status::ACTION_CREATE, Status::MODULE_ORDER,
            'Customer sent ' . strtolower($type) . ' #' . $id);

        $this->flash('success', 'Thank you. Your ' . strtolower($type) . ' was sent to the pharmacy.');
        $this->redirect('/customer/feedback');
    }

    /** Back to the form with an error message. */
    private function back(string $message): void
    {
        $this->flash('error', $message);
        $this->redirect('/customer/feedback');
    }
}
