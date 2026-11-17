// New order form (M1): filter the catalog as the nurse types, add/update/remove lines,
// live stock warning, and disable Submit after the first click. The server re-checks everything.
(function () {
  'use strict';

  const form = document.getElementById('new-order');
  if (!form) return;

  const search = document.getElementById('search');
  const catalogItems = Array.from(form.querySelectorAll('.catalog__item'));
  const catalogEmpty = document.getElementById('catalog-empty');
  const lines = document.getElementById('order-lines');
  const orderEmpty = document.getElementById('order-empty');
  const template = document.getElementById('order-line-template');
  const submit = document.getElementById('submit-order');

  // Same wording as PharmaFlow\Service\OrderRules::stockWarning().
  function stockWarning(quantity, stock) {
    if (!/^[1-9][0-9]{0,3}$/.test(quantity) || Number(quantity) <= stock) return '';
    return stock === 0
      ? 'Pharmacy has none in stock now; this item may stay pending'
      : 'Pharmacy has ' + stock + ' in stock now; the rest may stay pending';
  }

  function updateWarning(line) {
    const input = line.querySelector('input[type="number"]');
    const warning = line.querySelector('.order-line__warning');
    const text = stockWarning(input.value.trim(), Number(line.dataset.stock));
    warning.textContent = text;
    warning.hidden = text === '';
  }

  function updateEmpty() {
    orderEmpty.hidden = lines.children.length > 0;
  }

  function findLine(id) {
    return Array.from(lines.children).find((line) => line.dataset.medicationId === id) || null;
  }

  function createLine(item) {
    const line = template.content.firstElementChild.cloneNode(true);
    const id = item.dataset.id;
    const name = item.dataset.name;
    const badge = item.querySelector('.badge');
    line.dataset.medicationId = id;
    line.dataset.stock = item.dataset.stock;
    line.querySelector('.order-line__name').textContent = name;
    line.querySelector('.badge').className = badge.className;
    line.querySelector('.badge').textContent = badge.textContent;
    line.querySelector('.order-line__stock').textContent = item.dataset.stock + ' in pharmacy stock';
    const input = line.querySelector('input');
    input.id = 'item-' + id;
    input.name = 'items[' + id + ']';
    line.querySelector('label').htmlFor = input.id;
    const warning = line.querySelector('.order-line__warning');
    warning.id = 'item-' + id + '-warning';
    input.setAttribute('aria-describedby', warning.id);
    line.querySelector('.order-line__remove').setAttribute('aria-label', 'Remove ' + name);
    lines.appendChild(line);
    return line;
  }

  search.addEventListener('input', () => {
    const query = search.value.trim().toLowerCase();
    let visible = 0;
    catalogItems.forEach((item) => {
      const match = item.dataset.search.includes(query);
      item.hidden = !match;
      if (match) visible++;
    });
    catalogEmpty.hidden = visible > 0;
  });

  form.addEventListener('click', (event) => {
    const addButton = event.target.closest('.catalog__add-button');
    if (addButton) {
      const item = addButton.closest('.catalog__item');
      const quantity = item.querySelector('input').value.trim();
      // Adding a medication again updates the quantity of its existing line.
      const line = findLine(item.dataset.id) || createLine(item);
      line.querySelector('input').value = quantity;
      updateWarning(line);
      updateEmpty();
      return;
    }
    const removeButton = event.target.closest('.order-line__remove');
    if (removeButton) {
      removeButton.closest('.order-line').remove();
      updateEmpty();
      search.focus();
    }
  });

  lines.addEventListener('input', (event) => {
    const line = event.target.closest('.order-line');
    if (line) updateWarning(line);
  });

  form.addEventListener('submit', () => {
    // Reduce double submits; the server also redirects after the POST (M1).
    submit.disabled = true;
  });
})();
