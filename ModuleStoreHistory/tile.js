/* Module Store History – Instanz-Kachel (HTML-SDK).
   Größenstufen: mini (1×1) Summe des gewählten Zeitraums, compact (3×2) Rangliste, wide (ab 5×4, maximiert) Verlauf und Rangliste;
   ein Klick auf einen Tag des Verlaufs zeigt in der Rangliste nur diesen Tag.
   Daten: data.days (Datum je Tag, ältester zuerst), data.logged (Archivdaten vorhanden), data.monthly (Store-Wert der letzten
   30 Tage vorhanden), data.modules [{name, total, monthly, d: Downloads je Tag}]. */
(function () {
  'use strict';
  // Workaround Kachel-Visu: Beim Maximieren setzt die Visu die Adresse des vorhandenen iframes neu (anderes margintop).
  // Das erzeugt einen Eintrag im Browserverlauf; „Zurück“ lädt dann nur den alten iframe-Inhalt statt den Dialog zu
  // schließen. Ist dieser Inhalt per Zurück geladen und passt nicht mehr zur Adresse des iframes, gleich weiter zurück.
  try {
    const nav = performance.getEntriesByType('navigation')[0];
    const frame = window.frameElement;
    if (nav && nav.type === 'back_forward' && frame && frame.src && new URL(frame.src, location.href).search !== location.search) {
      history.back();
      return;
    }
  } catch (e) { /* ohne Zugriff auf das iframe: nichts tun */ }

  // Symcon-App (Android): Die App vergrößert die Kachel sonst mit zwei Fingern und verschiebt den Ausschnitt.
  // Nur Gesten mit mehr als einem Finger abfangen, damit Scrollen und Tippen erhalten bleiben.
  const blockPinch = e => { if (e.touches && e.touches.length > 1) e.preventDefault(); };
  document.addEventListener('touchstart', blockPinch, { passive: false, capture: true });
  document.addEventListener('touchmove', blockPinch, { passive: false, capture: true });
  // Symcon-App (Android): Teils zeigt die App nur einen Ausschnitt der Kachel und lässt ihn mit dem Finger verschieben
  // (visualViewport kleiner als das Fenster, offsetTop > 0). Der Inhalt folgt dem Ausschnitt.
  const vv = window.visualViewport;
  if (vv) {
    const follow = () => { document.body.style.transform = (vv.offsetLeft || vv.offsetTop) ? 'translate(' + vv.offsetLeft + 'px,' + vv.offsetTop + 'px)' : ''; };
    vv.addEventListener('scroll', follow);
    vv.addEventListener('resize', follow);
  }

  const cfg = window.MSH_CONFIG || { data: {}, texts: {} };
  const app = document.getElementById('app');
  const storeKey = 'msh-mode-' + (cfg.instance || 0);
  let data = cfg.data || {};
  let size = 'compact';
  let ready = false;
  let mode = null;      // gewählter Zeitraum
  let selected = null;  // Name des im Verlauf gezeigten Moduls, null = alle
  let selectedDay = null; // Datum des im Verlauf gewählten Tages (Rangliste zeigt dann nur ihn), null = Zeitraum

  // Übersetzung über translate() der Visu (locale.json des Moduls), ohne Visu die Texte der Instanz
  const T = key => {
    if (typeof window.translate === 'function') {
      try {
        const text = window.translate(key);
        if (typeof text === 'string' && text !== '') return text;
      } catch (e) { /* ohne Visu */ }
    }
    return (cfg.texts || {})[key] || key;
  };
  const esc = s => String(s === null || s === undefined ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const lang = navigator.language || 'de-DE';
  const num = v => new Intl.NumberFormat(lang).format(v || 0);
  const day = key => {
    const p = String(key).split('-');
    return new Date(Number(p[0]), Number(p[1]) - 1, Number(p[2])).toLocaleDateString(lang, { day: '2-digit', month: '2-digit' });
  };
  const lastSum = (list, count) => (list || []).slice(-count).reduce((a, b) => a + b, 0);

  // Zeiträume: Die Werte aus dem Archiv gibt es nur mit archivierten Variablen, den Store-Wert nur mit den Variablen dafür.
  const MODES = [
    { id: 'd1', label: () => T('Today'), need: 'logged', value: m => lastSum(m.d, 1) },
    { id: 'd1b', label: () => T('Yesterday'), need: 'logged', value: m => (m.d || []).slice(-2, -1)[0] || 0 },
    { id: 'd7', label: () => T('7 days'), need: 'logged', value: m => lastSum(m.d, 7) },
    { id: 'd30', label: () => T('30 days'), need: 'logged', value: m => lastSum(m.d, 30) },
    { id: 'monthly', label: () => T('30 days (Store)'), need: 'monthly', value: m => m.monthly || 0 },
    { id: 'total', label: () => T('Total'), need: null, value: m => m.total || 0 }
  ];
  const modes = () => MODES.filter(m => !m.need || data[m.need]);
  function currentMode() {
    const list = modes();
    let found = list.find(m => m.id === mode);
    if (!found) {
      let stored = null;
      try { stored = localStorage.getItem(storeKey); } catch (e) { /* kein Speicher */ }
      found = list.find(m => m.id === stored) || list.find(m => m.id === 'd30') || list.find(m => m.id === 'monthly') || list[list.length - 1];
      mode = found.id;
    }
    return found;
  }
  function setMode(id) {
    mode = id;
    selectedDay = null;
    try { localStorage.setItem(storeKey, id); } catch (e) { /* kein Speicher */ }
    draw();
  }
  function nextMode() {
    const list = modes();
    setMode(list[(list.findIndex(m => m.id === mode) + 1) % list.length].id);
  }

  // Index des gewählten Tages; nur mit Verlauf (große Kachel, Archivdaten), sonst -1
  function dayIndex() {
    if (selectedDay === null || size !== 'wide' || !data.logged) return -1;
    return (data.days || []).indexOf(selectedDay);
  }

  // Verlauf: Balken je Tag, für alle Module oder das gewählte Modul. Klickbar ist die ganze Spalte eines Tages.
  function chart(modules) {
    const picked = dayIndex();
    const days = data.days || [];
    const shown = modules.filter(m => selected === null || m.name === selected);
    const series = days.map((d, i) => shown.reduce((a, m) => a + ((m.d || [])[i] || 0), 0));
    const max = Math.max(1, ...series);
    const width = 100 / Math.max(1, days.length);
    const bars = series.map((v, i) => {
      const h = v > 0 ? Math.max(2, 100 * v / max) : 1;
      const cls = (v > 0 ? '' : 'zero') + (i === picked ? ' sel' : '');
      return '<rect' + (cls.trim() ? ' class="' + cls.trim() + '"' : '') + ' x="' + (i * width + width * 0.12).toFixed(2) + '" y="' + (100 - h).toFixed(2) + '" width="' + (width * 0.76).toFixed(2) +
        '" height="' + h.toFixed(2) + '"></rect><rect class="hit" data-day="' + esc(days[i]) + '" x="' + (i * width).toFixed(2) + '" y="0" width="' + width.toFixed(2) +
        '" height="100"><title>' + esc(day(days[i]) + ': ' + num(v)) + '</title></rect>';
    }).join('');
    return '<div class="chart' + (picked >= 0 ? ' picked' : '') + '"><div class="title"><span>' + esc(T('Downloads per day')) + '</span><span class="name">' + esc(selected === null ? T('All modules') : selected) +
      '</span><span class="max">max. ' + esc(num(max)) + '</span></div><svg viewBox="0 0 100 100" preserveAspectRatio="none">' + bars +
      '</svg><div class="axis"><span>' + esc(days.length ? day(days[0]) : '') + '</span><span>' + esc(days.length ? day(days[days.length - 1]) : '') + '</span></div></div>';
  }

  function render() {
    const modules = data.modules || [];
    if (!modules.length) return '<div class="empty">' + esc(T('No data yet.')) + '</div>';
    const current = currentMode();
    const picked = dayIndex();
    const value = picked >= 0 ? m => (m.d || [])[picked] || 0 : current.value;
    const ranked = modules.map(m => ({ m: m, v: value(m) })).sort((a, b) => b.v - a.v || a.m.name.localeCompare(b.m.name));
    const sum = ranked.reduce((a, r) => a + r.v, 0);

    if (size === 'mini') {
      return '<div class="big">' + esc(num(sum)) + '</div><div class="label">' + esc(current.label()) + '</div>';
    }
    // Auswahl als Chip-Gruppe (.seg) links in der ersten Zeile. Ein gewählter Tag steht als eigene Gruppe daneben.
    // Kleine Kachel: Nur der gewählte Zeitraum passt in die Zeile, ein Tipp wechselt zum nächsten.
    const chips = size === 'wide'
      ? '<div class="seg">' + modes().map(m => '<button' + (picked < 0 && m.id === current.id ? ' class="on"' : '') + ' data-mode="' + m.id + '">' + esc(m.label()) + '</button>').join('') + '</div>' +
        (picked >= 0 ? '<div class="seg"><button class="on" data-mode="' + current.id + '">' + esc(day(data.days[picked])) + ' ✕</button></div>' : '')
      : '<div class="seg"><button class="on" data-next="1">' + esc(current.label()) + '</button></div>';
    const max = Math.max(1, ranked.length ? ranked[0].v : 1);
    const rows = ranked.map((r, i) => '<div class="row' + (r.m.name === selected ? ' sel' : '') + '" data-name="' + esc(r.m.name) + '"><i style="width:' + (100 * r.v / max).toFixed(1) +
      '%"></i><span class="rank">' + (i + 1) + '</span><span class="name">' + esc(r.m.name) + '</span><span class="val">' + esc(num(r.v)) + '</span></div>').join('');
    return '<div class="head">' + chips + '<span class="sum">Σ <b>' + esc(num(sum)) + '</b></span></div>' +
      (size === 'wide' && data.logged ? chart(modules) : '') + '<div class="list">' + rows + '</div>';
  }

  function draw() {
    // Scrollposition der Rangliste beim Neuzeichnen erhalten
    const list = app.querySelector('.list');
    const scroll = list ? list.scrollTop : 0;
    app.className = 'app size-' + size + (side() ? ' side' : '');
    let html;
    try {
      html = render();
    } catch (e) {
      html = '<div class="empty">' + esc(e.message) + '</div>';
    }
    app.innerHTML = html;
    const fresh = app.querySelector('.list');
    if (fresh) fresh.scrollTop = scroll;
  }

  app.addEventListener('click', event => {
    const chip = event.target.closest('[data-mode]');
    if (chip) return setMode(chip.dataset.mode);
    if (event.target.closest('[data-next]') || size === 'mini') return nextMode();
    const bar = event.target.closest('[data-day]');
    if (bar) {
      const key = bar.getAttribute('data-day');
      selectedDay = selectedDay === key ? null : key;
      return draw();
    }
    const row = event.target.closest('.row');
    if (row) {
      selected = selected === row.dataset.name ? null : row.dataset.name;
      draw();
    }
  });

  // Überschrift der Kachel: Die Visu übergibt margintop (mit Titel > 15) und legt den Titel über die Kachel
  try {
    const top = Number(new URLSearchParams(location.search).get('margintop'));
    if (top > 15) {
      document.documentElement.style.setProperty('--title-space', (top - 15) + 'px');
      document.documentElement.style.setProperty('--corner', '0px');
    }
  } catch (e) { /* ohne Angabe: kein Titel */ }

  // Größenstufe nach der Größe der Kachel; neu gezeichnet wird nur beim Wechsel der Stufe.
  // Abweichung von den Standardschwellen (wide ab 560 × 300, full ab 880 × 520): wide gilt schon ab 460 × 360, weil die
  // Rangliste wenig Breite braucht, Verlauf und Rangliste übereinander aber mehr Höhe. Eine Stufe full gibt es nicht,
  // maximiert zeigt die Kachel denselben Aufbau mit mehr Platz für die Rangliste.
  // Breit und flach (ab 560 × 200, z.B. maximiert am Handy im Querformat) gilt ebenfalls wide; Verlauf und Rangliste
  // stehen dann nebeneinander (Klasse side), weil die Höhe für beide übereinander nicht reicht.
  const stage = (w, h) => (w < 250 || h < 160) ? 'mini' : ((w >= 460 && h >= 360) || (w >= 560 && h >= 200)) ? 'wide' : 'compact';
  const side = () => size === 'wide' && window.innerHeight < 360;
  new ResizeObserver(() => {
    const s = stage(window.innerWidth, window.innerHeight);
    if (s !== size) {
      size = s;
      if (ready) draw();
    } else if (ready) {
      app.classList.toggle('side', side());
    }
  }).observe(document.documentElement);

  // Nachrichten der Instanz (UpdateVisualizationValue): state = neue Daten
  window.handleMessage = raw => {
    let msg;
    try { msg = typeof raw === 'string' ? JSON.parse(raw) : raw; } catch (e) { return; }
    if (!msg || msg.type !== 'state') return;
    data = msg.data || {};
    if (ready) draw(); else firstDraw();
  };
  // Erstes Zeichnen: In der Visu erst nach der Antwort auf TileReload (translateHTML wirkt nur beim ersten Laden),
  // ohne Visu (z.B. Vorschau) bzw. ohne Antwort nach 2 s aus den eingebetteten Daten.
  function firstDraw() {
    if (ready) return;
    ready = true;
    size = stage(window.innerWidth, window.innerHeight);
    draw();
  }
  setTimeout(() => {
    if (typeof window.requestAction !== 'function') {
      firstDraw();
      return;
    }
    try { requestAction('TileReload', true); } catch (e) { /* außerhalb von Symcon */ }
    setTimeout(firstDraw, 2000);
  }, 0);
})();
