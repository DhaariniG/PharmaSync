<?php
/**
 * SmsOutbox - the DEMO "SMS gateway" (table sms_outbox, migration 020).
 *
 * DEMO ONLY (docs/NIC_CHANGE_PLAN.md, D10): this project has no real SMS
 * service, so NO SMS IS EVER SENT. "Sending" an SMS just saves a row here,
 * and the Admin reads the rows on the "SMS inbox (demo)" page to see what
 * the customer would have received.
 *
 * Known demo limitation: the message text CONTAINS the one-time code, so
 * anyone who can read this table (the Admin) can see live codes. A real
 * system would hand the text to an SMS provider and never store it.
 *
 *   (new SmsOutbox())->queue('0771234567', 'Your PharmaSync code is 048213 ...',
 *                            Status::OTP_RESET_PASSWORD);
 *   $rows = (new SmsOutbox())->latest(50);
 */
class SmsOutbox extends Model
{
    protected string $table = 'sms_outbox';

    /** sms_outbox.message is VARCHAR(500). */
    private const MESSAGE_MAX = 500;

    /** The most rows latest() returns, so the page can never get huge. */
    private const LATEST_MAX = 200;

    /**
     * "Send" one SMS: save it as a row. Returns the new id.
     * $toMobile should already be in 07XXXXXXXX form (Mobile::normalize()).
     * Only INSERTs, so it can run inside the caller's transaction.
     */
    public function queue(string $toMobile, string $message, string $purpose): int
    {
        if (!in_array($purpose, Status::OTP_PURPOSES, true)) {
            throw new InvalidArgumentException('Unknown SMS purpose: ' . $purpose);
        }

        return $this->insertRow([
            'to_mobile' => $toMobile,
            'message'   => mb_substr($message, 0, self::MESSAGE_MAX),
            'purpose'   => $purpose,
        ]);
    }

    /** The newest messages first, at most $limit (1-200) of them. */
    public function latest(int $limit = 50): array
    {
        // LIMIT takes a whole number written into the SQL. It is safe
        // because it is forced to an int between 1 and 200 first (the
        // same way the Admin account list builds its LIMIT).
        $limit = max(1, min(self::LATEST_MAX, $limit));

        return $this->fetchAll(
            'SELECT id, to_mobile, message, purpose, created_at
               FROM sms_outbox
              ORDER BY id DESC
              LIMIT ' . $limit
        );
    }
}
