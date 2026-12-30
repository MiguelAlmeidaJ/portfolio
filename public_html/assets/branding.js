'use strict';
(() => {
  const script = document.currentScript;
  if (!script?.src) return;
  const endpoint = new URL('../api/branding.php', script.src);
  function assetURL(asset, version = '') {
    const url = new URL(endpoint.href);
    url.searchParams.set('asset', asset);
    if (/^[a-f0-9]{24}$/.test(version)) url.searchParams.set('v', version);
    return url.href;
  }
  async function loadBranding() {
    try {
      const response = await fetch(assetURL('manifest'), {headers:{Accept:'application/json'},credentials:'same-origin',cache:'no-store'});
      if (!response.ok) return;
      const data = await response.json();
      if (data.ok !== true) return;
      const favicon = document.querySelector('link[data-brand-favicon]');
      if (favicon && data.favicon && /^[a-f0-9]{24}$/.test(data.favicon.version)) {
        favicon.href = assetURL('favicon', data.favicon.version);
      }
      if (!data.logo || !/^[a-f0-9]{24}$/.test(data.logo.version)) return;
      document.querySelectorAll('[data-brand-logo]').forEach(brand => {
        const image = document.createElement('img');
        image.className = 'brand-logo';
        image.alt = 'Miguel Almeida';
        image.decoding = 'async';
        image.addEventListener('load', () => { brand.replaceChildren(image); }, {once:true});
        image.src = assetURL('logo', data.logo.version);
      });
    } catch {
      // Preserve the original visual identity if the server is temporarily unavailable.
    }
  }
  loadBranding();
})();
