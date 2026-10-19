// PharmaSync - Customer module JavaScript (plain JavaScript, no libraries).
// Search suggestions live in search-suggest.js.

document.addEventListener('DOMContentLoaded', function () {
  // Flash messages fade out after 4 seconds.
  document.querySelectorAll('.note[data-autohide]').forEach(function (el) {
    setTimeout(function () {
      el.classList.remove('show');
      el.classList.add('hidden');
    }, 4000);
  });

  // Quantity stepper on the product page: the - and + buttons change the
  // number box, never below its min or above its max (the stock).
  // The server checks the quantity again anyway.
  document.querySelectorAll('[data-qty-stepper]').forEach(function (stepper) {
    var input = stepper.querySelector('input[type="number"]');
    var minus = stepper.querySelector('[data-qty-minus]');
    var plus = stepper.querySelector('[data-qty-plus]');
    if (!input) return;

    function clamp(val) {
      var min = parseInt(input.min || '1', 10);
      var max = parseInt(input.max || '99', 10);
      return Math.max(min, Math.min(max, val));
    }

    if (minus) minus.addEventListener('click', function () {
      input.value = clamp((parseInt(input.value, 10) || 1) - 1);
    });
    if (plus) plus.addEventListener('click', function () {
      input.value = clamp((parseInt(input.value, 10) || 1) + 1);
    });
  });

  // Account menu in the header: click to open, click anywhere else to close.
  document.querySelectorAll('[data-menu-toggle]').forEach(function (btn) {
    btn.addEventListener('click', function (e) {
      e.preventDefault();
      e.stopPropagation();
      btn.closest('.ps-menu').classList.toggle('open');
    });
  });
  document.addEventListener('click', function () {
    document.querySelectorAll('.ps-menu.open').forEach(function (m) { m.classList.remove('open'); });
  });

  // The little x on a flash message removes it.
  document.querySelectorAll('[data-dismiss-alert]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var alert = btn.closest('.note');
      if (alert) alert.remove();
    });
  });
});
