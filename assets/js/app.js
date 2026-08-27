/* Muratina Café POS — shared front-end behaviour */
(function () {
    'use strict';

    /* ---------- Theme toggle (persisted) ---------- */
    const html = document.documentElement;
    const saved = localStorage.getItem('pos-theme');
    if (saved) html.setAttribute('data-bs-theme', saved);
    syncThemeIcon();

    const themeBtn = document.getElementById('themeToggle');
    if (themeBtn) {
        themeBtn.addEventListener('click', () => {
            const next = html.getAttribute('data-bs-theme') === 'dark' ? 'light' : 'dark';
            html.setAttribute('data-bs-theme', next);
            localStorage.setItem('pos-theme', next);
            syncThemeIcon();
        });
    }
    function syncThemeIcon() {
        const btn = document.getElementById('themeToggle');
        if (!btn) return;
        const dark = html.getAttribute('data-bs-theme') === 'dark';
        btn.innerHTML = dark ? '<i class="fa-solid fa-sun"></i>' : '<i class="fa-solid fa-moon"></i>';
    }

    /* ---------- Sidebar (mobile) ---------- */
    const sidebar = document.getElementById('sidebar');
    const toggle = document.getElementById('sidebarToggle');
    if (toggle && sidebar) {
        let backdrop = document.querySelector('.sidebar-backdrop');
        if (!backdrop) {
            backdrop = document.createElement('div');
            backdrop.className = 'sidebar-backdrop';
            document.body.appendChild(backdrop);
        }
        const close = () => { sidebar.classList.remove('open'); backdrop.classList.remove('show'); };
        toggle.addEventListener('click', () => {
            sidebar.classList.toggle('open');
            backdrop.classList.toggle('show');
        });
        backdrop.addEventListener('click', close);
    }
})();

/* ---------- Helpers exposed globally ---------- */
function fmtMoney(n) {
    return (window.CURRENCY || 'KSh') + ' ' + Number(n).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

/* ---------- Non-blocking toast notifications ---------- */
(function () {
    if (document.getElementById('posToastStyles')) return;
    const css = `
    #posToastWrap{position:fixed;top:16px;right:16px;z-index:20000;display:flex;flex-direction:column;gap:10px;max-width:min(92vw,360px)}
    .pos-toast{display:flex;align-items:flex-start;gap:10px;padding:12px 14px;border-radius:12px;color:#fff;
        font-weight:600;font-size:.9rem;box-shadow:0 8px 24px rgba(0,0,0,.18);animation:posToastIn .22s ease;cursor:pointer;line-height:1.35}
    .pos-toast i{margin-top:2px}
    .pos-toast.hide{animation:posToastOut .2s ease forwards}
    .pos-toast-success{background:#2b9348}
    .pos-toast-error{background:#c0453b}
    .pos-toast-info{background:#3a6ea5}
    .pos-toast-warn{background:#b5651d}
    @keyframes posToastIn{from{opacity:0;transform:translateX(20px)}to{opacity:1;transform:none}}
    @keyframes posToastOut{to{opacity:0;transform:translateX(20px)}}
    @media (prefers-reduced-motion:reduce){.pos-toast,.pos-toast.hide{animation:none}}`;
    const style = document.createElement('style');
    style.id = 'posToastStyles';
    style.textContent = css;
    (document.head || document.documentElement).appendChild(style);
})();

function toast(message, type = 'success', ms = 3200) {
    let wrap = document.getElementById('posToastWrap');
    if (!wrap) {
        wrap = document.createElement('div');
        wrap.id = 'posToastWrap';
        document.body.appendChild(wrap);
    }
    const icons = { success: 'fa-circle-check', error: 'fa-circle-exclamation', info: 'fa-circle-info', warn: 'fa-triangle-exclamation' };
    const el = document.createElement('div');
    el.className = 'pos-toast pos-toast-' + (icons[type] ? type : 'info');
    el.innerHTML = `<i class="fa-solid ${icons[type] || icons.info}"></i><span>${String(message)}</span>`;
    const remove = () => { el.classList.add('hide'); setTimeout(() => el.remove(), 200); };
    el.addEventListener('click', remove);
    wrap.appendChild(el);
    if (ms > 0) setTimeout(remove, ms);
    return el;
}

function postJSON(url, data) {
    return fetch(url, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': window.CSRF || '' },
        body: JSON.stringify(data)
    }).then(async r => {
        const ct = r.headers.get('content-type') || '';
        if (ct.includes('application/json')) {
            const res = await r.json();
            if (!r.ok && res.ok === undefined) res.ok = false;
            return res;
        }
        const text = await r.text();
        return { ok: false, error: `Server error (${r.status}): ${text.substring(0, 100)}` };
    });
}
