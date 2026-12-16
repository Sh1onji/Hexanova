/* Live countdown: <span data-countdown="2027-01-15T00:00:00"></span> */
(function () {
  const els = document.querySelectorAll('[data-countdown]');
  if (!els.length) return;
  function tick() {
    const now = Date.now();
    els.forEach(el => {
      const ms = new Date(el.dataset.countdown).getTime() - now;
      if (isNaN(ms)) return;
      if (ms <= 0) { el.textContent = el.dataset.expired || 'Departed'; return; }
      const d = Math.floor(ms / 864e5), h = Math.floor(ms % 864e5 / 36e5), m = Math.floor(ms % 36e5 / 6e4);
      el.textContent = `${d}d ${h}h ${m}m`;
    });
  }
  tick(); setInterval(tick, 30000);
})();
