// Auto-refresh for lists (NF1, ADR-006). Every element with data-poll re-fetches the current page
// with ?fragment=1 every 4 s. The server sends the list HTML and its version in X-Fragment-Version;
// the DOM is replaced only when the version changed, and keyboard focus goes back to the same element.
// Paused while the tab is hidden. HTTP 401 (session over) -> the login page.
// data-poll-url (optional) polls another URL instead of the current page, e.g. the pharmacy order's
// status banner with the version the page was built from (M3).
(function () {
  'use strict';

  const INTERVAL_MS = 4000;

  function fragmentUrl(region) {
    const url = new URL(region.dataset.pollUrl || window.location.href, window.location.href);
    url.searchParams.set('fragment', '1');
    return url;
  }

  function start(region) {
    let busy = false;

    async function refresh() {
      if (busy || document.hidden) return;
      busy = true;
      try {
        const response = await fetch(fragmentUrl(region), { credentials: 'same-origin', cache: 'no-store' });
        if (response.status === 401) {
          window.location.assign(region.dataset.pollLogin);
          return;
        }
        const version = response.headers.get('X-Fragment-Version');
        if (!response.ok || !version || version === region.dataset.version) return;

        const html = await response.text();
        const active = document.activeElement;
        const focusedId = active && region.contains(active) ? active.id : '';
        region.innerHTML = html;
        region.dataset.version = version;
        if (focusedId) {
          const again = document.getElementById(focusedId);
          if (again) again.focus();
        }
      } catch (error) {
        // Network hiccup: keep the current list and try again on the next tick.
      } finally {
        busy = false;
      }
    }

    window.setInterval(refresh, INTERVAL_MS);
    document.addEventListener('visibilitychange', function () {
      if (!document.hidden) refresh();
    });
  }

  document.querySelectorAll('[data-poll]').forEach(start);
})();
