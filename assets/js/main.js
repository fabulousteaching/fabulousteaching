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
  var suchfeld = document.getElementById('suchfeld');
  var zahl = document.getElementById('treffer-zahl');
  var leer = document.getElementById('leer');
  var zurueck = document.getElementById('filter-zurueck');
  var fachLeiste = document.querySelector('.fach-leiste');
  var fachKnopf = document.querySelector('.fach-leiste-knopf');
  var fachAktuell = document.getElementById('fach-aktuell');
  var inhaltTitel = document.getElementById('inhalt-titel');

  var url = new URLSearchParams(window.location.search);
  var zustand = {
    fach: url.get('fach') || '',
    suche: url.get('suche') || ''
  };
  if (suchfeld) suchfeld.value = zustand.suche;

  function anwenden(urlAktualisieren) {
    var begriffe = zustand.suche.toLowerCase().trim().split(/\s+/).filter(Boolean);
    var sichtbar = 0;

    karten.forEach(function (k) {
      var text = k.getAttribute('data-suche') || '';
      var passt =
        (!zustand.fach || (' ' + (k.getAttribute('data-fach') || '') + ' ').indexOf(' ' + zustand.fach + ' ') !== -1) &&
        begriffe.every(function (b) { return text.indexOf(b) !== -1; });
      k.hidden = !passt;
      if (passt) sichtbar++;
    });

    fachKnoepfe.forEach(function (b) {
      var aktiv = b.getAttribute('data-fach') === zustand.fach;
      b.setAttribute('aria-pressed', String(aktiv));
      var name = (b.querySelector('.reiter-name') || b).textContent.trim();
      if (aktiv && fachAktuell) fachAktuell.textContent = name;
      if (aktiv && inhaltTitel) inhaltTitel.textContent = name;
    });
    if (zahl) zahl.textContent = sichtbar;
    if (zahl && zahl.nextSibling) zahl.nextSibling.textContent = sichtbar === 1 ? ' Material' : ' Materialien';
    if (leer) leer.hidden = sichtbar !== 0;

    if (urlAktualisieren) {
      var p = new URLSearchParams();
      if (zustand.fach) p.set('fach', zustand.fach);
      if (zustand.suche.trim()) p.set('suche', zustand.suche.trim());
      var neu = window.location.pathname + (p.toString() ? '?' + p.toString() : '');
      window.history.replaceState(null, '', neu);
    }
  }

  fachKnoepfe.forEach(function (b) {
    b.addEventListener('click', function () {
      zustand.fach = b.getAttribute('data-fach'); anwenden(true);
      if (fachLeiste) { fachLeiste.classList.remove('offen'); if (fachKnopf) fachKnopf.setAttribute('aria-expanded', 'false'); }
    });
  });
  if (suchfeld) {
    suchfeld.addEventListener('input', function () { zustand.suche = suchfeld.value; anwenden(true); });
  }
  if (zurueck) {
    zurueck.addEventListener('click', function () {
      zustand = { fach: '', suche: '' };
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

  function schliessen() { if (fenster.open) fenster.close(); }

  raster.addEventListener('click', function (e) {
    var kachel = e.target.closest('.mat-kachel');
    if (!kachel || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
    e.preventDefault();
    ausloeser = kachel;
    var nr = ++anfrage;
    inhalt.innerHTML = '<p class="detail-laden">Wird geladen …</p>';
    if (!fenster.open) {
      fenster.showModal();
      history.pushState({ ftDetail: kachel.getAttribute('data-id') }, '');
    }
    fetch(kachel.getAttribute('href') + '&fenster=1', { credentials: 'same-origin' })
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
      .catch(function () { location.href = kachel.getAttribute('href'); });
  });

  fenster.addEventListener('click', function (e) {
    if (e.target === fenster || e.target.closest('[data-detail-zu]')) schliessen(); // Klick neben das Fenster oder auf ×
  });
  fenster.addEventListener('close', function () {
    anfrage++;
    if (history.state && history.state.ftDetail) history.back();
    if (ausloeser) ausloeser.focus({ preventScroll: true });
  });
  window.addEventListener('popstate', schliessen); // «Zurück» auf dem Handy schliesst das Fenster
})();

// ---------- Einblick: Seite 1 grösser ansehen; Bilder nicht einfach speichern ----------
(function () {
  document.addEventListener('click', function (e) {
    var knopf = e.target.closest && e.target.closest('.einblick-erste');
    if (!knopf) return;
    var gross = knopf.classList.toggle('gross');
    knopf.setAttribute('aria-expanded', String(gross));
    knopf.title = gross ? 'Kleiner anzeigen' : 'Grösser anzeigen';
  });
  document.addEventListener('contextmenu', function (e) {
    if (e.target.closest && e.target.closest('.einblick')) e.preventDefault();
  });
  document.addEventListener('dragstart', function (e) {
    if (e.target.closest && e.target.closest('.einblick')) e.preventDefault();
  });
})();
