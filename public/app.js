// ---------- Confirmation dialog in Tchin's colours ----------
window.tchinConfirm = (msg, ok = 'Oui') => new Promise((resolve) => {
  const d = document.createElement('dialog');
  d.className = 'confirm';
  d.innerHTML = '<p></p><div class="row"><button type="button" class="btn ghost" data-r="0">Annuler</button><button type="button" class="btn" data-r="1"></button></div>';
  d.querySelector('p').textContent = msg;
  d.querySelector('[data-r="1"]').textContent = ok;
  let val = false;
  d.addEventListener('click', (e) => { const b = e.target.closest('[data-r]'); if (b) { val = b.dataset.r === '1'; d.close(); } else if (e.target === d) d.close(); });
  d.addEventListener('close', () => { d.remove(); resolve(val); });
  document.body.appendChild(d);
  d.showModal();
  d.querySelector('[data-r="1"]').focus();
});

/** Changes a bottle's quantity and returns the new quantity. */
window.tchinGauge = (l) => { const g = document.querySelector('.btl i'); if (g) g.style.height = (l || 100) + '%'; };

/** Readable error from a rejected response (server message, and whether the page must be reloaded). */
window.tchinErreur = async (r) => {
  const j = await r.json().catch(() => ({}));
  const e = new Error(j.error || 'Ça n\'a pas marché. Réessaie.');
  e.recharger = !!j.recharger;
  return e;
};

