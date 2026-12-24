// Injected into the active tab via chrome.scripting.executeScript.
// Returns a best-effort guess at lead fields from the current page.
// No network calls happen here; this only reads the DOM.
function leadgenProScrapePage() {
  const clean = (s) => (s || '').toString().replace(/\s+/g, ' ').trim();
  const firstMatch = (re, text) => {
    const m = text.match(re);
    return m ? m[0] : '';
  };

  const result = {
    first_name: '', last_name: '', company_name: '', email: '', phone: '',
    job_title: '', website: location.href, linkedin_url: '',
    address: '', city: '', state: '', zip_code: '', notes: ''
  };

  // 1. JSON-LD structured data (Organization, LocalBusiness, Person)
  const ldBlocks = Array.from(document.querySelectorAll('script[type="application/ld+json"]'));
  for (const block of ldBlocks) {
    let data;
    try { data = JSON.parse(block.textContent); } catch (e) { continue; }
    const items = Array.isArray(data) ? data : (data['@graph'] || [data]);
    for (const item of items) {
      if (!item || typeof item !== 'object') continue;
      const type = (item['@type'] || '').toString();
      if (/Organization|LocalBusiness|Corporation|Store|Restaurant/i.test(type)) {
        result.company_name = result.company_name || clean(item.name);
        result.email = result.email || clean(item.email);
        result.phone = result.phone || clean(item.telephone);
        result.website = clean(item.url) || result.website;
        const addr = item.address;
        if (addr && typeof addr === 'object') {
          result.address = result.address || clean(addr.streetAddress);
          result.city = result.city || clean(addr.addressLocality);
          result.state = result.state || clean(addr.addressRegion);
          result.zip_code = result.zip_code || clean(addr.postalCode);
        }
      } else if (/Person/i.test(type)) {
        const name = clean(item.name);
        if (name && !result.first_name && !result.last_name) {
          const parts = name.split(' ');
          result.first_name = parts[0] || '';
          result.last_name = parts.slice(1).join(' ');
        }
        result.job_title = result.job_title || clean(item.jobTitle);
        result.email = result.email || clean(item.email);
        result.phone = result.phone || clean(item.telephone);
      }
    }
  }

  // 2. Meta tags
  const metaContent = (name) => {
    const el = document.querySelector(`meta[property="${name}"], meta[name="${name}"]`);
    return el ? clean(el.content) : '';
  };
  result.company_name = result.company_name || metaContent('og:site_name');

  // 3. mailto: / tel: links anywhere on the page
  if (!result.email) {
    const mailLink = document.querySelector('a[href^="mailto:"]');
    if (mailLink) result.email = clean(mailLink.href.replace(/^mailto:/i, '').split('?')[0]);
  }
  if (!result.phone) {
    const telLink = document.querySelector('a[href^="tel:"]');
    if (telLink) result.phone = clean(telLink.href.replace(/^tel:/i, ''));
  }

  // 4. Fall back to scanning visible text for an email / US-style phone number
  const bodyText = clean(document.body ? document.body.innerText : '').slice(0, 20000);
  if (!result.email) {
    result.email = firstMatch(/[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}/, bodyText);
  }
  if (!result.phone) {
    result.phone = firstMatch(/(\+?1[-.\s]?)?\(?\d{3}\)?[-.\s]?\d{3}[-.\s]?\d{4}/, bodyText);
  }

  // 5. LinkedIn profile/company link on the page
  const linkedinLink = document.querySelector('a[href*="linkedin.com/"]');
  if (linkedinLink) result.linkedin_url = linkedinLink.href;

  // 6. Company name fallback: site title / domain. Titles are often
  // "Contact - Acme Co" or "Home | Acme Co", so take the longest segment
  // rather than the first -- a generic page label like "Contact" is usually
  // shorter than the actual business name next to it.
  if (!result.company_name) {
    const titleParts = clean(document.title).split(/[|\-–:]/).map((p) => p.trim()).filter(Boolean);
    if (titleParts.length) {
      titleParts.sort((a, b) => b.length - a.length);
      result.company_name = titleParts[0];
    }
  }
  if (!result.company_name) {
    result.company_name = location.hostname.replace(/^www\./, '');
  }

  result.notes = `Captured from ${location.href} on ${new Date().toISOString()}`;
  return result;
}

// Toggles "pick an element" mode: the next click on the page sends the
// clicked element's text (or href, for links) back to the popup instead of
// following the link, then the mode turns itself off.
function leadgenProStartPicker() {
  if (window.__leadgenProPicking) return;
  window.__leadgenProPicking = true;

  const style = document.createElement('style');
  style.id = '__leadgenpro-picker-style';
  style.textContent = '.__leadgenpro-hover{outline:2px solid #2563eb !important; outline-offset:1px !important; cursor:crosshair !important;}';
  document.head.appendChild(style);

  let hovered = null;
  const onMove = (e) => {
    if (hovered) hovered.classList.remove('__leadgenpro-hover');
    hovered = e.target;
    hovered.classList.add('__leadgenpro-hover');
  };

  const cleanup = () => {
    window.__leadgenProPicking = false;
    document.removeEventListener('mousemove', onMove, true);
    document.removeEventListener('click', onClick, true);
    if (hovered) hovered.classList.remove('__leadgenpro-hover');
    const styleEl = document.getElementById('__leadgenpro-picker-style');
    if (styleEl) styleEl.remove();
  };

  const onClick = (e) => {
    e.preventDefault();
    e.stopPropagation();
    const el = e.target;
    let value = '';
    if (el.tagName === 'A' && el.href.startsWith('mailto:')) {
      value = el.href.replace(/^mailto:/i, '').split('?')[0];
    } else if (el.tagName === 'A' && el.href.startsWith('tel:')) {
      value = el.href.replace(/^tel:/i, '');
    } else if (el.tagName === 'IMG') {
      value = el.src;
    } else {
      value = (el.innerText || el.textContent || '').trim();
    }
    cleanup();
    chrome.runtime.sendMessage({ type: 'LEADGENPRO_PICKED_VALUE', value });
  };

  document.addEventListener('mousemove', onMove, true);
  document.addEventListener('click', onClick, true);
}
