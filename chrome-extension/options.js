const urlInput = document.getElementById('apiBaseUrl');
const keyInput = document.getElementById('apiKey');
const status = document.getElementById('status');

function setStatus(text, ok) {
  status.textContent = text;
  status.className = ok === undefined ? '' : (ok ? 'ok' : 'err');
}

(async function init() {
  const { apiBaseUrl, apiKey } = await chrome.storage.sync.get(['apiBaseUrl', 'apiKey']);
  if (apiBaseUrl) urlInput.value = apiBaseUrl;
  if (apiKey) keyInput.value = apiKey;
})();

document.getElementById('save').addEventListener('click', async () => {
  const apiBaseUrl = urlInput.value.trim().replace(/\/+$/, '');
  const apiKey = keyInput.value.trim();
  await chrome.storage.sync.set({ apiBaseUrl, apiKey });
  setStatus('Saved.', true);
});

document.getElementById('test').addEventListener('click', async () => {
  await chrome.storage.sync.set({
    apiBaseUrl: urlInput.value.trim().replace(/\/+$/, ''),
    apiKey: keyInput.value.trim()
  });
  setStatus('Testing…');
  const response = await chrome.runtime.sendMessage({ type: 'LEADGENPRO_TEST_CONNECTION' });
  if (response && response.success) {
    setStatus('Connected. LeadGen Pro accepted your API key.', true);
  } else {
    setStatus((response && response.error) || 'Could not connect.', false);
  }
});
