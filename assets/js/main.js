/* fabulousteaching – kleine Helfer */
(function () {
  'use strict';
  document.documentElement.classList.remove('no-js');

  // ---------- Menü auf dem Handy ----------
  var knopf = document.querySelector('.menue-knopf');
  var menue = document.getElementById('hauptmenue');
  if (knopf && menue) {
    var schliessen = function () {
      knopf.setAttribute('aria-expanded', 'false');
      menue.classList.remove('offen');
    };
    knopf.addEventListener('click', function () {
      var offen = knopf.getAttribute('aria-expanded') === 'true';
      knopf.setAttribute('aria-expanded', String(!offen));
      menue.classList.toggle('offen', !offen);
    });
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && menue.classList.contains('offen')) { schliessen(); knopf.focus(); }
    });
    window.matchMedia('(min-width: 1101px)').addEventListener('change', function (m) { if (m.matches) schliessen(); });
  }

  // ---------- Schatten unter der Kopfzeile beim Scrollen ----------
  var kopf = document.querySelector('.kopf');
  if (kopf) {
    var pruefen = function () { kopf.classList.toggle('gescrollt', window.scrollY > 8); };
    window.addEventListener('scroll', pruefen, { passive: true });
    pruefen();
  }

  // ---------- «Bald da»-Fenster mit Konfetti (z. B. Teilmal noch nicht offen) ----------
  var konfetti = function (dialog) {
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
    var karte = dialog.querySelector('.bald-karte');
    if (!karte || !karte.animate) return;
    var r = karte.getBoundingClientRect();
    var zeichen = ['×', ':', '+', '=', '×', ':', '●', '■'];
    var farben = ['#0F766E', '#0E7490', '#FF6B4A', '#FFC233', '#ffffff'];
    for (var i = 0; i < 44; i++) {
      var s = document.createElement('span');
      s.className = 'bald-konfetti';
      s.textContent = zeichen[i % zeichen.length];
      s.style.color = farben[i % farben.length];
      s.style.fontSize = (14 + Math.random() * 22) + 'px';
      s.style.textShadow = '0 1px 0 rgba(0,0,0,.25)';
      dialog.appendChild(s);
      var x0 = r.left + r.width / 2, y0 = r.top + 70;
      var winkel = Math.random() * Math.PI * 2, weite = 120 + Math.random() * 260;
      var x1 = x0 + Math.cos(winkel) * weite, y1 = y0 + Math.sin(winkel) * weite * 0.7 - 80;
      var drehung = (Math.random() * 720 - 360) + 'deg';
      var a = s.animate([
        { transform: 'translate(' + x0 + 'px,' + y0 + 'px) scale(.2) rotate(0deg)', opacity: 1 },
        { transform: 'translate(' + x1 + 'px,' + y1 + 'px) scale(1) rotate(' + drehung + ')', opacity: 1, offset: 0.45 },
        { transform: 'translate(' + x1 + 'px,' + (y1 + 260) + 'px) scale(.9) rotate(' + drehung + ')', opacity: 0 }
      ], { duration: 1400 + Math.random() * 900, easing: 'cubic-bezier(.15,.7,.4,1)', delay: 120 + Math.random() * 160 });
      a.onfinish = (function (el) { return function () { el.remove(); }; })(s);
    }
  };
  Array.prototype.slice.call(document.querySelectorAll('[data-bald]')).forEach(function (knopf) {
    var dialog = document.getElementById(knopf.getAttribute('data-bald'));
    if (!dialog) return;
    var schliessen = function () {
      if (!dialog.open || dialog.classList.contains('zu')) return;
      dialog.classList.add('zu');
      setTimeout(function () { dialog.classList.remove('zu'); dialog.close ? dialog.close() : dialog.removeAttribute('open'); }, 220);
    };
    if (!dialog.dataset.verbunden) {
      dialog.dataset.verbunden = '1';
      Array.prototype.slice.call(dialog.querySelectorAll('[data-schliessen]')).forEach(function (b) { b.addEventListener('click', schliessen); });
      dialog.addEventListener('click', function (e) { if (e.target === dialog) schliessen(); }); // Klick neben die Karte
      dialog.addEventListener('cancel', function (e) { e.preventDefault(); schliessen(); }); // Esc
    }
    knopf.addEventListener('click', function () {
      if (dialog.showModal) dialog.showModal(); else dialog.setAttribute('open', '');
      konfetti(dialog);
      var ok = dialog.querySelector('.bald-ok');
      if (ok) ok.focus({ preventScroll: true });
    });
  });

  // ---------- Verschlossene Labortür: Antippen lässt sie rütteln und zeigt das Schild ----------
  Array.prototype.slice.call(document.querySelectorAll('.labortuer.ist-zu')).forEach(function (tuer) {
    tuer.addEventListener('click', function () {
      tuer.classList.remove('wackelt');
      void tuer.offsetWidth; // Animation neu starten
      tuer.classList.add('wackelt', 'zeigt');
    });
  });

  // ---------- Übungslabor: Fach wählen ----------
  var ulFaecher = Array.prototype.slice.call(document.querySelectorAll('.ul-fach'));
  var ulBereiche = Array.prototype.slice.call(document.querySelectorAll('.ul-bereich'));
  if (ulFaecher.length && ulBereiche.length) {
    var ulZeigen = function (scrollen) {
      var id = decodeURIComponent(window.location.hash.slice(1));
      var ziel = null;
      ulBereiche.forEach(function (b) { b.hidden = b.id !== id; if (b.id === id) ziel = b; });
      ulFaecher.forEach(function (f) { f.setAttribute('aria-current', String(!!ziel && f.getAttribute('data-fach') === id)); });
      if (ziel && scrollen) ziel.scrollIntoView({ behavior: 'smooth', block: 'start' });
    };
    ulFaecher.forEach(function (f) {
      f.addEventListener('click', function (e) {
        e.preventDefault();
        window.history.replaceState(null, '', '#' + f.getAttribute('data-fach'));
        ulZeigen(true);
      });
    });
    window.addEventListener('hashchange', function () { ulZeigen(true); });
    ulZeigen(false);
  }

  // ---------- Warenkorb: «In den Warenkorb» ohne Seitenwechsel (Cookie ft_korb mit Material-IDs) ----------
  var korbLesen = function () {
    var m = document.cookie.match(/(?:^|;\s*)ft_korb=([^;]*)/);
    return m && m[1] ? decodeURIComponent(m[1]).split('.').filter(function (id) { return /^[a-z0-9]{4,32}$/.test(id); }) : [];
  };
  var korbSchreiben = function (ids) {
    var sicher = location.protocol === 'https:' ? '; secure' : '';
    document.cookie = 'ft_korb=' + ids.join('.') + '; path=/; max-age=' + (ids.length ? 2592000 : 0) + '; samesite=lax' + sicher;
  };
  var korbZahlZeigen = function (anzahl) {
    Array.prototype.forEach.call(document.querySelectorAll('[data-korb-zahl]'), function (el) {
      el.textContent = anzahl;
      el.hidden = !anzahl;
      el.classList.remove('hupf'); void el.offsetWidth; el.classList.add('hupf');
    });
  };
  var korbMeldung = function (text) {
    var box = document.querySelector('.korb-toast');
    if (!box) {
      box = document.createElement('div');
      box.className = 'korb-toast';
      box.setAttribute('role', 'status');
      document.body.appendChild(box);
    }
    var wirt = document.querySelector('dialog[open]') || document.body;
    if (box.parentNode !== wirt) wirt.appendChild(box);
    box.innerHTML = '';
    var span = document.createElement('span'); span.textContent = text;
    var link = document.createElement('a'); link.href = 'warenkorb.php'; link.textContent = 'Zum Warenkorb';
    box.appendChild(span); box.appendChild(link);
    box.classList.add('sichtbar');
    clearTimeout(korbMeldung.t);
    korbMeldung.t = setTimeout(function () { box.classList.remove('sichtbar'); }, 3500);
  };
  var korbMarkieren = function (knopf) {
    knopf.classList.add('im-korb');
    knopf.innerHTML = '<svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/></svg> Im Warenkorb';
  };
  window.ftKorbPruefen = function (wurzel) {
    var ids = korbLesen();
    Array.prototype.forEach.call((wurzel || document).querySelectorAll('.korb-knopf'), function (knopf) {
      if (ids.indexOf(knopf.getAttribute('data-id')) !== -1) korbMarkieren(knopf);
    });
  };
  window.ftKorbPruefen(document);
  document.addEventListener('submit', function (e) {
    var form = e.target;
    if (!form.classList || !form.classList.contains('korb-form')) return;
    var knopf = form.querySelector('.korb-knopf');
    if (!knopf) return;
    e.preventDefault();
    if (knopf.classList.contains('im-korb')) { location.href = 'warenkorb.php'; return; }
    var ids = korbLesen();
    var id = knopf.getAttribute('data-id');
    if (ids.indexOf(id) === -1) ids.push(id);
    korbSchreiben(ids);
    korbMarkieren(knopf);
    korbZahlZeigen(ids.length);
    korbMeldung('«' + (form.getAttribute('data-titel') || 'Material') + '» liegt im Warenkorb.');
  });

  // ---------- Bestellung: auf die Bestätigung der Zahlung warten ----------
  var warten = document.querySelector('[data-zahlung-warten]');
  if (warten) {
    setTimeout(function () { location.replace(warten.getAttribute('data-zahlung-warten')); }, 4000);
  }

  // ---------- Quittung drucken ----------
  Array.prototype.forEach.call(document.querySelectorAll('[data-drucken]'), function (k) {
    k.addEventListener('click', function () { window.print(); });
  });

  // ---------- Filter bei den Unterrichtsmaterialien ----------
  var raster = document.getElementById('raster');
  if (!raster) return;

  var karten = Array.prototype.slice.call(raster.querySelectorAll('.mat-kachel'));
  var fachKnoepfe = Array.prototype.slice.call(document.querySelectorAll('.reiter-tab'));
  var innen = document.querySelector('.reiter-inhalt');
  var suchfeld = document.getElementById('suchfeld');
  var zahl = document.getElementById('treffer-zahl');
  var leer = document.getElementById('leer');
  var zurueck = document.getElementById('filter-zurueck');
  var fachLeiste = document.querySelector('.fach-leiste');
  var fachKnopf = document.querySelector('.fach-leiste-knopf');
  var fachAktuell = document.getElementById('fach-aktuell');
  var inhaltTitel = document.getElementById('inhalt-titel');

  var url = new URLSearchParams(window.location.search);
  function klassenAus(text) {
    return (text || '').split(/[\s,]+/).filter(function (x) { return /^[0-9]$/.test(x); }).map(Number);
  }
  var zustand = {
    fach: url.get('fach') || '',
    thema: url.get('thema') || '',
    suche: url.get('suche') || '',
    klassen: klassenAus(url.get('klasse'))
  };
  var leisten = Array.prototype.slice.call(document.querySelectorAll('[data-themen-leiste]'));
  // zweite Ebene (z. B. «Schall und Licht» → «Schall», «Licht»): eine Leiste pro übergeordneter Unterkategorie
  var unterLeisten = Array.prototype.slice.call(document.querySelectorAll('[data-unter-leiste]'));
  function chipInfo(b) {
    return { schluessel: b.getAttribute('data-thema'), name: b.querySelector('.thema-name').textContent, eltern: b.getAttribute('data-eltern') || '', knopf: b };
  }
  var klassenFilter = document.querySelector('[data-klassen-filter]');
  var klassenKnoepfe = klassenFilter ? Array.prototype.slice.call(klassenFilter.querySelectorAll('[data-klasse]')) : [];
  var klassenAlle = klassenFilter ? klassenFilter.querySelector('[data-klassen-alle]') : null;
  function themenVon(k) { return ' ' + (k.getAttribute('data-themen') || '') + ' '; }
  function hatThema(k, fach, thema) { return themenVon(k).indexOf(' ' + fach + '/' + thema + ' ') !== -1; }
  function hatFach(k, fach) { return (' ' + (k.getAttribute('data-fach') || '') + ' ').indexOf(' ' + fach + ' ') !== -1; }
  // Unterkategorie eines Fachs oder – in einer Sammlung wie «Spiele» – ein Fach
  function passtZu(k, leiste, t) { return leiste.getAttribute('data-art') === 'faecher' ? hatFach(k, t) : hatThema(k, zustand.fach, t); }
  function passtKlasse(k) {
    if (!zustand.klassen.length) return true;
    var eigene = klassenAus(k.getAttribute('data-klassen'));
    return zustand.klassen.some(function (n) { return eigene.indexOf(n) !== -1; });
  }
  if (suchfeld) suchfeld.value = zustand.suche;

  // Reihenfolge: in einem Fach nach dem Platz aus data-rang (thematisch geordnet),
  // sonst nach Fach (wie die Reiter) und dort nach dem Platz
  var anfang = new Map();
  karten.forEach(function (k, i) { anfang.set(k, i); });
  var faecherReihe = fachKnoepfe.filter(function (b) { return b.getAttribute('data-fach') && !b.classList.contains('reiter-sammlung'); })
    .map(function (b) { return { schluessel: b.getAttribute('data-fach'), name: (b.querySelector('.reiter-name') || b).textContent.trim() }; });
  function ordnen() {
    var wert = new Map();
    karten.forEach(function (k) {
      var r = Object.create(null);
      (k.getAttribute('data-rang') || '').split(' ').forEach(function (x) {
        var i = x.lastIndexOf(':');
        if (i > 0) r[x.slice(0, i)] = Number(x.slice(i + 1));
      });
      var heim = faecherReihe.map(function (f) { return f.schluessel; }).filter(function (f) { return f in r; });
      if (zustand.fach in r) wert.set(k, [0, r[zustand.fach]]);
      else if (heim.length) wert.set(k, [1 + faecherReihe.findIndex(function (f) { return f.schluessel === heim[0]; }), r[heim[0]]]);
      else wert.set(k, [1e9, 0]);
    });
    karten.sort(function (a, b) {
      var x = wert.get(a), y = wert.get(b);
      return (x[0] - y[0]) || (x[1] - y[1]) || (anfang.get(a) - anfang.get(b));
    });
  }

  function anwenden(urlAktualisieren) {
    if (urlAktualisieren && innen) innen.scrollTop = 0; // andere Auswahl: Materialien von oben
    var begriffe = zustand.suche.toLowerCase().trim().split(/\s+/).filter(Boolean);
    var sichtbar = 0;
    ordnen();

    var leiste = null;
    leisten.forEach(function (l) { var an = l.getAttribute('data-themen-leiste') === zustand.fach; l.hidden = !an; if (an) leiste = l; });
    var unter = leiste ? unterLeisten.filter(function (u) { return u.getAttribute('data-unter-leiste').split('/')[0] === zustand.fach; }) : [];
    var themen = leiste ? Array.prototype.map.call(leiste.querySelectorAll('[data-thema]:not([data-thema=""])'), chipInfo) : []; // oberste Ebene
    var kinder = [];
    unter.forEach(function (u) { kinder = kinder.concat(Array.prototype.map.call(u.querySelectorAll('[data-eltern]'), chipInfo)); });
    var gewaehlt = themen.concat(kinder).filter(function (t) { return t.schluessel === zustand.thema; })[0] || null;
    if (!gewaehlt) zustand.thema = '';
    var eltern = gewaehlt ? (gewaehlt.eltern || gewaehlt.schluessel) : ''; // oberste Ebene der Wahl
    var elternInfo = themen.filter(function (t) { return t.schluessel === eltern; })[0] || null;
    var unterKinder = kinder.filter(function (t) { return t.eltern === eltern; });
    unterLeisten.forEach(function (u) { u.hidden = unter.indexOf(u) === -1 || u.getAttribute('data-unter-leiste') !== zustand.fach + '/' + eltern; });

    var imFach = []; // passen zu Fach, Suche und Klassenstufe (für die Zahlen der Unterkategorien)
    var ohneFach = []; // passen zu Suche und Klassenstufe (für die Zahlen bei den Fächern)
    karten.forEach(function (k) {
      var text = k.getAttribute('data-suche') || '';
      var passt = begriffe.every(function (b) { return text.indexOf(b) !== -1; }) && passtKlasse(k);
      if (passt) ohneFach.push(k);
      passt = passt && (!zustand.fach || hatFach(k, zustand.fach));
      if (passt) imFach.push(k);
      if (passt && zustand.thema && leiste) passt = passtZu(k, leiste, zustand.thema);
      k.hidden = !passt;
      if (passt) sichtbar++;
    });

    // Zahlen bei den Fächern (mit Suche und Klassenstufe)
    fachKnoepfe.forEach(function (b) {
      var f = b.getAttribute('data-fach');
      var z = b.querySelector('.reiter-zahl');
      if (z) z.textContent = f ? ohneFach.filter(function (k) { return hatFach(k, f); }).length : ohneFach.length;
    });
    // Klassenstufen: gewählte Knöpfe
    klassenKnoepfe.forEach(function (b) {
      b.setAttribute('aria-pressed', String(zustand.klassen.indexOf(Number(b.getAttribute('data-klasse'))) !== -1));
    });
    if (klassenAlle) klassenAlle.hidden = !zustand.klassen.length;

    // Unterkategorien: Zahlen, gewählter Knopf (oben: die übergeordnete bleibt gewählt, auch wenn eine genauere gewählt ist)
    if (leiste) {
      var chips = Array.prototype.slice.call(leiste.querySelectorAll('[data-thema]'));
      unter.forEach(function (u) { chips = chips.concat(Array.prototype.slice.call(u.querySelectorAll('[data-thema]'))); });
      chips.forEach(function (b) {
        var t = b.getAttribute('data-thema');
        var n = t ? imFach.filter(function (k) { return passtZu(k, leiste, t); }).length : imFach.length;
        b.querySelector('.thema-zahl').textContent = n;
        b.setAttribute('aria-pressed', String(b.closest('[data-unter-leiste]') ? t === zustand.thema : t === eltern));
        b.classList.toggle('ist-leer', n === 0);
      });
    }
    var passtLeiste = function (k, t) { return passtZu(k, leiste, t); };
    if (leiste && !zustand.thema) gruppieren(themen, passtLeiste, null);
    else if (leiste && gewaehlt && !gewaehlt.eltern && unterKinder.length) gruppieren(unterKinder, passtLeiste, elternInfo);
    else if (!zustand.fach && faecherReihe.length > 1) gruppieren(faecherReihe, hatFach, null, 'data-fach-sprung'); // «Alle Fächer»: nach Fach
    else gruppieren(null);

    fachKnoepfe.forEach(function (b) {
      var aktiv = b.getAttribute('data-fach') === zustand.fach;
      b.setAttribute('aria-pressed', String(aktiv));
      var name = (b.querySelector('.reiter-name') || b).textContent.trim();
      if (aktiv && fachAktuell) fachAktuell.textContent = name;
      if (aktiv && inhaltTitel) {
        inhaltTitel.textContent = name + (elternInfo ? ' · ' + elternInfo.name : '') + (gewaehlt && gewaehlt.eltern ? ' · ' + gewaehlt.name : '');
      }
    });
    if (zahl) zahl.textContent = sichtbar;
    if (zahl && zahl.nextSibling) zahl.nextSibling.textContent = sichtbar === 1 ? ' Material' : ' Materialien';
    if (leer) leer.hidden = sichtbar !== 0;

    if (urlAktualisieren) {
      var p = new URLSearchParams();
      if (zustand.fach) p.set('fach', zustand.fach);
      if (zustand.thema) p.set('thema', zustand.thema);
      if (zustand.klassen.length) p.set('klasse', zustand.klassen.slice().sort().join(','));
      if (zustand.suche.trim()) p.set('suche', zustand.suche.trim());
      var neu = window.location.pathname + (p.toString() ? '?' + p.toString() : '');
      window.history.replaceState(null, '', neu);
    }
  }

  // Fach mit Unterkategorien, «Alle» gewählt: Kacheln nach Unterkategorie geordnet, mit Zwischentiteln
  // (ein Material in mehreren Unterkategorien steht bei der ersten; mit dem Filter erscheint es überall).
  // Übergeordnete gewählt (rest = sie selbst): nach den genaueren geordnet; was zu mehreren passt
  // (z. B. Schall und Licht), steht am Schluss unter ihrem Namen. «Alle Fächer»: nach Fach (beim ersten).
  function gruppieren(themen, passt, rest, sprung) {
    Array.prototype.forEach.call(raster.querySelectorAll('.themen-titel'), function (h) { h.remove(); });
    if (!themen || !themen.length) {
      karten.forEach(function (k) { raster.appendChild(k); }); // geordnet (siehe ordnen)
      return;
    }
    var gruppen = themen.map(function (t) { return { t: t, karten: [] }; });
    var weitere = [], versteckt = [];
    karten.forEach(function (k) {
      if (k.hidden) { versteckt.push(k); return; }
      var passend = gruppen.filter(function (g) { return passt(k, g.t.schluessel); });
      var g = rest ? (passend.length === 1 ? passend[0] : null) : passend[0];
      (g ? g.karten : weitere).push(k);
    });
    if (weitere.length) gruppen.push({ t: { schluessel: '', name: rest ? rest.name : 'Weitere' }, karten: weitere });
    gruppen.forEach(function (g) {
      if (!g.karten.length) return;
      var h = document.createElement('h3');
      h.className = 'themen-titel';
      if (g.t.schluessel) {
        var b = document.createElement('button');
        b.type = 'button';
        b.setAttribute(sprung || 'data-thema-sprung', g.t.schluessel);
        b.textContent = g.t.name;
        h.appendChild(b);
      } else {
        h.appendChild(document.createTextNode(g.t.name));
      }
      var z = document.createElement('span');
      z.textContent = g.karten.length;
      h.appendChild(z);
      raster.appendChild(h);
      g.karten.forEach(function (k) { raster.appendChild(k); });
    });
    versteckt.forEach(function (k) { raster.appendChild(k); });
  }
  leisten.concat(unterLeisten).forEach(function (l) {
    l.addEventListener('click', function (e) {
      var b = e.target.closest('[data-thema]');
      if (!b) return;
      zustand.thema = b.getAttribute('data-thema');
      anwenden(true);
    });
  });
  raster.addEventListener('click', function (e) {
    var b = e.target.closest && e.target.closest('[data-thema-sprung], [data-fach-sprung]');
    if (!b) return;
    if (b.hasAttribute('data-fach-sprung')) { zustand.fach = b.getAttribute('data-fach-sprung'); zustand.thema = ''; }
    else zustand.thema = b.getAttribute('data-thema-sprung');
    anwenden(true);
    var l = leisten.filter(function (x) { return !x.hidden; })[0];
    if (l) l.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
  });

  fachKnoepfe.forEach(function (b) {
    b.addEventListener('click', function () {
      zustand.fach = b.getAttribute('data-fach'); zustand.thema = ''; anwenden(true);
      if (fachLeiste) { fachLeiste.classList.remove('offen'); if (fachKnopf) fachKnopf.setAttribute('aria-expanded', 'false'); }
    });
  });
  if (suchfeld) {
    suchfeld.addEventListener('input', function () { zustand.suche = suchfeld.value; anwenden(true); });
  }
  klassenKnoepfe.forEach(function (b) {
    b.addEventListener('click', function () {
      var n = Number(b.getAttribute('data-klasse'));
      var i = zustand.klassen.indexOf(n);
      if (i === -1) zustand.klassen.push(n); else zustand.klassen.splice(i, 1);
      anwenden(true);
    });
  });
  if (klassenAlle) klassenAlle.addEventListener('click', function () { zustand.klassen = []; anwenden(true); });
  if (zurueck) {
    zurueck.addEventListener('click', function () {
      zustand = { fach: '', thema: '', suche: '', klassen: [] };
      if (suchfeld) suchfeld.value = '';
      anwenden(true);
    });
  }

  // Handy: Fächerliste auf- und zuklappen
  if (fachKnopf && fachLeiste) {
    fachKnopf.addEventListener('click', function () {
      var offen = fachLeiste.classList.toggle('offen');
      fachKnopf.setAttribute('aria-expanded', String(offen));
    });
  }

  document.addEventListener('materialien-geaendert', function () { anwenden(false); }); // z. B. nach «Verschieben»
  anwenden(false);
})();

