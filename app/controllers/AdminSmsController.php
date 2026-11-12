<?php
/**
 * AdminSmsController - "SMS inbox (demo)", READ ONLY (NIC change, D10).
 *
 *   index()   GET /admin/sms-inbox
 *
 * DEMO ONLY: the project has no SMS gateway, so every "SMS" (forgot-password
 * and claim codes) is a row in sms_outbox. This page lets the Admin see what
 * the customer would have received. Only the Admin can open it: the messages
 * contain live one-time codes (documented demo limitation).
 */
class AdminSmsController extends AdminBaseController
{
    /** How many messages the page shows (the newest first). */
    private const SHOW = 200;

    public function index(): void
    {
        $this->requireRole(Status::ROLE_ADMIN);

        $this->render('sms/index', [
            'messages'    => (new SmsOutbox())->latest(self::SHOW),
            'show'        => self::SHOW,
            'page_title'  => 'SMS Inbox (demo)',
            'active_page' => 'sms-inbox',
            // The same table look as the Audit Logs page; no new CSS file.
            'page_css'    => 'audit_logs.css',
        ]);
    }
}