/** JSON POST with the CSRF token. Returns the JSON response, or throws a readable error. */
window.tchinPost = async (url, data) => {
  const csrf = document.querySelector('meta[name="csrf"]')?.content || '';
  const r = await fetch(url, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-CSRF': csrf }, body: JSON.stringify(data || {}) });
  if (!r.ok) throw await tchinErreur(r);
  return r.json();
};

window.tchinQty = async (id, d) => {
  const csrf = document.querySelector('meta[name="csrf"]')?.content || '';
  const r = await fetch('/qty', { method: 'POST', headers: { 'X-CSRF': csrf }, body: new URLSearchParams({ id, d, _csrf: csrf }), credentials: 'same-origin' });
  if (!r.ok) throw await tchinErreur(r);
  return (await r.json()).qty;
};

/** Small banner at the bottom of the screen when an action failed. */
window.tchinOups = (e) => {
  const tech = !e || !e.message || e instanceof TypeError || e instanceof SyntaxError;
  document.querySelector('.oups')?.remove();
  const d = document.createElement('div');
  d.className = 'alert warn oups';
  d.setAttribute('role', 'status');
  const t = document.createElement('span');
  t.textContent = tech ? 'Ça n\'a pas marché. Vérifie ta connexion et réessaie.' : e.message;
  d.appendChild(t);
  if (e && e.recharger) {
    const b = document.createElement('button');
    b.type = 'button'; b.className = 'btn small'; b.textContent = 'Recharger';
    b.addEventListener('click', () => location.reload());
    d.appendChild(b);
  } else setTimeout(() => d.remove(), 6000);
  document.body.appendChild(d);
};

(() => {
  const csrf = () => document.querySelector('meta[name="csrf"]')?.content || '';

  // + and − buttons (bottle page), with confirmation
  document.addEventListener('click', async (ev) => {
    const btn = ev.target.closest('.qty button');
    if (!btn) return;
    const box = btn.closest('.qty');
    const out = box.querySelector('b');
    const n = Number(out.textContent), name = box.dataset.name || 'cette bouteille';
    const plus = btn.dataset.d === '1';
    if (!plus && n <= 0) return;
    const ok = await tchinConfirm(plus ? `Ajouter une bouteille de ${name}? Il y en aura ${n + 1}.` : `Enlever une bouteille de ${name}? Il en restera ${n - 1}.`, plus ? 'Ajouter' : 'Enlever');
    if (!ok) return;
    btn.disabled = true;
    try {
      out.textContent = await tchinQty(box.dataset.id, btn.dataset.d);
      if (!plus) document.querySelectorAll('.level button').forEach((b) => { const on = b.dataset.l === ''; b.classList.toggle('on', on); b.setAttribute('aria-pressed', on ? 'true' : 'false'); });
      if (!plus) { const o = document.querySelector('.opened'); if (o) o.textContent = ''; tchinGauge(null); }
    } catch (e) { tchinOups(e); } finally { btn.disabled = false; }
  });

  // Confirmations: the same Tchin-styled dialog everywhere. f.submit() does not fire the submit event again.
  document.addEventListener('submit', async (ev) => {
    const f = ev.target;
    if (!f.dataset.confirm) return;
    ev.preventDefault();
    if (await tchinConfirm(f.dataset.confirm, 'Oui')) f.submit();
  });

  if ('serviceWorker' in navigator) navigator.serviceWorker.register('/sw.js').catch(() => {});
})();

// ---------- Passkeys (WebAuthn) ----------
(() => {
  const csrf = () => document.querySelector('meta[name="csrf"]')?.content || '';
  const toBuf = (s) => Uint8Array.from(atob(s.replace(/-/g, '+').replace(/_/g, '/').padEnd(Math.ceil(s.length / 4) * 4, '=')), (c) => c.charCodeAt(0)).buffer;
  const toB64u = (b) => btoa(String.fromCharCode(...new Uint8Array(b))).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
  const post = async (url, data) => {
    const r = await fetch(url, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-CSRF': csrf() }, body: JSON.stringify(data || {}) });
    const j = await r.json().catch(() => ({}));
    // Sensitive action and login too old: go re-confirm the user's identity
    if (r.status === 403 && j.reconfirmer) { location.href = j.reconfirmer; await new Promise(() => {}); }
    if (!r.ok) throw new Error(j.error || 'Erreur ' + r.status);
    return j;
  };
  const showErr = (e) => {
    const box = document.getElementById('pk-err');
    if (!box) return;
    box.hidden = false;
    box.textContent = e.name === 'NotAllowedError' ? 'Opération annulée ou expirée.' : (e.message || String(e));
  };
  const supported = !!(window.PublicKeyCredential && navigator.credentials);

  const loginBtn = document.getElementById('pk-login');
  if (loginBtn && supported) {
    loginBtn.hidden = false;
    document.getElementById('pk-or').hidden = false;
    loginBtn.addEventListener('click', async () => {
      loginBtn.disabled = true;
      try {
        const o = await post('/passkey/login/options');
        o.challenge = toBuf(o.challenge);
        const c = await navigator.credentials.get({ publicKey: o });
        await post('/passkey/login/verify', {
          id: c.id,
          clientDataJSON: toB64u(c.response.clientDataJSON),
          authenticatorData: toB64u(c.response.authenticatorData),
          signature: toB64u(c.response.signature),
          userHandle: c.response.userHandle ? toB64u(c.response.userHandle) : null,
        });
        location.href = '/';
      } catch (e) { showErr(e); } finally { loginBtn.disabled = false; }
    });
  }

  const reBtn = document.getElementById('pk-reauth');
  if (reBtn) {
    if (!supported) { reBtn.disabled = true; reBtn.textContent = 'Cet appareil ne prend pas en charge les clés d\'accès'; }
    reBtn.addEventListener('click', async () => {
      reBtn.disabled = true;
      try {
        const o = await post('/confirmer/cle/options');
        o.challenge = toBuf(o.challenge);
        o.allowCredentials = (o.allowCredentials || []).map((x) => ({ ...x, id: toBuf(x.id) }));
        const c = await navigator.credentials.get({ publicKey: o });
        const j = await post('/confirmer/cle/verify', {
          id: c.id,
          clientDataJSON: toB64u(c.response.clientDataJSON),
          authenticatorData: toB64u(c.response.authenticatorData),
          signature: toB64u(c.response.signature),
          userHandle: c.response.userHandle ? toB64u(c.response.userHandle) : null,
        });
        location.href = j.retour || '/compte';
      } catch (e) { showErr(e); } finally { reBtn.disabled = false; }
    });
  }

  const addBtn = document.getElementById('pk-add');
  if (addBtn) {
    if (!supported) { addBtn.disabled = true; addBtn.textContent = 'Cet appareil ne prend pas en charge les clés d\'accès'; }
    addBtn.addEventListener('click', async () => {
      addBtn.disabled = true;
      try {
        const o = await post('/passkey/register/options');
        o.challenge = toBuf(o.challenge);
        o.user.id = toBuf(o.user.id);
        o.excludeCredentials = (o.excludeCredentials || []).map((x) => ({ ...x, id: toBuf(x.id) }));
        const c = await navigator.credentials.create({ publicKey: o });
        await post('/passkey/register/verify', {
          name: document.getElementById('pk-name')?.value || '',
          clientDataJSON: toB64u(c.response.clientDataJSON),
          attestationObject: toB64u(c.response.attestationObject),
        });
        location.reload();
      } catch (e) {
        if (e.name === 'InvalidStateError') e = new Error('Cet appareil a déjà une clé d\'accès pour Tchin.');
        showErr(e);
      } finally { addBtn.disabled = false; }
    });
  }
})();

// ---------- Barcode scanner (Chrome's built-in BarcodeDetector) ----------
(() => {
  const root = document.getElementById('scanner');
  if (!root) return;
  const video = document.getElementById('sc-video');
  const status = document.getElementById('sc-status');
  const result = document.getElementById('sc-result');
  const csrf = () => document.querySelector('meta[name="csrf"]')?.content || '';
  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  let stream = null, timer = null, busy = false, detector = null;

  const post = async (url, data, form) => {
    let r;
    try { r = await fetch(url, { method: 'POST', credentials: 'same-origin', headers: form ? { 'X-CSRF': csrf() } : { 'Content-Type': 'application/json', 'X-CSRF': csrf() }, body: form ? data : JSON.stringify(data) }); }
    catch (_) { throw new Error('Pas de réponse. Vérifie ta connexion et réessaie.'); }
    if (!r.ok) throw await tchinErreur(r);
    return r.json();
  };

  const stop = () => {
    clearInterval(timer); timer = null; stream?.getTracks().forEach((t) => t.stop()); stream = null;
    // Camera closed (button, successful scan, hidden tab): only "Ouvrir la caméra" stays visible
    const g = (id) => document.getElementById(id);
    if (g('sc-stop')) g('sc-stop').hidden = true;
    if (g('sc-cam')) g('sc-cam').hidden = true;
    if (g('sc-start')) g('sc-start').hidden = false;
  };

  const again = () => '<button class="btn small ghost" data-act="again">Scanner une autre</button>';

  const show = (j, code) => {
    if (j.local) {
      const b = j.local;
      result.innerHTML = `<div class="scanres"><img src="${esc(b.photo)}" alt=""><div><b>${esc(b.name)}</b><div class="muted small">${esc(b.format || '')} · au bar : <b id="sc-qty">${b.qty}</b></div>
        <div class="acts"><button class="btn small" data-act="qty" data-id="${b.id}" data-d="1">+1 (achetée)</button><button class="btn small ghost" data-act="qty" data-id="${b.id}" data-d="-1">−1 (finie)</button>
        <a class="btn small ghost" href="/b/${b.id}">Fiche</a>${again()}</div></div></div>`;
    } else if (j.saq) {
      const s = j.saq;
      result.innerHTML = `<div class="scanres"><img src="${esc(s.photo)}" alt=""><div><b>${esc(s.name)}</b><div class="muted small">${esc(s.format || '')} · ${esc(s.price)} · nouvelle bouteille</div>
        <form method="post" action="/ajouter" class="acts"><input type="hidden" name="_csrf" value="${esc(csrf())}"><input type="hidden" name="mode" value="saq"><input type="hidden" name="lien" value="${esc(s.code)}">
        <button class="btn small">Ajouter au bar</button>${again()}</form></div></div>`;
    } else {
      result.innerHTML = `<div class="alert warn">Code-barres ${esc(code)} introuvable à la SAQ. <a href="/ajouter">Ajoute-la avec le lien SAQ</a>.</div>${again()}`;
    }
  };

  const lookup = async (code) => {
    busy = true;
    stop();
    navigator.vibrate?.(80);
    status.textContent = `Code ${code} : recherche…`;
    try { show(await post('/scan/lookup', { code }), code); status.textContent = `Code ${code}`; }
    catch (e) { result.innerHTML = `<div class="alert warn">${esc(e.message)}</div>${again()}`; if (e.recharger) tchinOups(e); }
    busy = false;
  };

  const start = async () => {
    result.innerHTML = '';
    if (!('BarcodeDetector' in window)) { status.textContent = 'Ce navigateur ne sait pas lire les codes-barres. Utilise Chrome sur Android, ou entre le code à la main.'; return; }
    try {
      detector ??= new BarcodeDetector({ formats: ['ean_13', 'upc_a', 'ean_8', 'upc_e'] });
      stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment', width: { ideal: 1280 } }, audio: false });
      video.srcObject = stream;
      await video.play();
      status.textContent = 'Vise le code-barres de la bouteille.';
      timer = setInterval(async () => {
        if (busy || video.readyState < 2) return;
        try { const codes = await detector.detect(video); if (codes.length) lookup(codes[0].rawValue); } catch (_) {}
      }, 250);
    } catch (e) {
      status.textContent = e.name === 'NotAllowedError' ? 'Accès à la caméra refusé. Autorise la caméra pour ' + location.host + ' dans Chrome.' : 'Caméra indisponible : ' + e.message;
    }
  };

  root.addEventListener('click', async (ev) => {
    const b = ev.target.closest('[data-act]');
    if (!b) return;
    if (b.dataset.act === 'again') { ev.preventDefault(); open(); }
    if (b.dataset.act === 'qty') {
      b.disabled = true;
      try {
        const j = await post('/qty', new URLSearchParams({ id: b.dataset.id, d: b.dataset.d, _csrf: csrf() }), true);
        document.getElementById('sc-qty').textContent = j.qty;
        status.textContent = b.dataset.d === '1' ? 'Ajoutée. Il y en a ' + j.qty + ' au bar.' : 'Retirée. Il en reste ' + j.qty + '.';
      } catch (e) { status.textContent = e.message; if (e.recharger) tchinOups(e); } finally { b.disabled = false; }
    }
  });
  document.getElementById('sc-manual').addEventListener('submit', (ev) => {
    ev.preventDefault();
    const c = document.getElementById('sc-code').value.replace(/\D/g, '');
    if (c) lookup(c);
  });
  document.addEventListener('visibilitychange', () => { if (document.hidden) stop(); });
  const cam = document.getElementById('sc-cam');
  const open = () => { cam.hidden = false; document.getElementById('sc-start').hidden = true; document.getElementById('sc-stop').hidden = false; start(); };
  document.getElementById('sc-start').addEventListener('click', open);
  document.getElementById('sc-stop').addEventListener('click', () => { stop(); cam.hidden = true; document.getElementById('sc-start').hidden = false; status.textContent = ''; });
  window.addEventListener('pagehide', stop);
  if (root.dataset.auto === '1') open();
})();

// ---------- Lexie's suggestion chips: fade on the right while more remain to scroll ----------
(() => {
  const c = document.getElementById('chips');
  if (!c) return;
  const update = () => {
    c.classList.toggle('deborde', c.scrollWidth > c.clientWidth + 4);
    c.classList.toggle('fin', c.scrollLeft + c.clientWidth >= c.scrollWidth - 4);
  };
  c.addEventListener('scroll', update, { passive: true });
  window.addEventListener('resize', update);
  update();
})();

// ---------- Thumbs up / down ----------
document.addEventListener('click', async (ev) => {
  const btn = ev.target.closest('.thumbs button');
  if (!btn) return;
  ev.preventDefault();
  const box = btn.closest('.thumbs');
  const body = { type: box.dataset.type, id: Number(box.dataset.id || 0), v: Number(btn.dataset.v), json: box.dataset.json || '' };
  btn.disabled = true;
  try {
    const j = await tchinPost('/vote', body);
    box.dataset.id = j.id; delete box.dataset.json;
    box.querySelectorAll('button').forEach((b) => { const on = Number(b.dataset.v) === j.liked; b.classList.toggle('on', on); b.setAttribute('aria-pressed', on ? 'true' : 'false'); });
  } catch (e) { tchinOups(e); } finally { btn.disabled = false; }
});

// Close the user menu when tapping elsewhere
document.addEventListener('click', (ev) => {
  document.querySelectorAll('details.usermenu[open]').forEach((d) => { if (!d.contains(ev.target)) d.removeAttribute('open'); });
});

// ---------- Install the app (PWA) ----------
(() => {
  let deferred = null;
  const btn = () => document.getElementById('inst-btn');
  const msg = () => document.getElementById('inst-msg');
  const standalone = window.matchMedia('(display-mode: standalone)').matches || navigator.standalone;
  window.addEventListener('beforeinstallprompt', (e) => {
    e.preventDefault(); deferred = e;
    if (btn()) btn().hidden = false;
  });
  window.addEventListener('appinstalled', () => { if (msg()) msg().textContent = 'Tchin est installée sur ton écran d\'accueil.'; if (btn()) btn().hidden = true; });
  document.addEventListener('DOMContentLoaded', () => {
    if (!btn()) return;
    if (standalone) { msg().textContent = 'Tu utilises déjà Tchin comme application.'; document.getElementById('inst-help').hidden = true; return; }
    btn().addEventListener('click', async () => {
      if (!deferred) return;
      deferred.prompt();
      const r = await deferred.userChoice;
      deferred = null; btn().hidden = true;
      if (r.outcome !== 'accepted') msg().textContent = 'Installation annulée. Tu peux réessayer avec le menu ⋮ de Chrome.';
    });
  });
})();

// ---------- Chat with Lexie ----------
(() => {
  const form = document.getElementById('composer');
  if (!form) return;
  const chat = document.getElementById('chat');
  const input = document.getElementById('say');
  const csrf = () => document.querySelector('meta[name="csrf"]')?.content || '';
  const esc = (s) => s.replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const avatar = document.querySelector('.msg.hero .av')?.src || '';
  let busy = false;
  const add = (html) => { chat.insertAdjacentHTML('beforeend', html); chat.lastElementChild.scrollIntoView({ behavior: 'smooth', block: 'start' }); };
  const send = async (text) => {
    text = text.trim();
    if (!text || busy) return;
    busy = true; input.value = '';
    add('<div class="msg me"><div class="bubble">' + esc(text) + '</div></div>');
    add('<div class="msg lexie typing" aria-hidden="true"><img class="av" src="' + avatar + '" alt=""><div><div class="bubble">•••</div></div></div>');
    const typing = chat.lastElementChild;
    try {
      let r;
      try { r = await fetch('/lexie', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-CSRF': csrf() }, body: JSON.stringify({ msg: text, stock: !!document.getElementById('only-stock')?.checked }) }); }
      catch (_) { throw new Error('Pas de réponse. Vérifie ta connexion et réessaie.'); }
      const j = await r.json().catch(() => ({}));
      typing.remove();
      if (!r.ok) { const e = new Error(j.error || 'Oups, réessaie.'); e.recharger = r.status === 401; throw e; }
      chat.insertAdjacentHTML('beforeend', j.html);
      document.dispatchEvent(new CustomEvent('lexie-reply'));
      typing.scrollIntoView && chat.querySelectorAll('.msg.lexie')[chat.querySelectorAll('.msg.lexie').length - 1].scrollIntoView({ behavior: 'smooth', block: 'start' });
    } catch (e) {
      typing.remove();
      add('<div class="alert warn">' + esc(e.message) + (e.recharger ? ' <a href="' + esc(location.pathname) + '">Recharger</a>' : '') + '</div>');
    } finally { busy = false; }
  };
  form.addEventListener('submit', (ev) => { ev.preventDefault(); send(input.value); });
  // ?say=... is only sent right away when it comes from a Lexie button of Tchin itself (marked in sessionStorage).
  // From any other link it only fills the field, so an outside page can't make Lexie spend the Gemini quota.
  const say0 = new URLSearchParams(location.search).get('say');
  if (say0) {
    history.replaceState(null, '', '/cocktails');
    const own = sessionStorage.getItem('tchin-say') === say0;
    sessionStorage.removeItem('tchin-say');
    if (own) send(say0); else { input.value = say0; input.focus(); }
  }
  document.getElementById('chips')?.addEventListener('click', (ev) => { const b = ev.target.closest('[data-say]'); if (b) send(b.dataset.say); });
})();

// ---------- Price history ----------
document.addEventListener('click', async (ev) => {
  const btn = ev.target.closest('.pricebtn');
  if (!btn) return;
  ev.preventDefault();
  let dlg = document.querySelector('dialog.prix');
  if (!dlg) {
    dlg = document.createElement('dialog'); dlg.className = 'prix';
    dlg.addEventListener('click', (e) => { if (e.target === dlg || e.target.closest('.x')) dlg.close(); });
    document.body.appendChild(dlg);
  }
  const esc = (s) => String(s ?? '').replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  const $ = (n) => n == null ? '' : n.toFixed(2).replace('.', ',') + ' $';
  const fd = (d) => new Date(d + 'T12:00').toLocaleDateString('fr-CA', { day: 'numeric', month: 'short', year: 'numeric' });
  dlg.innerHTML = '<button class="x" aria-label="Fermer">✕</button><p class="muted">Chargement…</p>';
  dlg.showModal();
  try {
    const r = await fetch('/prix/' + btn.dataset.id, { credentials: 'same-origin' });
    if (r.redirected && /\/login$/.test(new URL(r.url).pathname)) { const e = new Error('Ta session est expirée. Recharge la page pour te reconnecter.'); e.recharger = true; throw e; }
    const j = await r.json();
    if (!r.ok) throw new Error(j.error);
    const pts = j.points.filter((p) => p.p != null);
    const all = pts.map((p) => p.p).concat(j.paid.map((p) => p.p));
    let h = '<button class="x" aria-label="Fermer">✕</button><h3>' + esc(j.name) + '</h3>';
    if (j.now != null) h += '<div class="muted small">Prix SAQ actuel : <b>' + $(j.now) + '</b> · ' + esc(j.dispo || '') + '</div>';
    if (!all.length) {
      h += '<p class="muted">' + (j.saq ? 'Pas encore d\'historique. Le prix est relevé chaque mardi.' : 'Bouteille sans fiche SAQ : pas de prix à suivre.') + '</p>';
    } else {
      const ds = pts.map((p) => p.d).concat(j.paid.map((p) => p.d)).map((d) => new Date(d).getTime());
      let t0 = Math.min(...ds), t1 = Math.max(...ds); if (t1 === t0) { t0 -= 864e5 * 7; t1 += 864e5 * 7; }
      let lo = Math.min(...all), hi = Math.max(...all);
      // Minimum range: 5 % of the mean price (at least $2), centred. A stable price draws an almost flat line.
      const span = Math.max(all.reduce((a, b) => a + b, 0) / all.length * 0.05, 2);
      if (hi - lo < span) { const mid = (hi + lo) / 2; lo = mid - span / 2; hi = mid + span / 2; }
      const pad = (hi - lo) * 0.15; lo = Math.max(0, lo - pad); hi += pad;
      const W = 480, H = 200, L = 46, B = 24, T = 10, Rr = 10;
      const x = (d) => L + (new Date(d).getTime() - t0) / (t1 - t0) * (W - L - Rr);
      const y = (p) => T + (hi - p) / (hi - lo) * (H - T - B);
      let s = '<svg viewBox="0 0 ' + W + ' ' + H + '" role="img">';
      for (let i = 0; i <= 3; i++) {
        const v = lo + (hi - lo) * i / 3, yy = y(v);
        s += '<line x1="' + L + '" x2="' + (W - Rr) + '" y1="' + yy + '" y2="' + yy + '" stroke="#2a3340"/><text x="' + (L - 6) + '" y="' + (yy + 4) + '" fill="#8b95a5" font-size="11" text-anchor="end">' + Math.round(v) + ' $</text>';
      }
      s += '<text x="' + L + '" y="' + (H - 6) + '" fill="#8b95a5" font-size="11">' + fd(new Date(t0).toISOString().slice(0, 10)) + '</text><text x="' + (W - Rr) + '" y="' + (H - 6) + '" fill="#8b95a5" font-size="11" text-anchor="end">' + fd(new Date(t1).toISOString().slice(0, 10)) + '</text>';
      if (pts.length > 1) s += '<polyline fill="none" stroke="#8b5cf6" stroke-width="2.5" stroke-linejoin="round" points="' + pts.map((p) => x(p.d) + ',' + y(p.p)).join(' ') + '"/>';
      pts.forEach((p) => { s += '<circle cx="' + x(p.d) + '" cy="' + y(p.p) + '" r="3.5" fill="#8b5cf6"><title>' + fd(p.d) + ' : ' + $(p.p) + '</title></circle>'; });
      j.paid.forEach((p) => { s += '<circle cx="' + x(p.d) + '" cy="' + y(p.p) + '" r="5" fill="none" stroke="#f59e0b" stroke-width="2"><title>Payé ' + fd(p.d) + ' : ' + $(p.p) + '</title></circle>'; });
      h += s + '</svg><div class="lg"><span><i style="background:#8b5cf6"></i>Prix SAQ</span><span><i style="border:2px solid #f59e0b"></i>Ton prix payé</span></div>';
      const rows = pts.filter((p, i) => i === 0 || p.p !== pts[i - 1].p).map((p) => ({ d: p.d, t: 'SAQ', p: p.p })).concat(j.paid.map((p) => ({ d: p.d, t: 'Payé' + (p.n > 1 ? ' (x' + p.n + ')' : ''), p: p.p }))).sort((a, b) => b.d.localeCompare(a.d));
      h += '<table>' + rows.map((r) => '<tr><td>' + fd(r.d) + '</td><td>' + r.t + '</td><td>' + $(r.p) + '</td></tr>').join('') + '</table>';
    }
    dlg.innerHTML = h;
  } catch (e) {
    if (e.recharger) { dlg.close(); tchinOups(e); return; }
    dlg.innerHTML = '<button class="x">✕</button><p>Impossible de charger l\'historique.</p>';
  }
});
// ---------- Notifications ----------
(() => {
  const box = document.getElementById('notif');
  if (!box) return;
  const st = box.querySelector('.st'), on = box.querySelector('#notif-on'), test = box.querySelector('#notif-test');
  const csrf = document.querySelector('meta[name="csrf"]')?.content || '';
  if (!('serviceWorker' in navigator) || !('PushManager' in window)) { st.textContent = 'Ce navigateur ne supporte pas les notifications. Installe l\'application.'; on.hidden = true; return; }
  const key = (s) => { s = s.replace(/-/g, '+').replace(/_/g, '/'); const r = atob(s + '='.repeat((4 - s.length % 4) % 4)); return Uint8Array.from(r, (c) => c.charCodeAt(0)); };
  const post = (url, body) => fetch(url, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-CSRF': csrf }, body: JSON.stringify(body || {}) });
  const refresh = async () => {
    const reg = await navigator.serviceWorker.ready;
    const sub = await reg.pushManager.getSubscription();
    st.textContent = sub ? 'Activées sur cet appareil.' : 'Pas activées sur cet appareil.';
    on.textContent = sub ? 'Désactiver' : 'Activer les notifications';
    on.classList.toggle('ghost', !!sub); test.hidden = !sub;
  };
  on.addEventListener('click', async () => {
    on.disabled = true;
    try {
      const reg = await navigator.serviceWorker.ready;
      let sub = await reg.pushManager.getSubscription();
      if (sub) { await post('/push/sub', { endpoint: sub.endpoint, off: true }); await sub.unsubscribe(); }
      else {
        if (await Notification.requestPermission() !== 'granted') { st.textContent = 'Permission refusée. Change-la dans les réglages de l\'application.'; return; }
        sub = await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: key(box.dataset.key) });
        const r = await post('/push/sub', sub.toJSON());
        if (!(await r.json()).ok) throw new Error();
      }
      await refresh();
    } catch (_) { st.textContent = 'Oups, ça n\'a pas marché. Réessaie.'; } finally { on.disabled = false; }
  });
  test.addEventListener('click', async () => {
    test.disabled = true;
    try { const j = await (await post('/push/test')).json(); st.textContent = j.sent ? 'Notification envoyée!' : 'Échec : ' + (j.error || ''); }
    catch (_) { st.textContent = 'Échec de l\'envoi.'; } finally { test.disabled = false; }
  });
  refresh().catch(() => {});
})();
// ---------- Level of the opened bottle ----------
document.addEventListener('click', async (ev) => {
  const btn = ev.target.closest('.level button');
  if (!btn) return;
  const box = btn.closest('.level');
  if (btn.dataset.l === 'vide') {
    const q = document.querySelector('.fx-dock .qty');
    const out = q?.querySelector('b');
    const n = Number(out?.textContent || 0), name = q?.dataset.name || 'cette bouteille';
    if (n <= 0) return;
    if (!(await tchinConfirm(`Bouteille de ${name} finie? Il en restera ${n - 1}.`, 'Finie'))) return;
    try {
      const left = await tchinQty(box.dataset.id, -1);
      if (out) out.textContent = left;
      document.querySelector('.opened')?.remove();
      if (left <= 0) box.remove();
      else { box.querySelectorAll('button').forEach((b) => { const on = b.dataset.l === ''; b.classList.toggle('on', on); b.setAttribute('aria-pressed', on ? 'true' : 'false'); }); tchinGauge(null); }
      if (left <= 0) document.querySelector('.fx-lvl')?.closest('.fx-card')?.remove();
    } catch (e) { tchinOups(e); }
    return;
  }
  const l = btn.dataset.l ? Number(btn.dataset.l) : null;
  try {
    await tchinPost('/niveau', { id: Number(box.dataset.id), level: l });
    box.querySelectorAll('button').forEach((b) => { b.classList.toggle('on', b === btn); b.setAttribute('aria-pressed', b === btn ? 'true' : 'false'); });
    tchinGauge(l);
  } catch (e) { tchinOups(e); }
});
// ---------- Full-screen photo (zoom handled here, the page itself never zooms) ----------
(() => {
  let dlg, img, sc = 1, tx = 0, ty = 0, pts = new Map(), start = null, moved = false, lastTap = 0;
  const apply = () => { img.style.transform = `translate(${tx}px, ${ty}px) scale(${sc})`; };
  const reset = () => { sc = 1; tx = 0; ty = 0; apply(); };
  const build = () => {
    dlg = document.createElement('dialog'); dlg.className = 'zoom';
    dlg.innerHTML = '<button class="x" aria-label="Fermer">✕</button><img alt="" draggable="false">';
    img = dlg.querySelector('img');
    dlg.querySelector('.x').addEventListener('click', () => dlg.close());
    dlg.addEventListener('close', reset);
    dlg.addEventListener('pointerdown', (e) => {
      if (e.target.closest('.x')) return;
      dlg.setPointerCapture(e.pointerId);
      pts.set(e.pointerId, { x: e.clientX, y: e.clientY });
      moved = false;
      if (pts.size === 2) {
        const [p, q] = [...pts.values()];
        start = { d: Math.hypot(p.x - q.x, p.y - q.y), sc, tx, ty, cx: (p.x + q.x) / 2, cy: (p.y + q.y) / 2 };
      } else start = { x: e.clientX, y: e.clientY, tx, ty };
    });
    dlg.addEventListener('pointermove', (e) => {
      if (!pts.has(e.pointerId)) return;
      pts.set(e.pointerId, { x: e.clientX, y: e.clientY });
      if (pts.size === 2 && start.d) {
        const [p, q] = [...pts.values()];
        sc = Math.min(6, Math.max(1, start.sc * Math.hypot(p.x - q.x, p.y - q.y) / start.d));
        tx = start.tx + ((p.x + q.x) / 2 - start.cx); ty = start.ty + ((p.y + q.y) / 2 - start.cy);
        moved = true; apply();
      } else if (pts.size === 1 && start && start.x !== undefined) {
        const dx = e.clientX - start.x, dy = e.clientY - start.y;
        if (Math.abs(dx) + Math.abs(dy) > 6) moved = true;
        if (sc > 1) { tx = start.tx + dx; ty = start.ty + dy; apply(); }
      }
    });
    const up = (e) => {
      if (!pts.has(e.pointerId)) return;
      pts.delete(e.pointerId);
      if (sc <= 1.02) reset();
      if (pts.size === 1) { const p = [...pts.values()][0]; start = { x: p.x, y: p.y, tx, ty }; return; }
      if (pts.size === 0 && !moved && e.type === 'pointerup') {
        const now = Date.now();
        if (now - lastTap < 300) { lastTap = 0; if (sc > 1) reset(); else { sc = 2.5; apply(); } clearTimeout(dlg._t); }
        else { lastTap = now; if (sc === 1) dlg._t = setTimeout(() => dlg.close(), 300); }
      }
    };
    dlg.addEventListener('pointerup', up);
    dlg.addEventListener('pointercancel', up);
    document.body.appendChild(dlg);
  };
  document.addEventListener('click', (ev) => {
    const im = ev.target.closest('.fx-pic');
    if (!im) return;
    if (!dlg) build();
    img.src = im.currentSrc || im.src;
    reset(); dlg.showModal();
  });
})();
// ---------- Copy (guest link) ----------
document.addEventListener('click', async (ev) => {
  const b = ev.target.closest('[data-copy]');
  if (!b) return;
  const el = document.querySelector(b.dataset.copy);
  try { await navigator.clipboard.writeText(el.value); b.textContent = 'Copié!'; } catch (_) { el.select(); }
});

// ---------- Share a cocktail as an image ----------
document.addEventListener('click', async (ev) => {
  const btn = ev.target.closest('.cocktail .share');
  if (!btn) return;
  const card = btn.closest('.cocktail');
  const title = card.querySelector('h3')?.textContent || 'Cocktail';
  const ing = [...card.querySelectorAll('.ing li')].map((li) => li.textContent.replace(/\s+(bar|à acheter)\s*$/, '').trim());
  const steps = [...card.querySelectorAll('.steps li')].map((li) => li.textContent.trim());
  const W = 1080, H = 1350, P = 80;
  const cv = document.createElement('canvas'); cv.width = W; cv.height = H;
  const x = cv.getContext('2d');
  x.fillStyle = '#171e28'; x.fillRect(0, 0, W, H);
  const wrap = (text, y, font, color, lh, max = W - 2 * P) => {
    x.font = font; x.fillStyle = color;
    let line = '';
    for (const w of text.split(' ')) {
      const t = line ? line + ' ' + w : w;
      if (x.measureText(t).width > max && line) { x.fillText(line, P, y); y += lh; line = w; } else line = t;
    }
    if (line) { x.fillText(line, P, y); y += lh; }
    return y;
  };
  let y = wrap(title, P + 70, 'bold 72px system-ui, sans-serif', '#c4b5fd', 84) + 30;
  y = wrap('Ingrédients', y, 'bold 40px system-ui, sans-serif', '#a78bfa', 52);
  for (const i of ing) { if (y > H - 260) break; y = wrap('• ' + i, y, '36px system-ui, sans-serif', '#f3eef8', 48); }
  y = wrap('Préparation', y + 24, 'bold 40px system-ui, sans-serif', '#a78bfa', 52);
  steps.forEach((s, k) => { if (y < H - 180) y = wrap((k + 1) + '. ' + s, y, '34px system-ui, sans-serif', '#f3eef8', 46); });
  x.font = 'bold 44px system-ui, sans-serif'; x.fillStyle = '#c4b5fd'; x.fillText('🥂 Tchin', P, H - P);
  const blob = await new Promise((r) => cv.toBlob(r, 'image/png'));
  const file = new File([blob], title.replace(/[^\p{L}\p{N}]+/gu, '-').toLowerCase() + '.png', { type: 'image/png' });
  try {
    if (navigator.canShare?.({ files: [file] })) { await navigator.share({ files: [file], title }); return; }
  } catch (e) { if (e.name === 'AbortError') return; }
  const a = document.createElement('a'); a.href = URL.createObjectURL(blob); a.download = file.name; a.click();
  setTimeout(() => URL.revokeObjectURL(a.href), 5000);
});

// ---------- Global search (top bar) ----------
(() => {
  const btn = document.getElementById('gs-btn'), box = document.getElementById('gs');
  if (!btn || !box) return;
  const inp = document.getElementById('gs-q'), res = document.getElementById('gs-res');
  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  let timer = null, seq = 0;
  btn.addEventListener('click', () => {
    box.hidden = !box.hidden;
    btn.setAttribute('aria-expanded', box.hidden ? 'false' : 'true');
    if (!box.hidden) inp.focus();
  });
  const show = (j) => {
    if (!j.bottles.length && !j.cocktails.length) { res.innerHTML = '<p class="muted small gs-none">Rien trouvé.</p>'; return; }
    let h = '';
    if (j.bottles.length) {
      h += '<p class="gs-h">Bouteilles</p>' + j.bottles.map((b) => `<a class="gs-item" href="${esc(b.url)}"><img src="${esc(b.photo)}" alt=""><span><b>${esc(b.name)}</b><span class="muted small">${esc(b.sub)}${b.stars ? ' · ' + '★'.repeat(b.stars) : ''}</span></span></a>`).join('');
    }
    if (j.cocktails.length) {
      h += '<p class="gs-h">Mes cocktails</p>' + j.cocktails.map((c) => `<a class="gs-item" href="${esc(c.url)}"><span class="gs-ico"><svg class="ic" viewBox="0 0 24 24" width="22" height="22" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 4.5h16l-8 8.5z"/><path d="M12 13v7M8 20h8M15.5 4.5l2-2.5"/></svg></span><span><b>${esc(c.name)}</b></span></a>`).join('');
    }
    res.innerHTML = h;
  };
  inp.addEventListener('input', () => {
    clearTimeout(timer);
    const t = inp.value.trim();
    if (t.length < 2) { res.innerHTML = ''; return; }
    timer = setTimeout(async () => {
      const n = ++seq;
      try {
        const r = await fetch('/recherche?q=' + encodeURIComponent(t), { credentials: 'same-origin' });
        if (r.redirected && /\/login$/.test(new URL(r.url).pathname)) { const e = new Error('Ta session est expirée. Recharge la page pour te reconnecter.'); e.recharger = true; throw e; }
        const j = await r.json();
        if (n === seq) show(j);
      } catch (e) { if (n === seq) tchinOups(e); }
    }, 150);
  });
  inp.addEventListener('keydown', (e) => { if (e.key === 'Escape') { box.hidden = true; btn.setAttribute('aria-expanded', 'false'); } });
})();

// ---------- Rating out of 5 on the bottle page ----------
document.addEventListener('click', async (ev) => {
  const btn = ev.target.closest('.rate-stars button');
  if (!btn) return;
  const box = btn.closest('.rate-stars');
  try {
    const n = (await tchinPost('/note', { id: Number(box.dataset.id), r: Number(btn.dataset.r) })).rating || 0;
    box.querySelectorAll('button').forEach((b) => { const v = Number(b.dataset.r); b.classList.toggle('on', v <= n); b.setAttribute('aria-pressed', v === n ? 'true' : 'false'); });
  } catch (e) { tchinOups(e); }
});

// ---------- Tasting aromas ----------
document.addEventListener('click', async (ev) => {
  const btn = ev.target.closest('.aromas button');
  if (!btn) return;
  const box = btn.closest('.aromas');
  try {
    const list = (await tchinPost('/aromes', { id: Number(box.dataset.id), a: btn.dataset.a })).aromas;
    box.querySelectorAll('button').forEach((b) => { const on = list.includes(b.dataset.a); b.classList.toggle('on', on); b.setAttribute('aria-pressed', on ? 'true' : 'false'); });
  } catch (e) { tchinOups(e); }
});
document.addEventListener('keydown', (ev) => { if ((ev.key === 'Enter' || ev.key === ' ') && ev.target.matches('.fx-card.pricebtn')) { ev.preventDefault(); ev.target.click(); } });

// ---------- Lexie: "only what I have" toggle (remembered on the device) ----------
(() => {
  const cb = document.getElementById('only-stock');
  if (!cb) return;
  try { const v = localStorage.getItem('tchin-only-stock'); if (v !== null) cb.checked = v === '1'; } catch (_) {}
  cb.addEventListener('change', () => { try { localStorage.setItem('tchin-only-stock', cb.checked ? '1' : '0'); } catch (_) {} });
})();

// ---------- Kitchen: have / don't have ----------
(() => {
  const box = document.querySelector('.kitchen');
  if (!box) return;
  const count = box.querySelector('.k-top .small');
  document.getElementById('fridge-btn')?.addEventListener('click', () => box.showModal());
  box.querySelector('.k-close')?.addEventListener('click', () => box.close());
  box.addEventListener('click', (e) => { if (e.target === box) box.close(); });
  const refresh = () => { if (count) count.textContent = box.querySelectorAll('.k-it.on').length; };
  const toggle = async (item) => (await tchinPost('/cuisine', { item })).has;
  box.addEventListener('click', async (ev) => {
    const b = ev.target.closest('.k-it');
    if (!b) return;
    try { const has = await toggle(b.dataset.item); b.classList.toggle('on', has); b.setAttribute('aria-pressed', has ? 'true' : 'false'); refresh(); } catch (e) { tchinOups(e); }
  });
  document.getElementById('k-add')?.addEventListener('submit', async (ev) => {
    ev.preventDefault();
    const inp = document.getElementById('k-new');
    const v = inp.value.trim();
    if (!v) return;
    const ex = [...box.querySelectorAll('.k-it')].find((b) => b.dataset.item.toLowerCase() === v.toLowerCase());
    if (ex) { if (!ex.classList.contains('on')) ex.click(); inp.value = ''; return; }
    try {
      if (await toggle(v)) {
        const b = document.createElement('button');
        b.type = 'button'; b.className = 'k-it on'; b.dataset.item = v; b.setAttribute('aria-pressed', 'true'); b.textContent = v;
        document.getElementById('k-other').appendChild(b);
        inp.value = ''; refresh();
      }
    } catch (e) { tchinOups(e); }
  });
})();

// ---------- Lexie speaks (the phone's text-to-speech voice) ----------
(() => {
  if (!document.getElementById('chat') || !('speechSynthesis' in window)) return;
  const synth = window.speechSynthesis;
  let voice = null;
  const pick = () => {
    const vs = synth.getVoices();
    const fr = vs.filter((v) => /^fr/i.test(v.lang));
    voice = fr.find((v) => /fr[-_]CA/i.test(v.lang) && !/male|homme/i.test(v.name)) || fr.find((v) => /fr[-_]CA/i.test(v.lang)) || fr[0] || null;
  };
  pick();
  synth.addEventListener?.('voiceschanged', pick);
  const clean = (t) => t.replace(/[\u{1F300}-\u{1FAFF}\u{2600}-\u{27BF}\u{FE0F}]/gu, '').replace(/\s+/g, ' ').trim();
  let current = null;
  const say = (text, btn) => {
    synth.cancel();
    document.querySelectorAll('.speak.on').forEach((b) => b.classList.remove('on'));
    if (current === btn && btn) { current = null; return; }
    const u = new SpeechSynthesisUtterance(clean(text));
    u.lang = voice?.lang || 'fr-CA';
    if (voice) u.voice = voice;
    const ch = document.getElementById('chat');
    u.rate = Number(ch?.dataset.rate) || 1.05; u.pitch = Number(ch?.dataset.pitch) || 1.15;
    current = btn;
    if (btn) btn.classList.add('on');
    u.onend = u.onerror = () => { btn?.classList.remove('on'); if (current === btn) current = null; };
    synth.speak(u);
  };
  const textOf = (msg) => msg.querySelector('.bubble')?.innerText || '';
  document.addEventListener('click', (ev) => {
    const b = ev.target.closest('.speak');
    if (!b) return;
    say(textOf(b.closest('.msg')), b);
  });
  const auto = document.getElementById('auto-voice');
  const wrap = document.getElementById('auto-voice-wrap');
  if (wrap) wrap.hidden = false;
  try { auto.checked = localStorage.getItem('tchin-voice') === '1'; } catch (_) {}
  auto?.addEventListener('change', () => { try { localStorage.setItem('tchin-voice', auto.checked ? '1' : '0'); } catch (_) {} if (!auto.checked) synth.cancel(); });
  document.addEventListener('lexie-reply', () => {
    if (!auto?.checked) return;
    const all = document.querySelectorAll('#chat .msg.lexie:not(.typing)');
    const last = all[all.length - 1];
    if (last) say(textOf(last), last.querySelector('.speak'));
  });
  window.addEventListener('pagehide', () => synth.cancel());
})();

// ---------- Admin help bubbles (?) ----------
document.addEventListener('click', (ev) => {
  const t = ev.target.closest('.tip');
  document.querySelectorAll('.tip-pop').forEach((p) => { if (!t || p.previousElementSibling !== t) p.remove(); });
  if (!t) return;
  ev.preventDefault();
  if (t.nextElementSibling?.classList.contains('tip-pop')) { t.nextElementSibling.remove(); return; }
  const p = document.createElement('div');
  p.className = 'tip-pop'; p.setAttribute('role', 'tooltip'); p.textContent = t.dataset.tip;
  t.after(p);
});

// ---------- Lexie button of a bottle page: its question is sent right away on the Barmaide page ----------
document.addEventListener('click', (ev) => {
  const a = ev.target.closest('a[href^="/cocktails?say="]');
  if (a) sessionStorage.setItem('tchin-say', new URL(a.href).searchParams.get('say') || '');
});
