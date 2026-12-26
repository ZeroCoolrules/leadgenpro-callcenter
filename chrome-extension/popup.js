const FIELDS = ['first_name', 'last_name', 'company_name', 'job_title', 'email', 'phone',
  'website', 'linkedin_url', 'address', 'city', 'state', 'zip_code'];

const form = document.getElementById('lead-form');
const banner = document.getElementById('banner');
const saveBtn = document.getElementById('save');
const pickHint = document.getElementById('pick-mode-hint');
let armedField = null;

function showBanner(text, kind) {
  banner.textContent = text;
  banner.className = `banner ${kind || ''}`.trim();
  banner.classList.remove('hidden');
}
function hideBanner() {
  banner.classList.add('hidden');
}

function fillForm(data) {
  for (const key of FIELDS) {
    if (data[key] !== undefined) form.elements[key].value = data[key];
  }
  if (data.notes) form.elements['notes'].value = data.notes;
}

async function getActiveTab() {
  const [tab] = await chrome.tabs.query({ active: true, currentWindow: true });
  return tab;
}

async function scanPage() {
  const tab = await getActiveTab();
  if (!tab || !tab.id || !/^https?:/.test(tab.url || '')) {
    showBanner('Open a regular webpage (http/https) to scrape it.', 'error');
    return;
  }
  try {
    const [{ result }] = await chrome.scripting.executeScript({
      target: { tabId: tab.id },
      files: ['scraper.js']
    }).then(() => chrome.scripting.executeScript({
      target: { tabId: tab.id },
      func: () => leadgenProScrapePage()
    }));
    fillForm(result);
    hideBanner();
  } catch (err) {
    showBanner(`Could not scan this page: ${err.message}`, 'error');
  }
}

async function applyPendingSelection() {
  const { pendingSelection, pendingSelectionUrl } = await chrome.storage.session.get(['pendingSelection', 'pendingSelectionUrl']);
  if (!pendingSelection) return;
  const notesEl = form.elements['notes'];
  notesEl.value = notesEl.value ? `${notesEl.value}\n${pendingSelection}` : pendingSelection;
  if (pendingSelectionUrl) form.elements['website'].value = form.elements['website'].value || pendingSelectionUrl;
  await chrome.storage.session.remove(['pendingSelection', 'pendingSelectionUrl']);
  showBanner('Added your page selection to the notes below.', 'success');
}

function armPicker(fieldName) {
  document.querySelectorAll('button.pick').forEach((b) => b.classList.remove('active'));
  if (armedField === fieldName) {
    armedField = null;
    pickHint.classList.add('hidden');
    return;
  }
  armedField = fieldName;
  document.querySelector(`button.pick[data-field="${fieldName}"]`).classList.add('active');
  pickHint.classList.remove('hidden');
  getActiveTab().then((tab) => {
    chrome.scripting.executeScript({ target: { tabId: tab.id }, files: ['scraper.js'] })
      .then(() => chrome.scripting.executeScript({ target: { tabId: tab.id }, func: () => leadgenProStartPicker() }));
  });
}

chrome.runtime.onMessage.addListener((message) => {
  if (message.type === 'LEADGENPRO_PICKED_VALUE' && armedField) {
    form.elements[armedField].value = message.value;
    document.querySelector(`button.pick[data-field="${armedField}"]`).classList.remove('active');
    armedField = null;
    pickHint.classList.add('hidden');
  }
});

document.querySelectorAll('button.pick').forEach((btn) => {
  btn.addEventListener('click', () => armPicker(btn.dataset.field));
});

pickHint.addEventListener('click', () => {
  if (armedField) armPicker(armedField); // toggles off
});

document.getElementById('rescan').addEventListener('click', scanPage);

document.getElementById('open-options').addEventListener('click', (e) => {
  e.preventDefault();
  chrome.runtime.openOptionsPage();
});

form.addEventListener('submit', async (e) => {
  e.preventDefault();
  const lead = {};
  for (const key of FIELDS) lead[key] = form.elements[key].value.trim();
  lead.quality = form.elements['quality'].value;
  lead.notes = form.elements['notes'].value.trim();
  lead.source_details = (await getActiveTab()).url || '';

  if (!lead.first_name && !lead.last_name && !lead.company_name) {
    showBanner('Add a name or a company before saving.', 'error');
    return;
  }

  saveBtn.disabled = true;
  saveBtn.textContent = 'Saving…';
  const response = await chrome.runtime.sendMessage({ type: 'LEADGENPRO_SAVE_LEAD', lead });
  saveBtn.disabled = false;
  saveBtn.textContent = 'Save to LeadGen Pro';

  if (response && response.success) {
    showBanner(response.data && response.data.duplicate ? 'Already saved as a lead.' : 'Saved to LeadGen Pro.', 'success');
  } else {
    showBanner((response && response.error) || 'Could not save this lead.', 'error');
  }
});

(async function init() {
  const { apiBaseUrl, apiKey } = await chrome.storage.sync.get(['apiBaseUrl', 'apiKey']);
  if (!apiBaseUrl || !apiKey) {
    showBanner('Set your LeadGen Pro URL and API key in Settings before saving leads.');
  }
  await scanPage();
  await applyPendingSelection();
})();
