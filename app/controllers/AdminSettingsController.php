<?php
/**
 * AdminSettingsController - system settings the Admin can change.
 *
 *   index()    show the settings (system_settings table)
 *   update()   POST: validate and save them, one audit row per change
 *
 * Only settings that really exist in the database are on this screen:
 *   near_expiry_days          1-365   (Inventory Manager expiry alerts)
 *   prescription_valid_hours  1-168   (used by the Pharmacist step)
 *   min_shelf_life_days       1-60    (the sellable rule, InventoryBatch)
 * The Admin's own name, email and password are on the Profile screen.
 */
class AdminSettingsController extends AdminBaseController
{
    /** GET /admin/settings */
    public function index(): void
    {
        $this->requireRole(Status::ROLE_ADMIN);

        $settings = new SystemSetting();

        $this->showPage([
            SystemSetting::NEAR_EXPIRY_DAYS         => (string) $settings->nearExpiryDays(),
            SystemSetting::PRESCRIPTION_VALID_HOURS => (string) $settings->prescriptionValidHours(),
            SystemSetting::MIN_SHELF_LIFE_DAYS      => (string) InventoryBatch::minShelfLifeDays(),
        ], []);
    }

    /** POST /admin/settings */
    public function update(): void
    {
        $this->verifyCsrf();
        $this->requireRole(Status::ROLE_ADMIN);

        $settings = new SystemSetting();
        $current  = [
            SystemSetting::NEAR_EXPIRY_DAYS         => $settings->nearExpiryDays(),
            SystemSetting::PRESCRIPTION_VALID_HOURS => $settings->prescriptionValidHours(),
            SystemSetting::MIN_SHELF_LIFE_DAYS      => InventoryBatch::minShelfLifeDays(),
        ];

        $values  = [];
        $errors  = [];
        $changes = [];

        foreach (SystemSetting::RANGES as $key => $range) {
            $min = $range[0];
            $max = $range[1];
            $values[$key] = $this->text($key);
            $number = filter_var($values[$key], FILTER_VALIDATE_INT);

            if ($number === false || $number < $min || $number > $max) {
                $errors[$key] = 'Enter a whole number from ' . $min . ' to ' . $max . '.';
            } elseif ($number !== $current[$key]) {
                $changes[$key] = ['old' => $current[$key], 'new' => $number];
            }
        }

        if ($errors) {
            $this->showPage($values, $errors);
            return;
        }

        if (!$changes) {
            $this->flash('success', 'Nothing changed.');
            $this->redirect('/admin/settings');
        }

        try {
            $settings->saveChanges($changes, (int) Session::id());
            $this->flash('success', 'Settings saved.');
        } catch (Throwable $e) {
            error_log('Save settings failed: ' . $e->getMessage());
            $this->flash('error', 'The settings could not be saved. Nothing was changed.');
        }

        $this->redirect('/admin/settings');
    }

    /** $values = what to show in the boxes, $errors = message per key. */
    private function showPage(array $values, array $errors): void
    {
        $rows = [];
        foreach ((new SystemSetting())->all() as $row) {
            $rows[$row['setting_key']] = $row;
        }

        $this->render('settings/index', [
            'values'      => $values,
            'errors'      => $errors,
            'rows'        => $rows,
            'ranges'      => SystemSetting::RANGES,
            'page_title'  => 'Settings',
            'active_page' => 'settings',
            'page_css'    => 'settings.css',
        ]);
    }
}
