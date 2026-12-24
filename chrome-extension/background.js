// Service worker: owns the API key and talks to LeadGen Pro. The popup and
// content scripts never fetch directly, so the key lives in one place.

async function getSettings() {
  const { apiBaseUrl, apiKey } = await chrome.storage.sync.get(['apiBaseUrl', 'apiKey']);
  return { apiBaseUrl: (apiBaseUrl || '').replace(/\/+$/, ''), apiKey: apiKey || '' };
}

async function callLeadsApi(method, body) {
  const { apiBaseUrl, apiKey } = await getSettings();
  if (!apiBaseUrl || !apiKey) {
    return { success: false, error: 'Set your LeadGen Pro URL and API key in the extension options first.' };
  }
  try {
    const res = await fetch(`${apiBaseUrl}/api/leads.php${method === 'GET' ? '?limit=1' : ''}`, {
      method,
      headers: {
        'Content-Type': 'application/json',
        'Authorization': `Bearer ${apiKey}`
      },
      body: method === 'GET' ? undefined : JSON.stringify(body)
    });
    const data = await res.json().catch(() => ({}));
    if (!res.ok || data.success === false) {
      return { success: false, error: data.error || `LeadGen Pro returned HTTP ${res.status}` };
    }
    return { success: true, data: data.data };
  } catch (err) {
    return { success: false, error: `Could not reach LeadGen Pro: ${err.message}` };
  }
}

chrome.runtime.onMessage.addListener((message, sender, sendResponse) => {
  if (message.type === 'LEADGENPRO_SAVE_LEAD') {
    callLeadsApi('POST', { ...message.lead, source: 'web_scraper' }).then(sendResponse);
    return true; // keep the message channel open for the async response
  }
  if (message.type === 'LEADGENPRO_TEST_CONNECTION') {
    callLeadsApi('GET').then(sendResponse);
    return true;
  }
  if (message.type === 'LEADGENPRO_PICKED_VALUE') {
    chrome.runtime.sendMessage(message).catch(() => {});
  }
});

chrome.runtime.onInstalled.addListener(() => {
  chrome.contextMenus.create({
    id: 'leadgenpro-capture-selection',
    title: 'Add selection to LeadGen Pro notes',
    contexts: ['selection']
  });
});

chrome.contextMenus.onClicked.addListener(async (info, tab) => {
  if (info.menuItemId !== 'leadgenpro-capture-selection' || !info.selectionText) return;
  await chrome.storage.session.set({ pendingSelection: info.selectionText, pendingSelectionUrl: tab.url });
  try {
    await chrome.action.openPopup();
  } catch (e) {
    chrome.notifications.create({
      type: 'basic',
      iconUrl: 'icons/icon128.png',
      title: 'LeadGen Pro Capture',
      message: 'Selection captured. Open the extension to review and save it as a lead.'
    });
  }
});
