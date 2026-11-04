/*
 * medicine-picker.js - a searchable medicine dropdown for the Pharmacist.
 * Follows the same idea as search-suggest.js.
 *
 * Plain JavaScript, no library and no extra request to the server.
 * The PHP page already printed the medicines as JSON inside:
 *   <script type="application/json" id="medicinePickerData">[...]</script>
 * and the field looks like:
 *   <div class="rx-picker">
 *     <input type="text" data-medicine-picker>   what the pharmacist sees
 *     <input type="hidden" name="medicine_id">   what the server receives
 *     <ul class="rx-picker-list" hidden></ul>
 *     <p class="rx-picker-error" hidden></p>
 *   </div>
 *
 *   - clicking or focusing the empty field shows every medicine
 *   - typing narrows the list; every typed word must match the name
 *     (which holds the strength) or the generic name, so "amox 500" works
 *   - a click, or Enter on the highlighted row, fills both fields
 *   - Up / Down move the highlight, Escape closes the list
 *   - changing the text empties the hidden id, so typed text alone is never
 *     sent as a choice (the server refuses a missing id as well)
 */
(function () {
  // Find the JSON block the page printed. No block = nothing to do.
  var dataElement = document.getElementById('medicinePickerData');
  if (!dataElement) {
    return;
  }

  // Turn the JSON text into a JavaScript array of medicines.
  var medicines = JSON.parse(dataElement.textContent);

  var inputs = document.querySelectorAll('input[data-medicine-picker]');
  inputs.forEach(function (input) {
    setUp(input);
  });

  function setUp(input) {
    var hidden = input.parentNode.querySelector('input[type="hidden"]');
    var list = input.parentNode.querySelector('.rx-picker-list');
    var error = input.parentNode.querySelector('.rx-picker-error');
    // Which row is highlighted by the arrow keys (-1 = none).
    var highlighted = -1;

    // Stop the browser's own "previous entries" box covering ours.
    input.setAttribute('autocomplete', 'off');

    // Show the list when the pharmacist enters the field.
    input.addEventListener('focus', function () {
      showMatches(input.value);
    });
    input.addEventListener('click', function () {
      showMatches(input.value);
    });

    // The text changed, so an earlier choice no longer counts.
    input.addEventListener('input', function () {
      hidden.value = '';
      error.hidden = true;
      showMatches(input.value);
    });

    // Keyboard: Up, Down, Enter, Escape.
    input.addEventListener('keydown', function (event) {
      var items = list.querySelectorAll('li');

      if (event.key === 'Escape') {
        closeList();
        return;
      }
      if (event.key === 'Enter') {
        // Enter must never send the form from this field by accident.
        event.preventDefault();
        if (!list.hidden && highlighted >= 0) {
          items[highlighted].click();
        }
        return;
      }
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
      }
    });

    // A click anywhere outside the field or the list closes the list.
    document.addEventListener('click', function (event) {
      if (event.target !== input && !list.contains(event.target)) {
        closeList();
      }
    });

    // Tell the pharmacist straight away if nothing was chosen from the list.
    input.form.addEventListener('submit', function (event) {
      if (hidden.value === '') {
        event.preventDefault();
        error.textContent = 'Choose a medicine from the list.';
        error.hidden = false;
        input.focus();
      }
    });

    // Build the list for the typed text. Empty text shows every medicine.
    function showMatches(text) {
      var words = text.trim().toLowerCase().split(/\s+/).filter(function (word) {
        return word !== '';
      });

      list.innerHTML = '';
      highlighted = -1;

      var matches = medicines.filter(function (medicine) {
        var searchable = (medicine.name + ' ' + (medicine.generic_name || '')).toLowerCase();
        return words.every(function (word) {
          return searchable.indexOf(word) !== -1;
        });
      });

      if (matches.length === 0) {
        var empty = document.createElement('li');
        empty.className = 'rx-picker-empty';
        empty.textContent = 'No medicine matches.';
        list.appendChild(empty);
        // This row cannot be chosen, so the arrow keys must not reach it.
        list.hidden = false;
        return;
      }

      matches.forEach(function (medicine) {
        list.appendChild(buildRow(medicine));
      });
      list.hidden = false;
    }

    // One row: the name (with its strength), then Rx or OTC and the stock.
    function buildRow(medicine) {
      var row = document.createElement('li');

      // textContent (not innerHTML) so a name can never inject HTML.
      var name = document.createElement('span');
      name.className = 'rx-picker-name';
      name.textContent = medicine.name;
      row.appendChild(name);

      var details = document.createElement('span');
      details.className = 'rx-picker-details';
      details.textContent = (Number(medicine.requires_prescription) === 1 ? 'Rx' : 'OTC')
        + ' · stock ' + medicine.stock;
      row.appendChild(details);

      row.addEventListener('click', function () {
        input.value = medicine.name;
        hidden.value = medicine.medicine_id;
        error.hidden = true;
        closeList();
      });
      return row;
    }

    // Put the "active" class on the highlighted row only.
    function markHighlighted(items) {
      items.forEach(function (item, index) {
        item.classList.toggle('active', index === highlighted);
      });
      if (highlighted >= 0 && items[highlighted].classList.contains('rx-picker-empty')) {
        highlighted = -1;
      } else if (highlighted >= 0) {
        items[highlighted].scrollIntoView({ block: 'nearest' });
      }
    }

    function closeList() {
      list.hidden = true;
      highlighted = -1;
    }
  }
})();
