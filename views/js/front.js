/**
 * Mappa Google caricata solo al clic: prima del clic nessuna richiesta a Google.
 */
document.addEventListener('click', (event) => {
  const button = event.target.closest('[data-jpz-store-map-button]');
  if (!button) {
    return;
  }

  const container = button.closest('[data-jpz-store-map]');
  const src = container ? container.getAttribute('data-jpz-store-map') : '';
  if (!src || !src.startsWith('https://www.google.com/maps')) {
    return;
  }

  const iframe = document.createElement('iframe');
  iframe.src = src;
  iframe.loading = 'lazy';
  iframe.referrerPolicy = 'no-referrer-when-downgrade';
  iframe.title = button.textContent.trim();
  iframe.allowFullscreen = true;

  container.classList.add('is-loaded');
  container.replaceChildren(iframe);
});
