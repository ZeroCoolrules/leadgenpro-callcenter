# LeadGen Pro Capture (Chrome extension)

Scrapes contact/company details off whatever page you're on and saves them
as a lead in your LeadGen Pro account, over the existing API-key-protected
`api/leads.php` endpoint (same one `call-center` uses to sync leads).

## Load it for testing (unpacked)

1. Visit `chrome://extensions`, turn on **Developer mode**.
2. **Load unpacked** → select this `chrome-extension/` folder.
3. Click the extension icon → **Settings**, and set:
   - **LeadGen Pro URL**: your install's base URL (e.g.
     `https://your-leadgenpro-install.example.com`), no trailing slash.
   - **API key**: in LeadGen Pro, click **API Key** in the top nav and copy
     it (added in this same change — it wasn't surfaced in the UI before).
4. Click **Test connection** to confirm the key works, then **Save**.
5. Open any webpage, click the extension icon. It auto-scrapes the page
   (JSON-LD structured data, `mailto:`/`tel:` links, meta tags, visible
   text) into the form. Edit any field, use **Pick** to click an element on
   the page and drop its text into a field, then **Save to LeadGen Pro**.
6. Right-click selected text on any page → **Add selection to LeadGen Pro
   notes** to capture a snippet without leaving the page.

New leads are created with `source = web_scraper`, which LeadGen Pro
already tracks and labels "Business Finder" in the Leads view.

## How scraping works (`scraper.js`)

Auto-scrape checks, in order: JSON-LD `Organization`/`Person` blocks, page
meta tags, `mailto:`/`tel:` links, then a regex fallback over visible text
for an email/phone if nothing else matched. It's a starting point, not a
guarantee — many sites split contact info across a separate "Contact" or
"Team" page, so the extension always shows an editable preview rather than
saving automatically, and the **Pick** tool lets you grab a value by hand
when auto-scrape misses it.

## Before submitting to the Chrome Web Store

- [ ] Replace the placeholder icons in `icons/` with final artwork.
- [ ] Write a store listing description, screenshots, and a short demo
      (the auto-scrape + Pick flow above is the best thing to show).
- [ ] Decide on a single production LeadGen Pro URL to default `options.html`
      to, or leave it blank so each install points at their own server.
- [ ] Add a privacy policy URL — required by the Chrome Web Store for any
      extension that reads page content and sends data off-device. State
      plainly that scraped page content and the entered API key are sent
      only to the LeadGen Pro URL the user configures, not to any other
      server.
- [ ] `host_permissions: ["<all_urls>"]` is broad; the review team may ask
      why. The justification: LeadGen Pro is self-hosted, so the extension
      can't know your API's domain in advance, and it needs to read the
      content of whatever page you're capturing a lead from.
