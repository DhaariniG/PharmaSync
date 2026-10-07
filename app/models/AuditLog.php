<?php
/**
 * AuditLog - writes one row to `audit_log` when something important
 * happens (login, stock change, account change, ...). The Admin's Audit
 * Logs page reads these rows.
 *
 * Use it from a controller AFTER the action has succeeded:
 *
 *   (new AuditLog())->record(Status::ACTION_CREATE, Status::MODULE_INVENTORY,
 *                            'Added medicine "Paracetamol 500mg"');
 *
 * $action and $module must be values from the audit_log ENUMs (see the
 * ACTION_* and MODULE_* constants in app/core/Status.php).
 *
 * Logging must NEVER break the page: if the insert fails, the error goes
 * to the PHP error log and the user carries on as normal.
 */
class AuditLog extends Model
{
    protected string $table = 'audit_log';

    /**
     * Record one action for the logged-in user.
     *
     * $userId is only for the rare case where nobody is logged in yet but
     * we know who it was, e.g. a failed login for a known email address.
     * audit_log.user_id is NOT NULL, so with no user at all nothing is
     * written.
     */
    public function record(string $action, string $module, ?string $details = null, ?int $userId = null): void
    {
        $userId = $userId ?? Session::id();

        if ($userId === null) {
            return;
        }

        // Check the ENUM values here: MySQL in non-strict mode (the XAMPP
        // default) would silently store '' instead of raising an error.
        if (!in_array($action, Status::AUDIT_ACTIONS, true) || !in_array($module, Status::AUDIT_MODULES, true)) {
            error_log("AuditLog::record skipped: unknown action '$action' or module '$module'");
            return;
        }

        try {
            $this->insertRow([
                'user_id'     => $userId,
                'action'      => $action,
                'module'      => $module,
                'ip_address'  => $_SERVER['REMOTE_ADDR'] ?? null,
                // Keep descriptions short; a TEXT column holds at most 64 KB.
                'description' => $details === null ? null : mb_substr($details, 0, 1000),
            ]);
        } catch (Throwable $e) {
            error_log('AuditLog::record failed: ' . $e->getMessage());
        }
    }
}
