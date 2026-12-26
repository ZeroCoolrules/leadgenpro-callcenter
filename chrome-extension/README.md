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

## Tested against a running LeadGen Pro

Loaded unpacked in Chromium (Playwright + the real service worker/content
scripts, not mocked) against a local LeadGen Pro instance: registered a user,
opened a real HTML page with JSON-LD + mailto/tel contact info, ran the real
`scraper.js` via `chrome.scripting.executeScript`, saved through the real
`background.js` → `api/leads.php` call, and confirmed the lead landed in the
database with `source = web_scraper`. Also drove the "Pick on page" element
picker end-to-end (click an element, its text lands in the armed field), and
the **Test connection** button in `options.html` against the live API.

Found and fixed along the way:
- **Registration was broken for everyone**, not just the extension:
  `generateApiKey()` (`api/auth.php`) returns a 68-character key, but
  `users.api_key` was `VARCHAR(64)`, so every signup threw a 500. Widened the
  column to `VARCHAR(80)` in `database.sql` and added an idempotent
  `ALTER TABLE` in `docker/init-db.php` so already-deployed databases get
  repaired on their next container start too.
- `scraper.js`'s title-based company-name fallback took the *first* segment
  of titles like "Contact - Acme Co", picking "Contact" instead of the
  business name. Now takes the longest segment instead.

Not tested: a real Chrome Web Store submission, and saving against an actual
production/Render-hosted LeadGen Pro (only a local instance was available
here).

## Store assets (`store-assets/`)

- `screenshot_1_popup_1280x800.png` — listing screenshot of the popup with a
  scraped/edited lead ready to save.
- `store_promo_small_440x280.png` — the required 440x280 small promo tile.

Full listing copy (name, summary, description, permission justifications,
single-purpose statement) and a privacy-policy draft to publish before
submitting are in [this doc](https://claude.ai/artifact/VfKPTkQKAREarbGK8XLtWY).

## Still before submitting to the Chrome Web Store

- [ ] Publish the privacy policy draft from the doc above somewhere public,
      and put that URL in the listing's privacy policy field.
- [ ] Take the two additional suggested screenshots (Settings page, a saved
      lead in LeadGen Pro's Leads view).
- [ ] Decide on a single production LeadGen Pro URL to default `options.html`
      to, or leave it blank so each install points at their own server.
- [ ] A real submission and store review are still outstanding — this repo
      change only gets the extension and its listing materials ready.
