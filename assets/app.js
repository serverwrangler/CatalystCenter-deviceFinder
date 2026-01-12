function validIPv4(ip) {
  ip = (ip || "").trim();
  const m = ip.match(/^(\d{1,3})\.(\d{1,3})\.(\d{1,3})\.(\d{1,3})$/);
  if (!m) return false;
  return m.slice(1).every(o => {
    const n = Number(o);
    return Number.isInteger(n) && n >= 0 && n <= 255;
  });
}

function validMac(mac) {
  mac = (mac || "").trim().toLowerCase();
  return /^([0-9a-f]{2}[:-]){5}[0-9a-f]{2}$/.test(mac)
      || /^([0-9a-f]{4}\.){2}[0-9a-f]{4}$/.test(mac)
      || /^[0-9a-f]{12}$/.test(mac);
}

function validateForm() {
  // Support either id="query" (preferred) or legacy id="mac"
  const el = document.getElementById('query') || document.getElementById('mac');
  if (!el) return true;

  const v = (el.value || "").trim();

  if (!validMac(v) && !validIPv4(v)) {
    alert('Enter a valid MAC address or IPv4 address');
    el.focus();
    return false;
  }
  return true;
}

function formatRelative(epochMs) {
  const diffMs = Date.now() - epochMs;
  const future = diffMs < 0;
  const absSec = Math.floor(Math.abs(diffMs) / 1000);

  if (absSec < 10) return future ? 'in a few seconds' : 'just now';
  if (absSec < 60) return future ? `in ${absSec}s` : `${absSec}s ago`;

  const absMin = Math.floor(absSec / 60);
  if (absMin < 60) return future ? `in ${absMin} min` : `${absMin} min ago`;

  const absHr = Math.floor(absMin / 60);
  if (absHr < 24) return future ? `in ${absHr} hr` : `${absHr} hr ago`;

  const absDay = Math.floor(absHr / 24);
  if (absDay < 30) return future
    ? `in ${absDay} day${absDay === 1 ? '' : 's'}`
    : `${absDay} day${absDay === 1 ? '' : 's'} ago`;

  const absMo = Math.floor(absDay / 30);
  if (absMo < 12) return future ? `in ${absMo} mo` : `${absMo} mo ago`;

  const absYr = Math.floor(absMo / 12);
  return future ? `in ${absYr} yr` : `${absYr} yr ago`;
}

function formatLocal(epochMs) {
  return new Intl.DateTimeFormat(undefined, {
    dateStyle: 'medium',
    timeStyle: 'medium'
  }).format(new Date(epochMs));
}

function renderLastSeen() {
  document.querySelectorAll('.js-lastseen').forEach(el => {
    const epoch = parseInt(el.dataset.epoch, 10);
    if (!epoch) {
      el.textContent = '—';
      return;
    }
    el.textContent = `${formatLocal(epoch)} (${formatRelative(epoch)})`;
    el.title = `Local time: ${Intl.DateTimeFormat().resolvedOptions().timeZone}`;
  });
}

// -----------------------
// Copy Details + Toast
// -----------------------
function toast(msg) {
  const el = document.createElement('div');
  el.textContent = msg;
  el.style.position = 'fixed';
  el.style.bottom = '20px';
  el.style.right = '20px';
  el.style.background = '#223456';
  el.style.color = '#fff';
  el.style.padding = '10px 14px';
  el.style.borderRadius = '10px';
  el.style.border = '1px solid rgba(255,255,255,0.15)';
  el.style.boxShadow = '0 8px 30px rgba(0,0,0,0.35)';
  el.style.zIndex = 9999;
  document.body.appendChild(el);
  setTimeout(() => el.remove(), 2000);
}

/**
 * Copies all elements that have a data-copy attribute
 * Ex: <span data-copy="IP">131.204.x.x</span>
 */
function copyClientDetails() {
  const nodes = document.querySelectorAll('[data-copy]');
  if (!nodes.length) {
    alert('Nothing to copy');
    return;
  }

  const lines = [];
  nodes.forEach(node => {
    const label = node.getAttribute('data-copy') || '';
    const value = (node.innerText || '').trim();
    if (!label) return;
    if (!value || value === '—') return;
    lines.push(`${label}: ${value}`);
  });

  const text = lines.join('\n');
  if (!text) {
    alert('Nothing to copy');
    return;
  }

  navigator.clipboard.writeText(text)
    .then(() => toast('Client details copied to clipboard'))
    .catch(err => {
      console.error(err);
      alert('Clipboard copy failed');
    });
}

// Make it available to inline onclick handlers if you use them
window.copyClientDetails = copyClientDetails;

document.addEventListener('DOMContentLoaded', () => {
  // Hook form validation without inline onsubmit
  const form = document.querySelector('form');
  if (form) {
    form.addEventListener('submit', (e) => {
      if (!validateForm()) e.preventDefault();
    });
  }

  // Last seen rendering + refresh
  renderLastSeen();
  setInterval(renderLastSeen, 30 * 1000);

  // Optional: if you add a button with id="copyDetailsBtn", wire it here.
  const copyBtn = document.getElementById('copyDetailsBtn');
  if (copyBtn) {
    copyBtn.addEventListener('click', copyClientDetails);
  }
});
