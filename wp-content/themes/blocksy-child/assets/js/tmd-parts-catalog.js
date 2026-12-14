(function () {
  'use strict';

  function conservativeNow(client, server, elapsed) {
    return Number.isFinite(server) && server > 0 && Number.isFinite(elapsed)
      ? Math.max(client, server + Math.max(0, elapsed)) : client;
  }

  // Expire what was rendered; never request the upstream source from the browser.
  function applyExpiry(content, status, now, restored = false) {
    const until = Number(content.dataset.partsExpiresAt);
    function expire() {
      content.hidden = true;
      status.hidden = false;
      return null;
    }
    if (content.hidden || restored || !Number.isFinite(until) || now >= until) return expire();
    let next = until;
    for (const badge of content.querySelectorAll('[data-parts-promotion-until]')) {
      const deadline = Number(badge.dataset.partsPromotionUntil);
      if (!Number.isFinite(deadline) || now >= deadline) {
        badge.hidden = true;
        if (content.dataset.partsPromoOnly === '1') return expire();
      } else {
        next = Math.min(next, deadline);
      }
    }
    return next;
  }

  if (typeof module !== 'undefined' && module.exports) module.exports = { applyExpiry, conservativeNow };
  if (typeof document === 'undefined') return;

  const content = document.querySelector('[data-parts-content]');
  const status = document.querySelector('[data-parts-expired]');
  if (!content || !status) return;
  let timer;
  const server = Number(content.dataset.partsServerNow);
  const clock = () => conservativeNow(Date.now(), server, performance.now());
  function refresh(restored = false) {
    clearTimeout(timer);
    const deadline = applyExpiry(content, status, clock(), restored);
    if (deadline !== null) timer = setTimeout(refresh, Math.max(0, deadline - clock()));
  }
  window.addEventListener('pageshow', event => refresh(event.persisted === true));
  document.addEventListener('visibilitychange', () => refresh());
  refresh();
})();
