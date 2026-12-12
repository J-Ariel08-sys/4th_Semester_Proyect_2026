(() => {
  let theme;
  try { theme = localStorage.getItem('siclin-theme'); } catch {}
  const resolved = ['light', 'dark'].includes(theme)
    ? theme
    : (window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
  document.documentElement.dataset.theme = resolved;
  const syncBody = () => {
    if (!document.body) return;
    document.body.classList.toggle('dark-mode', resolved === 'dark');
  };
  if (document.body) syncBody();
  else document.addEventListener('DOMContentLoaded', syncBody, { once: true });
})();
