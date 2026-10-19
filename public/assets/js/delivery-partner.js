/**
 * Delivery Partner pages: open and close the sidebar on small screens.
 * Everything else on these pages is plain HTML forms and links; all data
 * comes from the server.
 */
function initSidebarToggle() {
  const sidebar = document.getElementById('sidebar');
  const scrim = document.getElementById('sidebarScrim');
  const toggle = document.getElementById('menuToggle');
  if (!sidebar || !scrim || !toggle) return;

  const openSidebar = () => { sidebar.classList.add('open'); scrim.classList.add('show'); };
  const closeSidebar = () => { sidebar.classList.remove('open'); scrim.classList.remove('show'); };

  toggle.addEventListener('click', () => {
    if (sidebar.classList.contains('open')) {
      closeSidebar();
    } else {
      openSidebar();
    }
  });
  scrim.addEventListener('click', closeSidebar);
}

document.addEventListener('DOMContentLoaded', initSidebarToggle);
