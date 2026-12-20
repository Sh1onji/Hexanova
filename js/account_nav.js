(function () {
  const target = document.getElementById('account-nav');
  if (!target) return;

  fetch('session_status.php', { credentials: 'same-origin', cache: 'no-store' })
    .then(response => {
      if (!response.ok) throw new Error('Account status unavailable');
      return response.json();
    })
    .then(status => {
      target.textContent = '';
      const link = document.createElement('a');
      if (status.logged_in) {
        link.href = status.dashboard_url;
        link.textContent = status.name;
      } else {
        link.href = 'login.php';
        link.textContent = 'Log in';
      }
      target.append(link);
    })
    .catch(() => {
      target.textContent = '';
      const link = document.createElement('a');
      link.href = 'login.php';
      link.textContent = 'Log in';
      target.append(link);
    });
})();
