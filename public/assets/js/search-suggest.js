/*
 * search-suggest.js - medicine suggestions under the search box.
 *
 * Plain JavaScript, no library and no extra request to the server.
 * The PHP page already printed every Active medicine (id, name, generic
 * name) as JSON inside:
 *   <script type="application/json" id="medicineSuggestions">[...]</script>
 * and the search box looks like:
 *   <input data-suggest data-product-url=".../customer/product/">
 *   <ul class="ps-suggest" hidden></ul>        (right after the input)
 *
 * As the customer types we filter that list in the browser:
 *   - case-insensitive "contains" on the name or the generic name
 *   - at most 8 suggestions
 *   - click (or Enter on a highlighted one) opens the product page
 *   - Up / Down move the highlight, Escape closes the list
 *   - clicking anywhere else closes the list
 */
(function () {
  // The most suggestions we show at once.
  var MAX_SUGGESTIONS = 8;

  // Find the JSON block the page printed. No block = nothing to do.
  var dataElement = document.getElementById('medicineSuggestions');
  if (!dataElement) {
    return;
  }

  // Turn the JSON text into a JavaScript array of {medicine_id, name, generic_name}.
  var medicines = JSON.parse(dataElement.textContent);

  // Set up every search box on the page that asks for suggestions.
  var inputs = document.querySelectorAll('input[data-suggest]');
  inputs.forEach(function (input) {
    setUp(input);
  });

  function setUp(input) {
    // The <ul> right after the input holds the suggestions.
    var list = input.nextElementSibling;
    // Start of every product link, e.g. http://localhost/.../customer/product/
    var productUrl = input.getAttribute('data-product-url');
    // Which suggestion is highlighted by the arrow keys (-1 = none).
    var highlighted = -1;

    // Stop the browser's own "previous searches" box covering ours.
    input.setAttribute('autocomplete', 'off');

    // Every time the text changes, rebuild the list.
    input.addEventListener('input', function () {
      showMatches(input.value);
    });

    // Keyboard: Up, Down, Enter, Escape.
    input.addEventListener('keydown', function (event) {
      var items = list.querySelectorAll('li');

      // Nothing open: let the keys do their normal job.
      if (list.hidden || items.length === 0) {
        return;
      }

      if (event.key === 'ArrowDown') {
        // Move down one, and wrap from the last back to the first.
        event.preventDefault();
        highlighted = (highlighted + 1) % items.length;
        markHighlighted(items);
      } else if (event.key === 'ArrowUp') {
        // Move up one, and wrap from the first to the last.
        event.preventDefault();
        highlighted = (highlighted - 1 + items.length) % items.length;
        markHighlighted(items);
      } else if (event.key === 'Enter' && highlighted >= 0) {
        // Enter on a highlighted suggestion opens it instead of searching.
        event.preventDefault();
        window.location.href = items[highlighted].getAttribute('data-href');
      } else if (event.key === 'Escape') {
        // Escape just closes the list.
        closeList();
      }
    });

    // A click anywhere outside the box or the list closes the list.
    document.addEventListener('click', function (event) {
      if (event.target !== input && !list.contains(event.target)) {
        closeList();
      }
    });

    // Build the list for the typed text.
    function showMatches(text) {
      // Lower case, so "PARA" finds "Paracetamol".
      var term = text.trim().toLowerCase();

      // Empty the old list first.
      list.innerHTML = '';
      highlighted = -1;

      // Nothing typed: no list.
      if (term === '') {
        closeList();
        return;
      }

      // Keep medicines whose name or generic name CONTAINS the text.
      var matches = medicines.filter(function (medicine) {
        var name = medicine.name.toLowerCase();
        var generic = (medicine.generic_name || '').toLowerCase();
        return name.indexOf(term) !== -1 || generic.indexOf(term) !== -1;
      }).slice(0, MAX_SUGGESTIONS);   // and keep only the first 8

      // No match: no list (the normal search still works on Enter).
      if (matches.length === 0) {
        closeList();
        return;
      }

      // One <li> per match.
      matches.forEach(function (medicine) {
        var item = document.createElement('li');
        // textContent (not innerHTML) so a name can never inject HTML.
        item.textContent = medicine.name;
        // Show the generic name in brackets when it is different.
        if (medicine.generic_name && medicine.generic_name !== medicine.name) {
          var generic = document.createElement('span');
          generic.className = 'ps-suggest-generic';
          generic.textContent = ' (' + medicine.generic_name + ')';
          item.appendChild(generic);
        }
        // Where this suggestion leads: the product page.
        item.setAttribute('data-href', productUrl + medicine.medicine_id);
        // A click on it opens that page.
        item.addEventListener('click', function () {
          window.location.href = item.getAttribute('data-href');
        });
        list.appendChild(item);
      });

      // Show the list.
      list.hidden = false;
    }

    // Put the "active" class on the highlighted item only.
    function markHighlighted(items) {
      items.forEach(function (item, index) {
        item.classList.toggle('active', index === highlighted);
      });
    }

    // Hide the list and forget the highlight.
    function closeList() {
      list.hidden = true;
      highlighted = -1;
    }
  }
})();
