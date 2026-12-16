// New order form (M1): filter the catalog as the nurse types, add/update/remove lines,
// live stock warning, and disable Submit after the first click. The server re-checks everything.
// Every Add/Remove is confirmed: a polite live region, "N in your order" on the catalog item, and on
// narrow screens a sticky "Your order (N)" link, because the order is far below the catalog (UX review #3).
// F1 (ADR-019): lines of medications that need an infusion pump show the ward's pumps, from data-equipment-*
// on the form (rendered by the server, which asked MedAsset once); the message is also announced.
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
  const status = document.getElementById('order-status');
  const jump = document.getElementById('order-jump');
  const jumpText = document.getElementById('order-jump-text');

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

  function countText() {
    const n = lines.children.length;
    if (n === 0) return 'No medications in your order.';
    return n === 1 ? '1 medication in your order.' : n + ' medications in your order.';
  }

  // Cleared first so the same message twice in a row is announced again.
  function announce(text) {
    status.textContent = '';
    window.requestAnimationFrame(() => { status.textContent = text; });
  }

  // "N in your order" on each catalog item that has a line.
  function syncCatalog() {
    catalogItems.forEach((item) => {
      const line = findLine(item.dataset.id);
      const inOrder = item.querySelector('.catalog__in-order');
      inOrder.textContent = line ? line.querySelector('input').value.trim() + ' in your order' : '';
      inOrder.hidden = !line;
    });
  }

  function updateEmpty() {
    orderEmpty.hidden = lines.children.length > 0;
    jump.hidden = lines.children.length === 0;
    jumpText.textContent = 'Your order (' + lines.children.length + ')';   // one text node: a clean accessible name
    syncCatalog();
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
    if (item.dataset.equipment) {
      const equipment = line.querySelector('.equipment-status');
      equipment.id = 'item-' + id + '-equipment';
      equipment.textContent = form.dataset.equipmentMessage;
      equipment.classList.add('equipment-status--' + form.dataset.equipmentState);
      equipment.hidden = false;
      input.setAttribute('aria-describedby', warning.id + ' ' + equipment.id);
    }
    lines.appendChild(line);
    return line;
  }

  // S7: the catalog in pages over the loaded list. The search filters every active medication; the pages
  // apply to the results; typing goes back to page 1. Previous/Next use aria-disabled (not disabled) at the
  // ends, so focus stays on the button. Without JavaScript the pager stays hidden and the whole list shows.
  const pageSize = Number(document.getElementById('catalog-list').dataset.pageSize) || 10;
  const pagerNav = form.querySelector('.catalog-pager');
  const pagerSummary = document.getElementById('catalog-summary');
  const position = document.getElementById('catalog-position');
  const [previousButton, nextButton] = pagerNav.querySelectorAll('button');
  let page = 1;

  function renderCatalog() {
    const query = search.value.trim().toLowerCase();
    const matching = catalogItems.filter((item) => item.dataset.search.includes(query));
    const pages = Math.max(1, Math.ceil(matching.length / pageSize));
    page = Math.min(Math.max(1, page), pages);
    const first = (page - 1) * pageSize;
    catalogItems.forEach((item) => { item.hidden = true; });
    matching.slice(first, first + pageSize).forEach((item) => { item.hidden = false; });
    catalogEmpty.hidden = matching.length > 0;
    pagerNav.hidden = pagerSummary.hidden = matching.length === 0;
    const text = 'Showing ' + (first + 1) + '–' + Math.min(first + pageSize, matching.length) + ' of ' + matching.length;
    if (matching.length > 0 && pagerSummary.textContent !== text) pagerSummary.textContent = text;   // announced politely
    position.textContent = 'Page ' + page + ' of ' + pages;
    previousButton.setAttribute('aria-disabled', String(page === 1));
    nextButton.setAttribute('aria-disabled', String(page === pages));
  }

  search.addEventListener('input', () => {
    page = 1;
    renderCatalog();
  });
  pagerNav.addEventListener('click', (event) => {
    const button = event.target.closest('button');
    if (!button || button.getAttribute('aria-disabled') === 'true') return;
    page += Number(button.dataset.step);
    renderCatalog();
  });
  renderCatalog();

  form.addEventListener('click', (event) => {
    const addButton = event.target.closest('.catalog__add-button');
    if (addButton) {
      const item = addButton.closest('.catalog__item');
      const quantity = item.querySelector('input').value.trim();
      // Adding a medication again updates the quantity of its existing line.
      const existing = findLine(item.dataset.id);
      const line = existing || createLine(item);
      line.querySelector('input').value = quantity;
      updateWarning(line);
      updateEmpty();
      const name = item.dataset.name;
      const equipment = item.dataset.equipment ? ' ' + form.dataset.equipmentMessage + '.' : '';
      announce((existing ? 'Updated ' + name + ' to ' + quantity : 'Added ' + name + ' × ' + quantity) + '.' + equipment + ' ' + countText());
      return;
    }
    const removeButton = event.target.closest('.order-line__remove');
    if (removeButton) {
      const line = removeButton.closest('.order-line');
      const name = line.querySelector('.order-line__name').textContent;
      line.remove();
      updateEmpty();
      announce('Removed ' + name + '. ' + countText());
      search.focus();
    }
  });

  lines.addEventListener('input', (event) => {
    const line = event.target.closest('.order-line');
    if (line) {
      updateWarning(line);
      syncCatalog();
    }
  });

  updateEmpty();   // lines kept after a server-side error

  form.addEventListener('submit', () => {
    // Reduce double submits; the server also redirects after the POST (M1).
    submit.disabled = true;
  });
})();
