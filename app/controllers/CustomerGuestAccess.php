<?php
/**
 * CustomerGuestAccess - pages a visitor can use without logging in.
 *
 * Guests may BROWSE the shop: landing page, catalog, search, product pages
 * and alternates. Everything else needs a signed-in Customer: the cart,
 * "Notify me", checkout, prescriptions, orders, profile, notifications,
 * settings and the dashboard.
 *
 * Use it in a customer controller:
 *   use CustomerGuestAccess;
 *   ...
 *   $this->allowGuest();   // instead of $this->requireRole('Customer')
 */
trait CustomerGuestAccess
{
    /**
     * Let guests and customers through. A signed-in staff member (pharmacist,
     * admin, ...) is sent to their own dashboard instead of the shop.
     */
    protected function allowGuest(): void
    {
        if (Session::isLoggedIn() && Session::role() !== Status::ROLE_CUSTOMER) {
            $this->redirectToDashboard();
        }
    }

    protected function isGuest(): bool
    {
        return !Session::isLoggedIn();
    }

    /**
     * A guest pressed a button that needs an account (a POST form).
     * requireAuth() only remembers GET pages, so we remember $returnPath
     * ourselves; the login sends the customer there afterwards
     * (AuthenticationController reads redirect_after_login).
     */
    protected function sendGuestToLogin(string $returnPath, string $message): void
    {
        $_SESSION['redirect_after_login'] = parse_url(url($returnPath), PHP_URL_PATH);
        Session::flash('error', $message);
        $this->redirect('/' . AUTH_SLUG . '/login');
    }
}
