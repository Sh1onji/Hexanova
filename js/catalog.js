/* Nation pages: load the package cards of this nation from the database (nation_packages.php).
   Inactive packages are never returned, prices and slots are always current. */
(function () {
  const script = document.currentScript;
  const endpoint = new URL('../nation_packages.php', script.src);     // js/catalog.js -> project root
  document.querySelectorAll('.pk-grid[data-nation]').forEach(async grid => {
    const url = new URL(endpoint);
    url.searchParams.set('nation', grid.dataset.nation);
    try {
      const res = await fetch(url, { headers: { Accept: 'text/html' } });
      if (!res.ok) throw new Error('HTTP ' + res.status);
      grid.innerHTML = await res.text();          // server-rendered, every value already HTML-escaped
    } catch (err) {
      grid.innerHTML = '<p class="pk-empty">Packages could not be loaded. Please refresh the page.</p>';
    }
  });
})();
