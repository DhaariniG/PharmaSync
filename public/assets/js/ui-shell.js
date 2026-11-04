/*
 * ui-shell.js - opens and closes the sidebar on small screens.
 * Same idea as delivery-partner.js, for any page that marks its parts with:
 *   data-ui-sidebar         the sidebar
 *   data-ui-sidebar-toggle  the hamburger button (partials/sidebar_toggle.php)
 *   data-ui-scrim           the dark layer behind the open sidebar
 * A page without these (a bill, a receipt) is left alone. The CSS decides what
 * "open" looks like (shared/components.css), and only at 768 px and below.
 */
function initUiShell() {
  const sidebar = document.querySelector('[data-ui-sidebar]');
  const toggle = document.querySelector('[data-ui-sidebar-toggle]');
  const scrim = document.querySelector('[data-ui-scrim]');
  if (!sidebar || !toggle || !scrim) return;

  function setOpen(isOpen) {
    sidebar.classList.toggle('is-open', isOpen);
    scrim.classList.toggle('is-open', isOpen);
    toggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
  }

  toggle.addEventListener('click', function () {
    setOpen(!sidebar.classList.contains('is-open'));
  });
  scrim.addEventListener('click', function () {
    setOpen(false);
  });

  // Choosing a link closes the sidebar, so it is not open on the next page.
  sidebar.querySelectorAll('a').forEach(function (link) {
    link.addEventListener('click', function () {
      setOpen(false);
    });
  });
}

/*
 * Delivery Partner and Customer keep the drawers they already had. Clicking
 * their scrim already closes the drawer, so a link click just does the same.
 */
function initOwnDrawerLinks() {
  const sidebar = document.querySelector('[data-ui-own-drawer]');
  const scrim = document.querySelector('[data-ui-own-scrim]');
  if (!sidebar || !scrim) return;

  sidebar.querySelectorAll('a').forEach(function (link) {
    link.addEventListener('click', function () {
      scrim.click();
    });
  });
}

document.addEventListener('DOMContentLoaded', initUiShell);
document.addEventListener('DOMContentLoaded', initOwnDrawerLinks);
