// public/js/app.js

document.addEventListener('DOMContentLoaded', () => {
  initTabs();
  initTableSearch();
  initTableSort();
  initFileDrop();
  initCompetitorSelect();
});

// ─── TABS ─────────────────────────────────────────
function initTabs() {
  document.querySelectorAll('.tabs-scroll').forEach(tabBar => {
    tabBar.querySelectorAll('.tab-btn').forEach(btn => {
      btn.addEventListener('click', () => {
        const group = btn.closest('[data-tab-group]')?.dataset.tabGroup || 'default';
        const target = btn.dataset.tab;

        // Deactivate all in this group
        document.querySelectorAll(`[data-tab-group="${group}"] .tab-btn`).forEach(b => b.classList.remove('active'));
        document.querySelectorAll(`[data-tab-content="${group}"] .tab-panel`).forEach(p => p.classList.remove('active'));

        // Activate target
        btn.classList.add('active');
        const panel = document.querySelector(`[data-tab-content="${group}"] [data-panel="${target}"]`);
        if (panel) panel.classList.add('active');

        // Update count
        updateTableCount(panel);
      });
    });
  });
}

// ─── TABLE SEARCH ─────────────────────────────────
function initTableSearch() {
  document.querySelectorAll('.table-search').forEach(input => {
    input.addEventListener('input', function () {
      const query = this.value.toLowerCase();
      const table = document.querySelector(this.dataset.table);
      if (!table) return;
      const rows = table.querySelectorAll('tbody tr');
      let visible = 0;
      rows.forEach(row => {
        const text = row.textContent.toLowerCase();
        const show = text.includes(query);
        row.style.display = show ? '' : 'none';
        if (show) visible++;
      });
      const countEl = document.querySelector(this.dataset.count);
      if (countEl) countEl.textContent = `${visible} products`;
    });
  });
}

// ─── TABLE SORT ─────────────────────────────────
function initTableSort() {
  document.querySelectorAll('thead th[data-sort]').forEach(th => {
    th.addEventListener('click', function () {
      const table = this.closest('table');
      const col = this.dataset.sort;
      const isNum = this.dataset.type === 'num';
      const asc = this.classList.contains('sort-asc');

      // Clear all
      table.querySelectorAll('thead th').forEach(t => t.classList.remove('sort-asc', 'sort-desc'));

      const tbody = table.querySelector('tbody');
      const rows = [...tbody.querySelectorAll('tr')];

      rows.sort((a, b) => {
        const av = a.querySelector(`[data-col="${col}"]`)?.textContent.trim() || '';
        const bv = b.querySelector(`[data-col="${col}"]`)?.textContent.trim() || '';
        if (isNum) {
          const an = parseFloat(av.replace(/[^0-9.-]/g, '')) || 0;
          const bn = parseFloat(bv.replace(/[^0-9.-]/g, '')) || 0;
          return asc ? bn - an : an - bn;
        }
        return asc ? bv.localeCompare(av) : av.localeCompare(bv);
      });

      rows.forEach(r => tbody.appendChild(r));
      this.classList.add(asc ? 'sort-desc' : 'sort-asc');
    });
  });
}

// ─── FILE DROP ─────────────────────────────────
function initFileDrop() {
  const drop = document.querySelector('.file-drop');
  if (!drop) return;
  const input = drop.querySelector('input[type=file]');
  const textEl = drop.querySelector('.file-selected');

  ['dragenter','dragover'].forEach(e => {
    drop.addEventListener(e, ev => { ev.preventDefault(); drop.classList.add('dragover'); });
  });
  ['dragleave','drop'].forEach(e => {
    drop.addEventListener(e, ev => { ev.preventDefault(); drop.classList.remove('dragover'); });
  });
  drop.addEventListener('drop', ev => {
    if (ev.dataTransfer.files.length) {
      input.files = ev.dataTransfer.files;
      showFileName(ev.dataTransfer.files[0].name, textEl);
    }
  });
  input.addEventListener('change', () => {
    if (input.files.length) showFileName(input.files[0].name, textEl);
  });
}

function showFileName(name, el) {
  if (el) { el.textContent = '📄 ' + name; el.style.display = 'block'; }
}

// ─── COMPETITOR DROPDOWN (depends on client) ─────
function initCompetitorSelect() {
  const clientSel = document.getElementById('client_id');
  const compSel = document.getElementById('competitor_id');
  if (!clientSel || !compSel) return;

  clientSel.addEventListener('change', async function () {
    const clientId = this.value;
    compSel.innerHTML = '<option value="">Loading...</option>';
    compSel.disabled = true;

    if (!clientId) {
      compSel.innerHTML = '<option value="">— Select Client First —</option>';
      return;
    }

    try {
      const baseUrl = window.APP_BASE_URL || '.';
      const res = await fetch(`${baseUrl}/api/get_competitors.php?client_id=${encodeURIComponent(clientId)}`);
      const data = await res.json();
      compSel.innerHTML = '<option value="">— Select Competitor —</option>';
      data.forEach(c => {
        const opt = document.createElement('option');
        opt.value = c.id;
        opt.textContent = c.name;
        compSel.appendChild(opt);
      });
      compSel.disabled = false;
    } catch (e) {
      compSel.innerHTML = '<option value="">Error loading</option>';
    }
  });
}

// ─── TABLE COUNT ─────────────────────────────────
function updateTableCount(panel) {
  if (!panel) return;
  const rows = panel.querySelectorAll('tbody tr');
  const countEl = panel.querySelector('.table-count');
  if (countEl) countEl.textContent = `${rows.length} products`;
}

// ─── UPLOAD FORM STEPS ─────────────────────────────────
const uploadForm = document.getElementById('upload-form');
if (uploadForm) {
  uploadForm.addEventListener('submit', function (e) {
    const fileInput = this.querySelector('input[type=file]');
    if (!fileInput.files.length) {
      e.preventDefault();
      alert('Please select an XLSX file to upload.');
      return;
    }
    const btn = this.querySelector('button[type=submit]');
    btn.disabled = true;
    btn.textContent = '⏳ Processing...';
    const progress = document.querySelector('.progress-bar');
    if (progress) {
      let w = 5;
      const iv = setInterval(() => {
        w = Math.min(w + Math.random() * 8, 90);
        progress.style.width = w + '%';
        if (w >= 90) clearInterval(iv);
      }, 300);
    }
  });
}