// ---------- Material anklicken: Details im Fenster ----------
(function () {
  var fenster = document.getElementById('detail-fenster');
  var raster = document.getElementById('raster');
  if (!fenster || !raster || typeof fenster.showModal !== 'function') return; // sonst normale Seite material.php
  var inhalt = fenster.querySelector('[data-detail-inhalt]');
  var ausloeser = null;
  var anfrage = 0;
  var yVorher = 0; // Stelle der Seite beim Öffnen – nach dem Schliessen wieder genau dort

  function schliessen() { if (fenster.open) fenster.close(); }

  raster.addEventListener('click', function (e) {
    var kachel = e.target.closest('.mat-kachel');
    if (!kachel || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
    e.preventDefault();
    ausloeser = kachel;
    oeffnen(kachel.getAttribute('href'), kachel.getAttribute('data-id'));
  });
  // Im Fenster: Links zu anderen Materialien (Paketinhalt, «Auch im Paket») im selben Fenster öffnen
  inhalt.addEventListener('click', function (e) {
    var a = e.target.closest && e.target.closest('a[href^="material.php?id="]');
    if (!a || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
    e.preventDefault();
    oeffnen(a.getAttribute('href'), '');
  });

  function oeffnen(href, id) {
    var nr = ++anfrage;
    inhalt.innerHTML = '<p class="detail-laden">Wird geladen …</p>';
    if (!fenster.open) {
      yVorher = window.scrollY;
      fenster.showModal();
      history.pushState({ ftDetail: id || href }, '');
    }
    fetch(href + '&fenster=1', { credentials: 'same-origin' })
      .then(function (r) { if (!r.ok && r.status !== 404) throw new Error(r.status); return r.text(); })
      .then(function (html) {
        if (nr !== anfrage) return;
        inhalt.innerHTML = html;
        if (window.ftKorbPruefen) window.ftKorbPruefen(inhalt);
        var titel = inhalt.querySelector('.detail-titel');
        if (titel) { fenster.setAttribute('aria-label', titel.textContent); }
        inhalt.scrollTop = 0;
        fenster.scrollTop = 0;
      })
      .catch(function () { location.href = href; });
  }

  fenster.addEventListener('click', function (e) {
    if (e.target === fenster || e.target.closest('[data-detail-zu]')) schliessen(); // Klick neben das Fenster oder auf ×
  });
  fenster.addEventListener('close', function () {
    anfrage++;
    var y = yVorher;
    function hinstellen() { window.scrollTo({ top: y, behavior: 'instant' }); }
    if (history.state && history.state.ftDetail) {
      // Der Browser würde beim Zurück eine alte Position wiederherstellen (z. B. ganz oben) – an der Stelle bleiben
      window.addEventListener('popstate', function () { hinstellen(); requestAnimationFrame(hinstellen); }, { once: true });
      history.back();
    }
    hinstellen();
    requestAnimationFrame(hinstellen);
    if (ausloeser) ausloeser.focus({ preventScroll: true });
  });
  window.addEventListener('popstate', schliessen); // «Zurück» auf dem Handy schliesst das Fenster

  // Nach dem Bearbeiten (…?zeige=ID): das Material gleich wieder öffnen
  var zeige = new URLSearchParams(location.search).get('zeige');
  if (zeige) {
    window.ftZeige = zeige;
    var rest = new URLSearchParams(location.search);
    rest.delete('zeige');
    history.replaceState(history.state, '', location.pathname + (rest.toString() ? '?' + rest.toString() : '') + location.hash);
    var k = Array.prototype.find.call(raster.querySelectorAll('.mat-kachel'), function (x) { return x.getAttribute('data-id') === zeige; });
    if (k) {
      k.scrollIntoView({ block: 'center', behavior: 'instant' }); // sofort, sonst bricht das Fenster das Scrollen ab
      k.click();
    }
  }
})();

// ---------- Für Administratoren: Stift auf der Kachel öffnet direkt das Bearbeiten ----------
document.addEventListener('click', function (e) {
  var stift = e.target.closest && e.target.closest('[data-bearbeiten]');
  if (!stift) return;
  e.preventDefault();
  e.stopPropagation(); // nicht das Detailfenster öffnen
  var ziel = stift.getAttribute('data-bearbeiten');
  if (e.metaKey || e.ctrlKey) window.open(ziel, '_blank'); else location.href = ziel;
}, true);

// ---------- Für Administratoren: Material auf der Kachel verschieben (Fächer und Unterkategorien) ----------
(function () {
  var fenster = document.getElementById('verschieben-fenster');
  if (!fenster || typeof fenster.showModal !== 'function') return;
  var form = fenster.querySelector('[data-verschieben-form]');
  var fehler = fenster.querySelector('[data-verschieben-fehler]');
  var name = fenster.querySelector('[data-verschieben-name]');
  var speichern = form.querySelector('button[type=submit]');
  var kachel = null;
  function alle(sel) { return Array.prototype.slice.call(form.querySelectorAll(sel)); }
  function themenZeigen() {
    alle('[data-themen-fach]').forEach(function (b) {
      var f = form.querySelector('input[name="faecher[]"][value="' + b.getAttribute('data-themen-fach') + '"]');
      b.hidden = !(f && f.checked);
    });
  }
  // Steht alles, was die Kachel jetzt braucht, schon auf der Seite (Reiter, Unterkategorien)? Sonst neu laden.
  function passtAufSeite(k) {
    var faecher = (k.getAttribute('data-fach') || '').split(' ').filter(Boolean);
    var ok = faecher.every(function (f) { return document.querySelector('.reiter-tab[data-fach="' + f + '"]'); });
    (k.getAttribute('data-themen') || '').split(' ').filter(Boolean).forEach(function (t) {
      var teil = t.split('/');
      var da = document.querySelector('[data-themen-leiste="' + teil[0] + '"] [data-thema="' + teil[1] + '"], [data-unter-leiste^="' + teil[0] + '/"] [data-thema="' + teil[1] + '"]');
      if (!da) ok = false;
    });
    faecher.forEach(function (s) { // in einer Sammlung (z. B. «Spiele»): ein Reiter pro Fach
      var leiste = document.querySelector('[data-themen-leiste="' + s + '"][data-art="faecher"]');
      var tab = document.querySelector('.reiter-tab.reiter-sammlung[data-fach="' + s + '"]');
      if (!tab) return;
      faecher.forEach(function (f) {
        if (f === s || document.querySelector('.reiter-tab.reiter-sammlung[data-fach="' + f + '"]')) return;
        if (!leiste || !leiste.querySelector('[data-thema="' + f + '"]')) ok = false;
      });
    });
    return ok;
  }
  function zu() { if (fenster.open) fenster.close(); }

  document.addEventListener('click', function (e) {
    var knopf = e.target.closest && e.target.closest('[data-verschieben]');
    if (!knopf) return;
    e.preventDefault();
    e.stopPropagation(); // nicht das Detailfenster öffnen
    kachel = knopf.closest('.mat-kachel');
    var faecher = ' ' + (kachel.getAttribute('data-fach') || '') + ' ';
    var themen = ' ' + (kachel.getAttribute('data-themen') || '') + ' ';
    form.elements.id.value = knopf.getAttribute('data-verschieben');
    name.textContent = (kachel.querySelector('.mat-titel') || {}).textContent || '';
    alle('input[name="faecher[]"]').forEach(function (c) { c.checked = faecher.indexOf(' ' + c.value + ' ') !== -1; });
    alle('input[name="themen[]"]').forEach(function (c) { c.checked = themen.indexOf(' ' + c.value + ' ') !== -1; });
    fehler.hidden = true;
    speichern.disabled = false;
    themenZeigen();
    fenster.showModal();
  }, true);
  alle('[data-verschieben-zu]').forEach(function (b) { b.addEventListener('click', zu); });
  fenster.addEventListener('click', function (e) { if (e.target === fenster) zu(); }); // Klick neben das Fenster
  form.addEventListener('change', function (e) {
    var t = e.target;
    if (t.name === 'faecher[]') themenZeigen();
    if (t.name !== 'themen[]') return;
    // zweite Ebene gewählt → übergeordnete auch; übergeordnete abgewählt → genauere auch
    if (t.checked && t.getAttribute('data-eltern')) {
      var oben = form.querySelector('input[name="themen[]"][value="' + t.getAttribute('data-eltern') + '"]');
      if (oben) oben.checked = true;
    }
    if (!t.checked) alle('input[name="themen[]"][data-eltern="' + t.value + '"]').forEach(function (k) { k.checked = false; });
  });
  form.addEventListener('submit', function (e) {
    e.preventDefault();
    if (!form.querySelector('input[name="faecher[]"]:checked')) {
      fehler.textContent = 'Bitte wähle mindestens ein Fach.'; fehler.hidden = false; return;
    }
    speichern.disabled = true;
    fetch(form.action, { method: 'POST', body: new FormData(form), credentials: 'same-origin' })
      .then(function (r) { return r.json().catch(function () { return { ok: false, fehler: 'Antwort des Servers unklar. Bitte die Seite neu laden.' }; }); })
      .then(function (j) {
        speichern.disabled = false;
        if (!j.ok) { fehler.textContent = j.fehler || 'Speichern hat nicht geklappt.'; fehler.hidden = false; return; }
        // die Kachel bleibt dasselbe Element (der Filter kennt sie), bekommt aber Inhalt und Angaben der neuen
        var neu = document.createElement('div');
        neu.innerHTML = j.kachel.trim();
        neu = neu.firstElementChild;
        Array.prototype.slice.call(kachel.attributes).forEach(function (a) { if (!neu.hasAttribute(a.name)) kachel.removeAttribute(a.name); });
        Array.prototype.slice.call(neu.attributes).forEach(function (a) { kachel.setAttribute(a.name, a.value); });
        kachel.innerHTML = neu.innerHTML;
        // die übrigen Kacheln rücken in der thematischen Reihenfolge nach
        if (j.raenge) Array.prototype.forEach.call(document.querySelectorAll('#raster .mat-kachel'), function (k) {
          var r = j.raenge[k.getAttribute('data-id')];
          if (r) k.setAttribute('data-rang', r); else if (k !== kachel) k.removeAttribute('data-rang');
        });
        zu();
        if (!passtAufSeite(kachel)) { location.reload(); return; }
        document.dispatchEvent(new CustomEvent('materialien-geaendert'));
        meldung('Verschoben: ' + j.ziel);
      }, function () {
        speichern.disabled = false;
        fehler.textContent = 'Keine Verbindung zum Server. Bitte noch einmal versuchen.'; fehler.hidden = false;
      });
  });
  function meldung(text) {
    var box = document.querySelector('.korb-toast');
    if (!box) {
      box = document.createElement('div');
      box.className = 'korb-toast';
      box.setAttribute('role', 'status');
      document.body.appendChild(box);
    }
    if (box.parentNode !== document.body) document.body.appendChild(box);
    box.textContent = text;
    box.classList.add('sichtbar');
    clearTimeout(meldung.t);
    meldung.t = setTimeout(function () { box.classList.remove('sichtbar'); }, 3500);
  }
})();

// ---------- Detailbild als Slider: Titelbild, Seite 1 jeder PDF, verschwommene Seiten ----------
(function () {
  function stelle(spur) { return Math.round(spur.scrollLeft / Math.max(1, spur.clientWidth)); }
  function zahlAktualisieren(spur) {
    var slider = spur.closest('[data-slider]');
    var zahl = slider && slider.querySelector('[data-slider-zahl]');
    if (zahl) zahl.textContent = (stelle(spur) + 1) + ' / ' + spur.children.length;
  }
  function gehe(spur, nr) {
    var n = spur.children.length;
    nr = (nr + n) % n; // am Ende wieder von vorn
    spur.scrollTo({ left: nr * spur.clientWidth, behavior: 'smooth' });
  }
  document.addEventListener('scroll', function (e) {
    if (e.target.matches && e.target.matches('[data-slider-spur]')) zahlAktualisieren(e.target);
  }, true);
  document.addEventListener('click', function (e) {
    var pfeil = e.target.closest && e.target.closest('[data-slider-schritt]');
    if (pfeil) {
      var spur = pfeil.closest('[data-slider]').querySelector('[data-slider-spur]');
      gehe(spur, stelle(spur) + Number(pfeil.getAttribute('data-slider-schritt')));
      return;
    }
    var zoom = e.target.closest && e.target.closest('[data-zoom]');
    if (zoom) grossZeigen(zoom);
  });

  // Seite gross ansehen (eigenes Fenster über allem, auch über dem Detailfenster);
  // mit Pfeilen, Pfeiltasten oder Wischen zu den anderen lesbaren Seiten desselben Materials
  var gross = null, liste = [], nr = 0;
  function grossZeigen(ausloeser) {
    if (!gross) {
      var pfeil = function (r, s, l, d) { return '<button class="slider-pfeil ' + r + '" type="button" data-gross-schritt="' + s + '" aria-label="' + l + '"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' + d + '"/></svg></button>'; };
      gross = document.createElement('dialog');
      gross.className = 'bild-gross';
      gross.innerHTML = '<button class="detail-zu" type="button" aria-label="Schliessen"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg></button><img alt="" draggable="false">'
        + pfeil('zurueck', -1, 'Vorheriges Bild', 'm15 18-6-6 6-6') + pfeil('weiter', 1, 'Nächstes Bild', 'm9 18 6-6-6-6')
        + '<span class="bild-gross-zahl" aria-live="polite"></span>';
      gross.addEventListener('click', function (e) {
        var schritt = e.target.closest('[data-gross-schritt]');
        if (schritt) { blaettern(Number(schritt.getAttribute('data-gross-schritt'))); return; }
        gross.close(); // Klick irgendwo sonst schliesst
      });
      gross.addEventListener('keydown', function (e) {
        if (e.key === 'ArrowRight' || e.key === 'ArrowLeft') { e.preventDefault(); blaettern(e.key === 'ArrowRight' ? 1 : -1); }
      });
      var x0 = null;
      gross.addEventListener('touchstart', function (e) { x0 = e.touches.length === 1 ? e.touches[0].clientX : null; }, { passive: true });
      gross.addEventListener('touchend', function (e) {
        if (x0 === null) return;
        var dx = e.changedTouches[0].clientX - x0;
        x0 = null;
        if (Math.abs(dx) > 40 && liste.length > 1) { e.preventDefault(); blaettern(dx < 0 ? 1 : -1); } // kein Klick, der schliesst
      });
      gross.addEventListener('close', function () { if (liste[nr]) liste[nr].focus({ preventScroll: true }); });
      document.body.appendChild(gross);
    }
    var slider = ausloeser.closest('[data-slider]');
    liste = slider ? Array.prototype.slice.call(slider.querySelectorAll('[data-zoom]')) : [ausloeser];
    nr = Math.max(0, liste.indexOf(ausloeser));
    gross.classList.toggle('mehrere', liste.length > 1);
    zeigen();
    gross.showModal();
  }
  function blaettern(schritt) {
    if (liste.length < 2) return;
    nr = (nr + schritt + liste.length) % liste.length;
    zeigen();
  }
  function zeigen() {
    var z = liste[nr], img = gross.querySelector('img');
    img.src = z.getAttribute('data-zoom');
    img.alt = (z.querySelector('img') || {}).alt || '';
    var cap = z.closest('figure') && z.closest('figure').querySelector('figcaption');
    gross.querySelector('.bild-gross-zahl').textContent = liste.length > 1 ? (nr + 1) + ' / ' + liste.length + (cap ? ' · ' + cap.textContent : '') : '';
    [1, -1].forEach(function (s) { new Image().src = liste[(nr + s + liste.length) % liste.length].getAttribute('data-zoom'); }); // Nachbarn vorladen
    // den Slider darunter mitführen: nach dem Schliessen steht er beim zuletzt gezeigten Bild
    var spur = z.closest('[data-slider-spur]'), folie = z.closest('.folie');
    if (spur && folie) spur.scrollTo({ left: Array.prototype.indexOf.call(spur.children, folie) * spur.clientWidth, behavior: 'instant' });
  }

  // Bilder nicht einfach speichern oder herausziehen
  function geschuetzt(t) { return t.closest && t.closest('[data-slider], .mat-spur, .bild-gross'); }
  document.addEventListener('contextmenu', function (e) { if (geschuetzt(e.target)) e.preventDefault(); });
  document.addEventListener('dragstart', function (e) { if (geschuetzt(e.target)) e.preventDefault(); });
})();

// ---------- Kacheln: beim Darüberfahren mit der Maus durch die Seiten blättern ----------
(function () {
  if (!window.matchMedia || !matchMedia('(hover: hover) and (pointer: fine)').matches) return;
  var TAKT = 1500;
  Array.prototype.forEach.call(document.querySelectorAll('.mat-kachel[data-folien]'), function (kachel) {
    var bild = kachel.querySelector('.mat-bild');
    var spur = null, punkte = null, nr = 0, anzahl = 1, uhr = null, warte = null;

    function aufbauen() {
      var folien;
      try { folien = JSON.parse(kachel.getAttribute('data-folien')) || []; } catch (x) { folien = []; }
      spur = document.createElement('span');
      spur.className = 'mat-spur';
      spur.setAttribute('aria-hidden', 'true');
      var titel = document.createElement('span');
      titel.className = 'mat-folie titel';
      Array.prototype.slice.call(bild.childNodes).forEach(function (n) {
        if (!(n.classList && (n.classList.contains('abzeichen') || n.classList.contains('mat-bearbeiten')))) titel.appendChild(n); // ohne Stift und Verschieben
      });
      spur.appendChild(titel);
      folien.forEach(function (f) {
        var folie = document.createElement('span');
        folie.className = 'mat-folie seite' + (f[1] ? ' unscharf' : '');
        var img = new Image();
        img.alt = ''; img.draggable = false; img.decoding = 'async';
        img.src = f[0];
        folie.appendChild(img);
        spur.appendChild(folie);
      });
      bild.insertBefore(spur, bild.firstChild);
      anzahl = folien.length + 1;
      punkte = document.createElement('span');
      punkte.className = 'mat-punkte';
      for (var i = 0; i < anzahl; i++) punkte.appendChild(document.createElement('i'));
      bild.appendChild(punkte);
    }
    function zeigen(n) {
      nr = n;
      spur.style.transform = 'translateX(' + (-100 * n) + '%)';
      Array.prototype.forEach.call(punkte.children, function (p, i) { p.className = i === n ? 'an' : ''; });
    }
    function stopp() { clearInterval(uhr); clearTimeout(warte); uhr = warte = null; }

    kachel.addEventListener('pointerenter', function (e) {
      if (e.pointerType && e.pointerType !== 'mouse') return;
      if (!spur) aufbauen();
      stopp();
      bild.classList.add('blaettert');
      var erstes = spur.children[1].querySelector('img');
      var los = function () {
        if (!warte) return;
        clearTimeout(warte);
        warte = null;
        zeigen(1); // sofort eine Seite weiter …
        uhr = setInterval(function () { zeigen((nr + 1) % anzahl); }, TAKT); // … und dann immer weiter
      };
      warte = setTimeout(los, 350); // höchstens kurz auf das erste Bild warten
      if (erstes.complete) los(); else erstes.addEventListener('load', los, { once: true });
    });
    kachel.addEventListener('pointerleave', function () {
      if (!spur) return;
      stopp();
      bild.classList.remove('blaettert');
      zeigen(0);
    });
  });
})();

// ---------- Nach dem Speichern dort bleiben, wo man war ----------
// Vor dem Absenden eines Formulars die Position merken; kommt man auf dieselbe Seite zurück, wieder dorthin scrollen.
// Die Rückmeldung («… gespeichert») schwebt dann unten, damit man sie trotzdem sieht.
(function () {
  var SCHLUESSEL = 'ft-position';
  document.addEventListener('submit', function (e) {
    var f = e.target;
    if (e.defaultPrevented || !f || String(f.getAttribute('method') || '').toLowerCase() !== 'post' || f.target) return;
    try { sessionStorage.setItem(SCHLUESSEL, JSON.stringify({ pfad: location.pathname, y: Math.round(window.scrollY), innen: Math.round((document.querySelector('.reiter-inhalt') || {}).scrollTop || 0), t: Date.now() })); } catch (x) { /* privat */ }
  });

  var gemerkt = null;
  try { gemerkt = JSON.parse(sessionStorage.getItem(SCHLUESSEL) || 'null'); sessionStorage.removeItem(SCHLUESSEL); } catch (x) { gemerkt = null; }
  var zurueck = gemerkt && gemerkt.pfad === location.pathname && Date.now() - gemerkt.t < 120000;
  var fehler = document.querySelector('.meldung-fehler, [role="alert"]'); // Fehler oben zeigen
  var anker = location.hash.length > 1 ? document.getElementById(decodeURIComponent(location.hash.slice(1))) : null;
  if (fehler || (!zurueck && !anker) || window.ftZeige) return; // «?zeige=» öffnet das Material selbst

  var meldung = document.querySelector('.meldung[role="status"]');
  if (meldung) {
    meldung.classList.add('meldung-schwebend');
    meldung.addEventListener('click', function () { meldung.remove(); });
    setTimeout(function () { meldung.classList.add('weg'); setTimeout(function () { meldung.remove(); }, 500); }, 5000);
  }
  // sofort springen, nicht sanft über die ganze Seite scrollen
  if (anker) anker.scrollIntoView({ block: 'start', behavior: 'instant' });
  else {
    window.scrollTo({ top: gemerkt.y, behavior: 'instant' });
    var innenFeld = document.querySelector('.reiter-inhalt');
    if (innenFeld && gemerkt.innen) innenFeld.scrollTop = gemerkt.innen;
  }
})();

// ---------- Bibliothek (breit): mit dem Mausrad auf den Materialien ----------
// Zuerst rückt die Seite nach, bis der Materialbereich oben anliegt; danach scrollen nur noch die Materialien.
// Ganz oben in den Materialien geht es nach oben wieder mit der Seite weiter.
(function () {
  var innen = document.querySelector('.reiter-inhalt');
  if (!innen || !window.matchMedia) return;
  var breit = matchMedia('(min-width: 861px)');
  innen.addEventListener('wheel', function (e) {
    if (!breit.matches || e.ctrlKey || innen.scrollHeight <= innen.clientHeight + 1) return;
    var dy = e.deltaMode === 1 ? e.deltaY * 16 : e.deltaMode === 2 ? e.deltaY * innen.clientHeight : e.deltaY;
    var abstand = innen.getBoundingClientRect().top - (parseFloat(getComputedStyle(innen).top) || 0);
    if (dy > 0 && abstand > 1) { e.preventDefault(); window.scrollBy(0, Math.min(dy, abstand)); }
    else if (dy < 0 && innen.scrollTop <= 0) { e.preventDefault(); window.scrollBy(0, dy); }
  }, { passive: false });
})();
