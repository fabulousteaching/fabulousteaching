/* fabulousteaching – Verwaltung: Hochladen, Live-Vorschau, Fächer */
(function () {
  'use strict';

  function alle(sel, wurzel) { return Array.prototype.slice.call((wurzel || document).querySelectorAll(sel)); }
  function groesse(b) { return b >= 1048576 ? (b / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(b / 1024)) + ' KB'; }

  // ---------- Datei oder Link ----------
  var quellen = alle('input[name="quelle"]');
  function quelleZeigen() {
    var wahl = (quellen.filter(function (r) { return r.checked; })[0] || {}).value || 'datei';
    alle('.v-quelle').forEach(function (q) { q.hidden = q.getAttribute('data-quelle') !== wahl; });
  }
  quellen.forEach(function (r) { r.addEventListener('change', quelleZeigen); });
  if (quellen.length) quelleZeigen();

  // ---------- Preisfeld nur bei «Kostenpflichtig» ----------
  var zugriffe = alle('input[name="zugriff"]');
  function preisZeigen() {
    var wahl = (zugriffe.filter(function (r) { return r.checked; })[0] || {}).value || 'alle';
    alle('.v-preis').forEach(function (f) { f.hidden = wahl !== 'kauf'; });
  }
  zugriffe.forEach(function (r) { r.addEventListener('change', preisZeigen); });
  if (zugriffe.length) preisZeigen();

  // ---------- Ablagefeld (Drag & Drop) ----------
  alle('.dropzone').forEach(function (zone) {
    if (zone.hasAttribute('data-sammel-zone')) return; // Sammel-Upload: eigener Ablauf (ganz unten)
    if (zone.closest('[data-quelle="datei"]') && document.querySelector('[data-dateien]')) return; // Materialdateien: eigene Liste (unten)
    var input = zone.querySelector('input[type="file"]');
    var anzeige = zone.querySelector('.dropzone-datei');
    var limit = parseInt(zone.getAttribute('data-limit'), 10) || 0;
    function zeigen() {
      var f = input.files && input.files[0];
      zone.classList.toggle('hat-datei', !!f);
      zone.classList.remove('zu-gross');
      if (!f) { anzeige.hidden = true; return; }
      anzeige.hidden = false;
      anzeige.textContent = f.name + ' · ' + groesse(f.size);
      if (limit && f.size > limit) {
        zone.classList.add('zu-gross');
        anzeige.textContent += ' – zu gross (höchstens ' + groesse(limit) + ')';
      }
      // Titel vorschlagen, wenn noch leer
      var titel = document.getElementById('titel');
      if (titel && !titel.value.trim()) {
        titel.value = f.name.replace(/\.[^.]+$/, '').replace(/[_-]+/g, ' ').trim();
        titel.dispatchEvent(new Event('input'));
      }
    }
    input.addEventListener('change', zeigen);
    ['dragenter', 'dragover'].forEach(function (t) {
      zone.addEventListener(t, function (e) { e.preventDefault(); zone.classList.add('drueber'); });
    });
    ['dragleave', 'drop'].forEach(function (t) {
      zone.addEventListener(t, function () { zone.classList.remove('drueber'); });
    });
    zone.addEventListener('drop', function (e) {
      e.preventDefault();
      if (e.dataTransfer && e.dataTransfer.files.length) {
        input.files = e.dataTransfer.files;
        zeigen();
      }
    });
  });

  // ---------- Zeichenzähler ----------
  alle('[data-zaehler]').forEach(function (z) {
    var feld = document.getElementById(z.getAttribute('data-zaehler'));
    if (feld) feld.addEventListener('input', function () { z.textContent = feld.value.length; });
  });

  // ---------- Beschreibung mit Formatierungsleiste ----------
  (function () {
    var box = document.querySelector('[data-textformat]');
    if (!box || typeof document.execCommand !== 'function') return;
    var feld = box.querySelector('textarea');
    var editor = box.querySelector('.tf-editor');
    var leiste = box.querySelector('.tf-leiste');
    var zaehler = document.querySelector('[data-tf-zaehler]');
    var max = parseInt(box.getAttribute('data-max'), 10) || 600;
    var formate;
    try { formate = JSON.parse(box.getAttribute('data-formate')); } catch (e) { return; }
    if (!feld || !editor || !leiste || !formate) return;

    // Gruppe → { Wert → Klasse }
    var nachWert = {};
    Object.keys(formate).forEach(function (k) {
      var g = formate[k][0];
      (nachWert[g] = nachWert[g] || {})[String(formate[k][1]).toLowerCase()] = k;
    });

    function farbeHex(w) {
      w = String(w || '').trim().toLowerCase();
      var t = w.match(/^#([0-9a-f])([0-9a-f])([0-9a-f])$/);
      if (t) return '#' + t[1] + t[1] + t[2] + t[2] + t[3] + t[3];
      if (/^#[0-9a-f]{6}$/.test(w)) return w;
      t = w.match(/^rgba?\(\s*(\d+)\s*,\s*(\d+)\s*,\s*(\d+)\s*(?:,\s*([\d.]+)\s*)?\)$/);
      if (t && (t[4] === undefined || parseFloat(t[4]) > 0)) {
        return '#' + [t[1], t[2], t[3]].map(function (n) { return ('0' + Math.min(255, +n).toString(16)).slice(-2); }).join('');
      }
      return null;
    }

    // Gespeicherte Klassen in die Formatierung des Browsers zurückverwandeln,
    // damit die Befehle (Schrift, Grösse, Farbe, Marker) sauber darauf aufbauen
    function klassenUmwandeln(wurzel) {
      alle('span[class]', wurzel).forEach(function (span) {
        var font = null, marker = null;
        span.className.split(/\s+/).forEach(function (k) {
          var f = formate[k];
          if (!f) return;
          if (f[0] === 'marker') { marker = f[1]; return; }
          font = font || document.createElement('font');
          font.setAttribute({ schrift: 'face', groesse: 'size', farbe: 'color' }[f[0]], f[1]);
        });
        var ziel = document.createDocumentFragment();
        while (span.firstChild) ziel.appendChild(span.firstChild);
        if (font) { font.appendChild(ziel); ziel = font; }
        if (marker) { var m = document.createElement('span'); m.style.backgroundColor = marker; m.appendChild(ziel); ziel = m; }
        span.parentNode.replaceChild(ziel, span);
      });
    }

    editor.innerHTML = feld.value;
    klassenUmwandeln(editor);
    feld.hidden = true;
    editor.hidden = false;
    leiste.hidden = false;
    try { document.execCommand('defaultParagraphSeparator', false, 'p'); } catch (e) { /* älterer Browser */ }

    var titel = document.getElementById('beschreibung-titel');
    if (titel) titel.addEventListener('click', function (e) { e.preventDefault(); editor.focus(); });

    function synchronisieren() {
      var text = (editor.innerText || editor.textContent || '').replace(/\s+/g, ' ').trim();
      var leer = text === '' && !editor.querySelector('li');
      feld.value = leer ? '' : editor.innerHTML;
      editor.classList.toggle('leer', leer);
      if (zaehler) {
        zaehler.textContent = text.length;
        zaehler.parentNode.classList.toggle('zu-lang', text.length > max);
      }
    }
    editor.addEventListener('input', synchronisieren);
    synchronisieren();

    // Letzte Auswahl im Editor merken (Auswahllisten nehmen sonst den Fokus weg)
    var gemerkt = null;
    function imEditor(n) { return n && (n === editor || editor.contains(n)); }
    function merken() {
      var sel = window.getSelection();
      if (sel && sel.rangeCount && imEditor(sel.anchorNode)) { gemerkt = sel.getRangeAt(0).cloneRange(); return true; }
      return false;
    }
    document.addEventListener('selectionchange', function () { if (merken()) zustand(); });
    // Die Meldung «Auswahl geändert» kommt verzögert: beim Griff zur Leiste sofort merken
    leiste.addEventListener('pointerdown', merken, true);
    leiste.addEventListener('focusin', merken, true);
    function auswahlZurueck() {
      if (document.activeElement !== editor) editor.focus({ preventScroll: true });
      if (gemerkt) {
        var sel = window.getSelection();
        sel.removeAllRanges();
        sel.addRange(gemerkt);
      }
    }

    // Leere Zeile (nur Cursor): Formatierung direkt setzen. Chrome vergisst sonst eine
    // vorgemerkte Formatierung, sobald man z. B. vor dem Tippen eine Aufzählung startet.
    var STANDARD = { face: 'Figtree', size: '3', color: formate['tx-tinte'][1] };
    function leereZeile(befehl, wert) {
      var sel = window.getSelection();
      if (!sel.rangeCount || !sel.isCollapsed) return false;
      var block = sel.anchorNode.nodeType === 1 ? sel.anchorNode : sel.anchorNode.parentNode;
      while (block && block !== editor && !/^(P|DIV|LI)$/.test(block.tagName)) block = block.parentNode;
      if (!block || block === editor || block.textContent.replace(/\u200b/g, '').trim() !== '') return false;
      var fonts = alle('font', block);
      var innen = fonts[fonts.length - 1];
      var attr = { fontName: 'face', fontSize: 'size', foreColor: 'color' }[befehl];
      if (attr && String(wert).toLowerCase() === String(STANDARD[attr]).toLowerCase()) {
        fonts.forEach(function (f) { f.removeAttribute(attr); });
      } else if (befehl === 'hiliteColor' && wert === 'transparent') {
        alle('[style]', block).forEach(function (el) { el.style.backgroundColor = ''; if (!el.getAttribute('style')) el.removeAttribute('style'); });
      } else {
        if (!innen) {
          innen = document.createElement('font');
          while (block.firstChild) innen.appendChild(block.firstChild);
          if (!innen.firstChild) innen.appendChild(document.createElement('br'));
          block.appendChild(innen);
        }
        if (attr) innen.setAttribute(attr, wert);
        else innen.style.backgroundColor = wert;
      }
      var r = document.createRange();
      r.setStart(innen || block, 0);
      r.collapse(true);
      sel.removeAllRanges();
      sel.addRange(r);
      return true;
    }

    function ausfuehren(befehl, wert) {
      merken();
      auswahlZurueck();
      if (/^(fontName|fontSize|foreColor|hiliteColor)$/.test(befehl) && leereZeile(befehl, wert)) {
        editor.dispatchEvent(new Event('input', { bubbles: true }));
        zustand();
        return;
      }
      var mitCss = befehl === 'hiliteColor';
      try { document.execCommand('styleWithCSS', false, mitCss); } catch (e) { /* egal */ }
      document.execCommand(befehl, false, wert === undefined ? null : wert);
      if (mitCss) { try { document.execCommand('styleWithCSS', false, false); } catch (e) { /* egal */ } }
      editor.dispatchEvent(new Event('input', { bubbles: true }));
      zustand();
    }

    function markerSetzen(farbe) {
      if (farbe) { ausfuehren('hiliteColor', farbe); return; }
      ausfuehren('hiliteColor', 'transparent');
      // Übrig gebliebene leere Marker-Hüllen entfernen
      alle('span[style]', editor).forEach(function (s) {
        if (farbeHex(s.style.backgroundColor) === null && s.style.backgroundColor) {
          s.style.backgroundColor = '';
          if (!s.getAttribute('style')) { while (s.firstChild) s.parentNode.insertBefore(s.firstChild, s); s.remove(); }
        }
      });
      editor.dispatchEvent(new Event('input', { bubbles: true }));
    }

    // Knöpfe: Auswahl im Editor behalten
    leiste.addEventListener('mousedown', function (e) { if (e.target.closest('button')) e.preventDefault(); });
    alle('[data-tf-befehl]', leiste).forEach(function (k) {
      k.addEventListener('click', function () { paletteZu(); ausfuehren(k.getAttribute('data-tf-befehl')); });
    });
    alle('select[data-tf-gruppe]', leiste).forEach(function (s) {
      s.addEventListener('change', function () {
        var f = formate[s.value];
        if (f) ausfuehren(f[0] === 'schrift' ? 'fontName' : 'fontSize', f[1]);
      });
    });

    // Farb- und Markerauswahl
    var offen = null;
    function paletteZu() {
      if (!offen) return;
      offen.panel.hidden = true;
      offen.knopf.setAttribute('aria-expanded', 'false');
      offen = null;
    }
    alle('[data-tf-palette]', leiste).forEach(function (k) {
      var gruppe = k.getAttribute('data-tf-palette');
      var panel = leiste.querySelector('[data-tf-palette-fuer="' + gruppe + '"]');
      k.addEventListener('click', function () {
        var warOffen = offen && offen.knopf === k;
        paletteZu();
        if (warOffen) return;
        panel.hidden = false;
        k.setAttribute('aria-expanded', 'true');
        offen = { knopf: k, panel: panel };
      });
      alle('[data-tf-wert]', panel).forEach(function (f) {
        f.addEventListener('click', function () {
          var klasse = f.getAttribute('data-tf-wert');
          paletteZu();
          if (gruppe === 'farbe') ausfuehren('foreColor', formate[klasse][1]);
          else markerSetzen(klasse ? formate[klasse][1] : null);
        });
      });
    });
    document.addEventListener('mousedown', function (e) { if (offen && !e.target.closest('.tf-gruppe')) paletteZu(); });
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && offen) { var k = offen.knopf; paletteZu(); k.focus(); }
    });

    // Leiste zeigt, was an der aktuellen Stelle gilt
    function zustand() {
      alle('[data-tf-befehl][aria-pressed]', leiste).forEach(function (k) {
        var an = false;
        try { an = document.queryCommandState(k.getAttribute('data-tf-befehl')); } catch (e) { /* egal */ }
        k.setAttribute('aria-pressed', an ? 'true' : 'false');
      });
      var werte = { schrift: 'tx-standard', groesse: 'tx-normal', farbe: 'tx-tinte', marker: '' };
      var gefunden = {};
      function merke(g, w) {
        if (gefunden[g] || !w) return;
        var k = nachWert[g] && nachWert[g][String(w).toLowerCase().replace(/^["']+|["']+$/g, '')];
        if (k) { gefunden[g] = true; werte[g] = k; }
      }
      var sel = window.getSelection();
      for (var n = sel && sel.rangeCount ? sel.anchorNode : null; n && n !== editor; n = n.parentNode) {
        if (n.nodeType !== 1) continue;
        if (n.tagName === 'FONT') {
          merke('schrift', (n.getAttribute('face') || '').split(',')[0]);
          merke('groesse', n.getAttribute('size'));
          merke('farbe', farbeHex(n.getAttribute('color')));
        }
        if (n.style) {
          if (n.style.backgroundColor) merke('marker', farbeHex(n.style.backgroundColor));
          if (n.style.color) merke('farbe', farbeHex(n.style.color));
        }
      }
      alle('select[data-tf-gruppe]', leiste).forEach(function (s) { s.value = werte[s.getAttribute('data-tf-gruppe')]; });
      alle('[data-tf-palette]', leiste).forEach(function (k) {
        var g = k.getAttribute('data-tf-palette');
        k.style.setProperty('--balken', werte[g] ? formate[werte[g]][1] : '#fff0a3');
      });
      alle('[data-tf-wert]', leiste).forEach(function (f) {
        var g = f.closest('[data-tf-palette-fuer]').getAttribute('data-tf-palette-fuer');
        f.classList.toggle('aktiv', f.getAttribute('data-tf-wert') === werte[g]);
      });
    }
    zustand();

    // Einfügen nur als reiner Text (keine fremden Schriften und Farben aus Word oder Webseiten)
    editor.addEventListener('paste', function (e) {
      var cd = e.clipboardData;
      if (!cd) return;
      e.preventDefault();
      var text = cd.getData('text/plain');
      if (text) document.execCommand('insertText', false, text.replace(/\r\n?/g, '\n'));
    });
    var internGezogen = false;
    editor.addEventListener('dragstart', function () { internGezogen = true; });
    editor.addEventListener('dragend', function () { internGezogen = false; });
    editor.addEventListener('drop', function (e) {
      var dt = e.dataTransfer;
      if (!dt || internGezogen) return;
      e.preventDefault();
      var text = dt.getData('text/plain');
      if (!text) return;
      var r = null;
      if (document.caretRangeFromPoint) r = document.caretRangeFromPoint(e.clientX, e.clientY);
      else if (document.caretPositionFromPoint) {
        var p = document.caretPositionFromPoint(e.clientX, e.clientY);
        if (p) { r = document.createRange(); r.setStart(p.offsetNode, p.offset); }
      }
      editor.focus();
      if (r) { var sel = window.getSelection(); sel.removeAllRanges(); sel.addRange(r); }
      document.execCommand('insertText', false, text);
    });
  })();

  // ---------- Titelbild aus der Zwischenablage einfügen ----------
  (function () {
    var box = document.querySelector('[data-bild-einfuegen]');
    var input = document.getElementById('bild');
    if (!box || !input || typeof DataTransfer === 'undefined' || typeof File === 'undefined') return;
    try { new DataTransfer().items.add(new File([''], 'test.png', { type: 'image/png' })); } catch (e) { return; }

    var zone = box.querySelector('[data-zone]');
    var titel = box.querySelector('[data-zone-titel]');
    var text = box.querySelector('[data-zone-text]');
    var status = box.querySelector('[data-zone-status]');
    var mac = /Mac|iPhone|iPad|iPod/.test(navigator.platform || navigator.userAgent);
    var taste = mac ? '⌘' : 'Ctrl';
    alle('[data-taste]', box).forEach(function (k) { k.textContent = taste; });
    zone.setAttribute('aria-label', 'Titelbild einfügen: Bild kopieren, hier klicken und mit ' + taste + ' + V einfügen');
    var grundText = text.innerHTML;
    box.hidden = false;

    zone.addEventListener('click', function () { zone.focus(); });
    zone.addEventListener('focus', function () {
      // Textcursor ins Feld setzen: nur dann schickt der Browser (v. a. Safari) das Einfügen hierher
      try {
        var r = document.createRange();
        var stelle = zone.querySelector('[data-zone-cursor]');
        if (stelle && stelle.firstChild) r.setStart(stelle.firstChild, 1); else r.setStart(zone, 0);
        r.collapse(true);
        var sel = window.getSelection();
        sel.removeAllRanges();
        sel.addRange(r);
      } catch (e) { /* egal */ }
      titel.textContent = 'Bereit zum Einfügen';
      text.innerHTML = 'Jetzt <kbd>' + taste + '</kbd> + <kbd>V</kbd> drücken …';
    });
    zone.addEventListener('blur', function () { titel.textContent = 'Titelbild einfügen'; text.innerHTML = grundText; });
    // Falls der Browser doch etwas ins Feld schreibt: wiederherstellen
    var zoneInhalt = zone.innerHTML;
    zone.addEventListener('input', function () {
      var fokus = document.activeElement === zone;
      zone.innerHTML = zoneInhalt;
      titel = zone.querySelector('[data-zone-titel]');
      text = zone.querySelector('[data-zone-text]');
      if (fokus) { zone.blur(); zone.focus(); }
    });
    // In das Feld kann man nichts tippen
    zone.addEventListener('beforeinput', function (e) { e.preventDefault(); });
    zone.addEventListener('keydown', function (e) {
      if (e.key === 'Enter' || e.key === 'Backspace' || e.key === 'Delete') e.preventDefault();
    });

    function bildAus(dt) {
      if (!dt) return null;
      var dateien = Array.prototype.slice.call(dt.files || []);
      if (!dateien.length && dt.items) {
        Array.prototype.forEach.call(dt.items, function (it) {
          if (it.kind === 'file') { var f = it.getAsFile(); if (f) dateien.push(f); }
        });
      }
      return dateien.filter(function (f) { return /^image\/(png|jpe?g|webp|gif)$/i.test(f.type); })[0] || null;
    }
    function hatDateien(e) {
      return e.dataTransfer && Array.prototype.indexOf.call(e.dataTransfer.types || [], 'Files') >= 0;
    }

    function melden(art, nachricht, bildUrl) {
      status.className = 'v-einfuegen-status' + (art ? ' ' + art : '');
      status.textContent = '';
      if (bildUrl) { var img = document.createElement('img'); img.src = bildUrl; img.alt = ''; status.appendChild(img); }
      var span = document.createElement('span');
      span.textContent = nachricht;
      status.appendChild(span);
      status.hidden = false;
    }

    // Sehr grosse Bilder (z. B. Bildschirmfotos) vor dem Hochladen verkleinern
    var MAX_SEITE = 2000;
    var MAX_BYTES = 2.5 * 1024 * 1024;
    var ENDUNG = { 'image/png': 'png', 'image/jpeg': 'jpg', 'image/jpg': 'jpg', 'image/webp': 'webp', 'image/gif': 'gif' };
    function vorbereiten(datei) {
      return new Promise(function (fertig, fehler) {
        var url = URL.createObjectURL(datei);
        var img = new Image();
        img.onload = function () {
          var b = img.naturalWidth, h = img.naturalHeight;
          if (b <= MAX_SEITE && h <= MAX_SEITE && datei.size <= MAX_BYTES) {
            URL.revokeObjectURL(url);
            var typ = datei.type.toLowerCase();
            fertig({ datei: new File([datei], 'titelbild.' + (ENDUNG[typ] || 'png'), { type: typ }), b: b, h: h });
            return;
          }
          var f = Math.min(1, MAX_SEITE / Math.max(b, h));
          var c = document.createElement('canvas');
          c.width = Math.max(1, Math.round(b * f));
          c.height = Math.max(1, Math.round(h * f));
          var ctx = c.getContext('2d');
          ctx.fillStyle = '#fff';
          ctx.fillRect(0, 0, c.width, c.height);
          ctx.drawImage(img, 0, 0, c.width, c.height);
          URL.revokeObjectURL(url);
          c.toBlob(function (blob) {
            if (!blob) { fehler(); return; }
            fertig({ datei: new File([blob], 'titelbild.jpg', { type: 'image/jpeg' }), b: c.width, h: c.height });
          }, 'image/jpeg', 0.9);
        };
        img.onerror = function () { URL.revokeObjectURL(url); fehler(); };
        img.src = url;
      });
    }

    var eigeneAenderung = false;
    var vorschauUrl = null;
    function uebernehmen(datei) {
      melden('', 'Bild wird vorbereitet …');
      vorbereiten(datei).then(function (r) {
        var dt = new DataTransfer();
        dt.items.add(r.datei);
        input.files = dt.files;
        var entfernen = document.getElementById('bild_entfernen');
        if (entfernen) entfernen.checked = false;
        eigeneAenderung = true;
        input.dispatchEvent(new Event('change', { bubbles: true }));
        eigeneAenderung = false;
        if (vorschauUrl) URL.revokeObjectURL(vorschauUrl);
        vorschauUrl = URL.createObjectURL(r.datei);
        melden('ok', 'Bild eingefügt (' + r.b + ' × ' + r.h + ' px). Es wird beim Speichern hochgeladen.', vorschauUrl);
      }).catch(function () {
        melden('fehler', 'Das Bild konnte nicht eingefügt werden. Speichere es als Datei und wähle es unten aus.');
      });
    }
    input.addEventListener('change', function () { if (!eigeneAenderung) status.hidden = true; });

    function zoneEinfuegen(e) {
      e.preventDefault();
      e.stopPropagation();
      var datei = bildAus(e.clipboardData);
      if (datei) uebernehmen(datei);
      else melden('fehler', 'In der Zwischenablage ist kein Bild. Kopiere zuerst ein Bild, zum Beispiel mit Rechtsklick → «Bild kopieren» oder mit einem Bildschirmfoto.');
    }
    zone.addEventListener('paste', zoneEinfuegen);
    // Ctrl + V geht auch irgendwo sonst auf der Seite, solange kein Textfeld aktiv ist
    document.addEventListener('paste', function (e) {
      if (document.activeElement === zone) { zoneEinfuegen(e); return; }
      var ziel = e.target && e.target.nodeType === 1 ? e.target : null;
      if (ziel && ziel.closest('input, textarea, select, [contenteditable="true"]')) return;
      var datei = bildAus(e.clipboardData);
      if (!datei) return;
      e.preventDefault();
      uebernehmen(datei);
      box.scrollIntoView({ block: 'center', behavior: 'smooth' });
    });

    ['dragenter', 'dragover'].forEach(function (t) {
      zone.addEventListener(t, function (e) { if (hatDateien(e)) { e.preventDefault(); zone.classList.add('ziehen'); } });
    });
    ['dragleave', 'dragend'].forEach(function (t) {
      zone.addEventListener(t, function (e) { if (!zone.contains(e.relatedTarget)) zone.classList.remove('ziehen'); });
    });
    zone.addEventListener('drop', function (e) {
      e.preventDefault();
      zone.classList.remove('ziehen');
      var datei = bildAus(e.dataTransfer);
      if (datei) uebernehmen(datei);
      else melden('fehler', 'Das ist kein Bild. Erlaubt sind JPG, PNG, WebP und GIF.');
    });
  })();

  // «3.–5. Klasse», «KG–2. Klasse», «5./6. Klasse», «1. und 3. Klasse» (wie klassen_text auf dem Server)
  function klassenText(k) {
    k = k.slice().sort(function (a, b) { return a - b; });
    if (!k.length) return '';
    if (k.length === 1 && k[0] === 0) return 'Kindergarten';
    function name(n) { return n === 0 ? 'KG' : n + '.'; }
    var teile = [], start = null, vorher = null;
    k.concat([null]).forEach(function (x) {
      if (start !== null && (x === null || x !== vorher + 1)) {
        teile.push(start === vorher ? name(start) : name(start) + (vorher - start === 1 ? '/' : '–') + name(vorher));
        start = null;
      }
      if (x !== null && start === null) start = x;
      vorher = x;
    });
    var letzter = teile.pop();
    return (teile.length ? teile.join(', ') + ' und ' : '') + letzter + ' Klasse';
  }

  // ---------- Materialpaket: Materialien auswählen, Summe, Preisvorschlag, Ersparnis ----------
  (function () {
    var box = document.querySelector('[data-paket]');
    if (!box) return;
    var form = box.closest('form');
    var an = box.querySelector('[data-paket-an]');
    var inhalt = box.querySelector('[data-paket-inhalt]');
    var liste = box.querySelector('[data-paket-liste]');
    var suche = box.querySelector('[data-paket-suche]');
    var fach = box.querySelector('[data-paket-fach]');
    var nur = box.querySelector('[data-paket-nur]');
    var leer = box.querySelector('[data-paket-leer]');
    var summeBox = box.querySelector('[data-paket-summe]');
    var min = parseInt(box.getAttribute('data-preis-min'), 10) || 100;
    var zeilen = alle('li', liste);

    function chf(rp) { return 'CHF ' + (rp / 100).toFixed(2); }
    function gewaehlt() { return alle('input[name="paket[]"]:checked', liste); }
    function vorschlag(summe) { return summe > 0 ? Math.max(min, Math.floor(summe * 0.75 / 50) * 50 - 1) : 0; } // wie paket_preis_vorschlag
    function paketPreis() {
      var z = form.querySelector('input[name="zugriff"]:checked');
      if (!z || z.value !== 'kauf' || !form.elements.preis) return 0;
      var b = parseFloat(String(form.elements.preis.value).replace(',', '.').replace(/[^0-9.]/g, ''));
      return isFinite(b) ? Math.round(b * 100) : 0;
    }
    function ausloesen(el, art) { el.dispatchEvent(new Event(art, { bubbles: true })); }

    function filtern() {
      var woerter = suche.value.trim().toLowerCase().split(/\s+/).filter(Boolean);
      var f = fach.value;
      var n = 0;
      zeilen.forEach(function (li) {
        var cb = li.querySelector('input');
        var ok = (!nur.checked || cb.checked)
          && (!f || (' ' + li.getAttribute('data-faecher') + ' ').indexOf(' ' + f + ' ') !== -1)
          && woerter.every(function (w) { return li.getAttribute('data-suche').indexOf(w) !== -1; });
        li.hidden = !ok;
        if (ok) n++;
      });
      leer.hidden = n > 0;
    }

    function summe() {
      var w = gewaehlt();
      var s = w.reduce(function (a, cb) { return a + (parseInt(cb.getAttribute('data-preis'), 10) || 0); }, 0);
      var p = paketPreis();
      var html;
      if (!w.length) {
        html = '<p>Noch keine Materialien gewählt.</p>';
      } else {
        html = '<p><strong>' + w.length + (w.length === 1 ? ' Material' : ' Materialien') + '</strong> gewählt · einzeln zusammen <strong>' + chf(s) + '</strong></p>';
        if (w.length < 2) html += '<p class="v-paket-warnung">Ein Paket braucht mindestens zwei Materialien.</p>';
        if (s > 0 && p > 0 && p < s) {
          html += '<p class="v-paket-spar">Paketpreis ' + chf(p) + ': Man spart <strong>' + chf(s - p) + ' (' + Math.round((s - p) / s * 100) + ' %)</strong>. So steht es auf der Website.</p>';
        } else if (s > 0 && p > 0) {
          html += '<p class="v-paket-warnung">Der Paketpreis ist nicht günstiger als die Materialien einzeln. So zeigt die Website keine Ersparnis an.</p>';
        }
        var v = vorschlag(s);
        if (v && v < s && v !== p) html += '<button type="button" class="knopf knopf-klein knopf-hell" data-paket-vorschlag="' + v + '">Preis ' + chf(v) + ' übernehmen (−' + Math.round((s - v) / s * 100) + ' %)</button>';
      }
      summeBox.innerHTML = html;
    }

    // Gewähltes Material: seine Fächer und Klassenstufen in Schritt 3 ankreuzen, Art und Umfang ergänzen
    function uebernehmen(cb) {
      [['faecher[]', 'data-faecher'], ['klassen[]', 'data-klassen']].forEach(function (paar) {
        (cb.getAttribute(paar[1]) || '').split(' ').filter(Boolean).forEach(function (wert) {
          var feld = form.querySelector('input[name="' + paar[0] + '"][value="' + wert + '"]');
          if (feld && !feld.checked) { feld.checked = true; ausloesen(feld, 'change'); }
        });
      });
      if (form.elements.typ && !form.elements.typ.value.trim()) form.elements.typ.value = 'Materialpaket';
    }
    function umfang() {
      var u = form.elements.umfang;
      var n = gewaehlt().length;
      if (u && n && (!u.value.trim() || /^\d+ Materialien$/.test(u.value.trim()))) u.value = n + ' Materialien';
    }

    an.addEventListener('change', function () {
      inhalt.hidden = !an.checked;
      box.classList.toggle('ist-an', an.checked);
      if (an.checked) { gewaehlt().forEach(uebernehmen); suche.focus(); }
      summe();
    });
    liste.addEventListener('change', function (e) {
      if (e.target.checked) uebernehmen(e.target);
      umfang();
      summe();
      if (nur.checked) filtern();
    });
    suche.addEventListener('input', function (e) { e.stopPropagation(); filtern(); });
    fach.addEventListener('change', function (e) { e.stopPropagation(); filtern(); });
    nur.addEventListener('change', function (e) { e.stopPropagation(); filtern(); });
    suche.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); }); // nicht speichern
    form.addEventListener('input', function (e) { if (e.target.name === 'preis') summe(); });
    form.addEventListener('change', function (e) { if (e.target.name === 'zugriff') summe(); });
    summeBox.addEventListener('click', function (e) {
      var b = e.target.closest('[data-paket-vorschlag]');
      if (!b) return;
      var kauf = form.querySelector('input[name="zugriff"][value="kauf"]');
      if (kauf && !kauf.checked) { kauf.checked = true; ausloesen(kauf, 'change'); }
      form.elements.preis.value = (parseInt(b.getAttribute('data-paket-vorschlag'), 10) / 100).toFixed(2);
      ausloesen(form.elements.preis, 'input');
    });
    filtern();
    summe();
  })();

  // ---------- Live-Vorschau der Kachel ----------
  var vorschau = document.querySelector('.v-vorschau-karte');
  var form = document.querySelector('.v-formular');
  if (vorschau && form) {
    var kachel = vorschau.querySelector('.mat-kachel');
    var bildBox = kachel.querySelector('.mat-bild');
    var bildUrl = null;

    function wert(name) { var f = form.elements[name]; return f ? String(f.value || '').trim() : ''; }
    function gewaehlt(name) { return alle('input[name="' + name + '"]:checked', form); }
    // gleiche Regel wie auf dem Server (kurz_aus_beschreibung): Zwischentitel überspringen, erster Satz
    function kurzAus(html, titel) {
      var d = document.createElement('div');
      d.innerHTML = html.replace(/<br\s*\/?>/gi, ' <br>');
      Array.prototype.forEach.call(d.querySelectorAll('p, li'), function (b) {
        var erstes = b.firstElementChild;
        if (erstes && /^(B|STRONG)$/.test(erstes.tagName) && b.firstChild === erstes && /^[^:]{1,40}:\s*$/.test(erstes.textContent)) erstes.remove(); // «Beschreibung:»
      });
      var teile = [];
      var titelKlein = (titel || '').trim().toLowerCase();
      Array.prototype.some.call(d.querySelectorAll('p, li, h1, h2, h3, h4, h5, h6'), function (b) {
        var text = b.textContent.replace(/\s+/g, ' ').trim();
        if (!text) return false;
        var nurFett = b.children.length === 1 && /^(B|STRONG)$/.test(b.children[0].tagName) && b.children[0].textContent.trim() === text.replace(/:$/, '').trim();
        var zwischen = /^H\d$/.test(b.tagName) || nurFett || text.replace(/[ :!]+$/, '').toLowerCase() === titelKlein
          || (!teile.length && b.tagName === 'P' && text.length < 45 && !/[.!?]$/.test(text));
        if (!zwischen) teile.push(text);
        return teile.join(' ').length > 200;
      });
      var t = teile.length ? teile.join(' ') : d.textContent.replace(/\s+/g, ' ').trim();
      if (t.length <= 140) return t;
      var abk = ['inkl', 'bzw', 'usw', 'ca', 'evtl', 'ggf', 'z', 'b', 'd', 'h', 'u', 'a', 'nr', 'vgl', 'etc', 'bspw', 'min', 'max', 'kl', 'zb'];
      var re = /[.!?](?=\s|$)/g, m;
      while ((m = re.exec(t))) {
        var satz = t.slice(0, m.index + 1);
        if (satz.length > 140) break;
        if (satz.length < 40) continue;
        var w = m[0] === '.' && satz.match(/(?:^|[\s(])([A-Za-zÄÖÜäöüß.]{1,5})\.$/);
        if (w && abk.indexOf(w[1].replace(/\./g, '').toLowerCase()) !== -1) continue;
        return satz;
      }
      var k = t.slice(0, 120);
      return k.slice(0, k.lastIndexOf(' ') > 0 ? k.lastIndexOf(' ') : 120).replace(/[ ,;:\-–]+$/, '') + ' …';
    }
    function hatDateien() {
      if (istPaket() && gewaehlt('paket[]').length) return true; // Paket liefert die Dateien seiner Teile
      var quelle = gewaehlt('quelle')[0];
      if (quelle && quelle.value === 'link') return !!wert('link');
      return alle('.v-dok', form).some(function (d) { var weg = d.querySelector('input[name="datei_entfernen[]"]'); return !(weg && weg.checked); });
    }

    function istPaket() { return !!(form.elements.paket_an && form.elements.paket_an.checked); }
    function badges() {
      var links = bildBox.querySelector('.abzeichen.links');
      if (!links) { links = document.createElement('span'); links.className = 'abzeichen links'; bildBox.appendChild(links); }
      links.innerHTML = '';
      kachel.classList.toggle('ist-paket', istPaket());
      if (istPaket()) links.insertAdjacentHTML('beforeend', '<span class="badge badge-paket">Materialpaket</span>');
      if (form.elements.neu && form.elements.neu.checked && !form.elements.neu.hasAttribute('data-abgelaufen')) links.insertAdjacentHTML('beforeend', '<span class="badge badge-neu">Neu</span>');
      var status = gewaehlt('status')[0];
      if (status && status.value === 'entwurf') links.insertAdjacentHTML('beforeend', '<span class="badge badge-entwurf">Entwurf</span>');
      var preis = kachel.querySelector('.mat-preis');
      var zugriff = (gewaehlt('zugriff')[0] || {}).value || 'alle';
      if (zugriff === 'kauf') {
        var betrag = parseFloat(wert('preis').replace(',', '.').replace(/[^0-9.]/g, ''));
        preis.className = 'mat-preis';
        preis.textContent = isFinite(betrag) && betrag > 0 ? 'CHF ' + betrag.toFixed(2) : 'Preis';
      } else if (hatDateien()) {
        preis.className = 'mat-preis gratis';
        preis.textContent = zugriff === 'angemeldet' ? 'Mit Login' : 'Gratis';
      } else {
        preis.className = 'mat-preis folgt';
        preis.textContent = 'Folgt bald';
      }
    }

    function bild(fach) {
      var bilder = alle(':scope > img', bildBox);
      var entfernen = document.getElementById('bild_entfernen');
      var datei = form.elements.bild && form.elements.bild.files && form.elements.bild.files[0];
      if (datei) {
        if (bildUrl) URL.revokeObjectURL(bildUrl);
        bildUrl = URL.createObjectURL(datei);
        if (bilder.length !== 2) {
          // wie auf der Website: weichgezeichneter Hintergrund + ganzes Bild
          bilder.forEach(function (i) { i.remove(); });
          var vor = bildBox.firstChild;
          bilder = ['bild-grund', 'bild-ganz'].map(function (k) {
            var i = document.createElement('img');
            i.alt = '';
            i.className = k;
            if (k === 'bild-grund') i.setAttribute('aria-hidden', 'true');
            bildBox.insertBefore(i, vor);
            return i;
          });
        }
        bilder.forEach(function (i) { i.src = bildUrl; });
      } else if (bilder.length && entfernen && entfernen.checked) {
        bilder.forEach(function (i) { i.remove(); });
        bilder = [];
      }
      var symbol = bildBox.querySelector(':scope > svg.icon');
      if (bilder.length) { if (symbol) symbol.remove(); return; }
      if (fach) {
        var neues = fach.parentNode.querySelector('svg.icon').cloneNode(true);
        if (symbol) bildBox.replaceChild(neues, symbol); else bildBox.insertBefore(neues, bildBox.firstChild);
      }
    }

    function aktualisieren() {
      var faecher = gewaehlt('faecher[]');
      var erstes = faecher[0];
      kachel.style.setProperty('--f', erstes ? erstes.getAttribute('data-farbe') : '#f7a15c');
      kachel.querySelector('.mat-fach').textContent = faecher.length
        ? faecher.map(function (f) { return f.getAttribute('data-name'); }).join(' · ') : 'Fach wählen';
      kachel.querySelector('.mat-titel').textContent = wert('titel') || 'Titel des Materials';
      kachel.querySelector('.mat-kurz').textContent = wert('kurz') || kurzAus(wert('beschreibung'), wert('titel')) || 'Kurzbeschreibung …';
      // Klassenstufe unten in der Kachel und als Hinweis beim Feld
      var kt = klassenText(gewaehlt('klassen[]').map(function (k) { return parseInt(k.value, 10); }));
      var kSpan = kachel.querySelector('.mat-klassen');
      if (kt && !kSpan) { kSpan = document.createElement('span'); kSpan.className = 'mat-klassen'; (kachel.querySelector('.mat-fuss') || kachel.querySelector('.mat-text')).appendChild(kSpan); }
      if (kSpan) { kSpan.textContent = kt; kSpan.hidden = !kt; }
      var kHinweis = form.querySelector('[data-klassen-text]');
      if (kHinweis) kHinweis.textContent = kt ? 'Angezeigt als «' + kt + '»' : 'Ohne Klassenstufe erscheint das Material nicht, wenn jemand nach Klassen filtert.';
      badges();
      bild(erstes);
    }

    form.addEventListener('input', aktualisieren);
    form.addEventListener('change', aktualisieren);
    form.addEventListener('ft-dateien', aktualisieren);
    aktualisieren();

    // Doppeltes Absenden verhindern
    form.addEventListener('submit', function () {
      var knopf = form.querySelector('button[type="submit"]');
      if (knopf) { knopf.disabled = true; knopf.textContent = 'Wird gespeichert …'; }
    });
  }

  // ---------- Fächer: Symbolfarbe folgt der gewählten Farbe ----------
  alle('input[type="color"]').forEach(function (farbe) {
    var formular = farbe.closest('form');
    var auswahl = formular && formular.querySelector('.symbol-auswahl');
    if (!auswahl) return;
    farbe.addEventListener('input', function () { auswahl.style.setProperty('--f', farbe.value); });
  });
})();

// ---------- Materialien übernehmen: Auswahl ----------
(function () {
  var formular = document.querySelector('[data-import]');
  if (!formular) return;
  var alle = formular.querySelector('[data-alle]');
  var kaestchen = Array.prototype.slice.call(formular.querySelectorAll('[data-auswahl]:not(:disabled)'));
  var anzahl = formular.querySelector('[data-anzahl]');
  var knopf = formular.querySelector('button[type=submit]');

  function zaehlen() {
    var n = kaestchen.filter(function (k) { return k.checked; }).length;
    if (anzahl) anzahl.textContent = n;
    if (knopf) knopf.disabled = n === 0;
    if (alle) {
      alle.checked = n === kaestchen.length;
      alle.indeterminate = n > 0 && n < kaestchen.length;
    }
  }
  if (alle) {
    alle.addEventListener('change', function () {
      kaestchen.forEach(function (k) { k.checked = alle.checked; });
      zaehlen();
    });
  }
  kaestchen.forEach(function (k) { k.addEventListener('change', zaehlen); });
  formular.addEventListener('submit', function () {
    if (knopf) {
      knopf.disabled = true;
      knopf.lastChild.textContent = '\u00a0Materialien werden angelegt …';
    }
  });
  zaehlen();
})();

// ---------- PDF: Bibliotheken, Seiten zeichnen, Einblick-Bilder (für Formular und «Einblick erstellen») ----------
(function () {
  'use strict';
  var vendor = new URL('assets/vendor/', document.baseURI).href;
  var MAX_UNSCHARF = 8, MAX_SCHARF = 30;
  // ---------- Bibliotheken erst bei Bedarf laden ----------
  var pdfjsLaden = null, pdfLibLaden = null;
  function pdfjs() {
    if (!pdfjsLaden) {
      pdfjsLaden = import(vendor + 'pdfjs/pdf.min.js').then(function (lib) {
        lib.GlobalWorkerOptions.workerSrc = vendor + 'pdfjs/pdf.worker.min.js';
        return lib;
      });
      pdfjsLaden.catch(function () { pdfjsLaden = null; });
    }
    return pdfjsLaden;
  }
  function pdfLib() {
    if (!pdfLibLaden) {
      pdfLibLaden = new Promise(function (ok, fehler) {
        if (window.PDFLib) return ok(window.PDFLib);
        var s = document.createElement('script');
        s.src = vendor + 'pdf-lib/pdf-lib.min.js';
        s.onload = function () { window.PDFLib ? ok(window.PDFLib) : fehler(new Error('pdf-lib')); };
        s.onerror = fehler;
        document.head.appendChild(s);
      });
      pdfLibLaden.catch(function () { pdfLibLaden = null; });
    }
    return pdfLibLaden;
  }
  function oeffnen(bytes) {
    return pdfjs().then(function (lib) {
      return lib.getDocument({
        data: bytes.slice(0), // Kopie: PDF.js übernimmt die Daten
        wasmUrl: vendor + 'pdfjs/wasm/',
        standardFontDataUrl: vendor + 'pdfjs/standard_fonts/',
        isEvalSupported: false
      }).promise;
    });
  }

  function rendern(doc, nr, breite) {
    return doc.getPage(nr).then(function (seite) {
      var v1 = seite.getViewport({ scale: 1 });
      var massstab = Math.min(breite / v1.width, (breite * 2) / v1.height);
      var vp = seite.getViewport({ scale: massstab });
      var c = document.createElement('canvas');
      c.width = Math.max(1, Math.round(vp.width));
      c.height = Math.max(1, Math.round(vp.height));
      var ctx = c.getContext('2d');
      ctx.fillStyle = '#fff';
      ctx.fillRect(0, 0, c.width, c.height);
      return seite.render({ canvasContext: ctx, viewport: vp }).promise.then(function () { seite.cleanup(); return c; });
    });
  }

  // ---------- Einblick-Bilder ----------
  function schutzSchrift(ctx, w, h) {
    ctx.save();
    var schrift = '"Nunito","Segoe UI",Arial,sans-serif';
    // Muster über die ganze Seite
    ctx.translate(w / 2, h / 2);
    ctx.rotate(-Math.atan2(h, w));
    var fs = Math.round(w * 0.045);
    ctx.font = '800 ' + fs + 'px ' + schrift;
    ctx.textAlign = 'left';
    ctx.textBaseline = 'middle';
    ctx.fillStyle = 'rgba(31,41,55,.16)';
    var zeile = '© fabulousteaching';
    var tw = ctx.measureText(zeile).width + fs * 2.2;
    var diag = Math.sqrt(w * w + h * h);
    for (var y = -diag / 2, r = 0; y < diag / 2; y += fs * 3.4, r++) {
      for (var x = -diag / 2 - tw + (r % 2) * tw / 2; x < diag / 2; x += tw) ctx.fillText(zeile, x, y);
    }
    // grosses Zeichen in der Mitte
    ctx.textAlign = 'center';
    ctx.font = '700 ' + Math.round(w * 0.42) + 'px ' + schrift;
    ctx.fillStyle = 'rgba(31,41,55,.13)';
    ctx.fillText('©', 0, -h * 0.04);
    var gs = Math.round(w * 0.105);
    ctx.font = '900 ' + gs + 'px ' + schrift;
    ctx.lineWidth = Math.max(2, gs * 0.06);
    ctx.strokeStyle = 'rgba(255,255,255,.55)';
    ctx.fillStyle = 'rgba(31,41,55,.30)';
    ctx.strokeText('fabulousteaching', 0, h * 0.17);
    ctx.fillText('fabulousteaching', 0, h * 0.17);
    ctx.restore();
  }
  function alsBild(c, qualitaet) {
    return new Promise(function (ok, fehler) {
      c.toBlob(function (b) { b ? ok(b) : fehler(new Error('Bild')); }, 'image/jpeg', qualitaet);
    });
  }
  function ersteSeite(doc) { return scharfeSeite(doc, 1); }
  // lesbare Seite mit «© fabulousteaching» darüber
  function scharfeSeite(doc, nr) {
    return rendern(doc, nr, 1000).then(function (c) {
      if (c.height > 2000) { // sehr lange Seiten kleiner
        var k = document.createElement('canvas');
        k.height = 2000; k.width = Math.round(c.width * 2000 / c.height);
        k.getContext('2d').drawImage(c, 0, 0, k.width, k.height);
        c = k;
      }
      schutzSchrift(c.getContext('2d'), c.width, c.height);
      return alsBild(c, 0.8);
    });
  }
  function unscharfeSeite(doc, nr) {
    // winzig zeichnen und wieder vergrössern: der Inhalt ist danach nicht mehr lesbar
    return rendern(doc, nr, 26).then(function (klein) {
      var c = document.createElement('canvas');
      c.width = 72;
      c.height = Math.max(1, Math.round(klein.height * 72 / klein.width));
      var ctx = c.getContext('2d');
      ctx.imageSmoothingEnabled = true;
      ctx.imageSmoothingQuality = 'high';
      if ('filter' in ctx) ctx.filter = 'blur(2px)';
      ctx.drawImage(klein, 0, 0, c.width, c.height);
      return alsBild(c, 0.6);
    });
  }

  // Einblick einer PDF: Seite 1 mit Schriftzug, weitere Seiten winzig und verschwommen
  // Einblick einer PDF: gewählte Seiten lesbar (mit Schriftzug, sonst Seite 1), die übrigen winzig und verschwommen
  // (höchstens MAX_UNSCHARF verschwommene, MAX_SCHARF scharfe). Rückgabe: { anzahl, bilder: [{ blob, nr, scharf }] }
  // hoechstens: wie viele verschwommene Seiten (für Materialien mit vielen PDFs, siehe unscharfProPdf)
  function einblick(doc, scharf, hoechstens) {
    var maxUnscharf = hoechstens === undefined ? MAX_UNSCHARF : hoechstens;
    var wahl = scharf ? new Set(Array.from(scharf, Number)) : new Set([1]);
    var r = { anzahl: doc.numPages, bilder: [] };
    var nScharf = 0, nUnscharf = 0, kette = Promise.resolve();
    for (var n = 1; n <= doc.numPages; n++) {
      (function (nr) {
        var lesbar = wahl.has(nr) && nScharf < MAX_SCHARF;
        if (lesbar) nScharf++;
        else if (nUnscharf < maxUnscharf) nUnscharf++;
        else return;
        kette = kette.then(function () {
          return (lesbar ? scharfeSeite(doc, nr) : unscharfeSeite(doc, nr)).then(function (b) { r.bilder.push({ blob: b, nr: nr, scharf: lesbar }); });
        });
      })(n);
    }
    return kette.then(function () { return r; });
  }
  // PHP nimmt oft nur 20 Dateien pro Anfrage an: bei vielen PDFs weniger verschwommene Seiten pro PDF
  function unscharfProPdf(pdfs) { return Math.max(0, Math.min(MAX_UNSCHARF, Math.floor((20 - pdfs) / Math.max(1, pdfs)))); }
  function schriftBereit() {
    return document.fonts && document.fonts.load ? document.fonts.load('900 40px "Nunito"').catch(function () {}) : Promise.resolve();
  }

  // ---------- Regel: Ist Seite 1 dasselbe Bild wie das Titelbild? Dann sind auch die nächsten zwei Seiten lesbar ----------
  var RASTER_B = 24;          // Vergleich auf einem groben Raster (24 Punkte breit)
  // mittlere Abweichung pro Farbwert (0–255): dieselbe Seite 1.5–5, leicht geänderte Fassung um 15, andere Seiten ab 23
  var GLEICH_SCHWELLE = 18;
  function bildLaden(quelle) {
    return new Promise(function (ok, fehler) {
      var i = new Image();
      i.onload = function () { ok(i); };
      i.onerror = function () { fehler(new Error('Titelbild')); };
      i.src = quelle;
    });
  }
  function rasterPunkte(q, b, h) {
    // in zwei Schritten verkleinern, damit feine Muster das Ergebnis nicht verfälschen
    var z = document.createElement('canvas');
    z.width = b * 4; z.height = h * 4;
    var x = z.getContext('2d');
    x.fillStyle = '#fff';
    x.fillRect(0, 0, z.width, z.height);
    x.imageSmoothingEnabled = true; x.imageSmoothingQuality = 'high';
    x.drawImage(q, 0, 0, z.width, z.height);
    var k = document.createElement('canvas');
    k.width = b; k.height = h;
    var y = k.getContext('2d');
    y.imageSmoothingEnabled = true; y.imageSmoothingQuality = 'high';
    y.drawImage(z, 0, 0, b, h);
    return y.getImageData(0, 0, b, h).data;
  }
  // Abweichung zwischen einer PDF-Seite (sonst Seite 1) und dem Titelbild: 0 = gleich, Infinity = anderes Seitenverhältnis
  function titelbildAbweichung(doc, quelle, nr) {
    return Promise.all([rendern(doc, nr || 1, 120), bildLaden(quelle)]).then(function (r) {
      var c = r[0], bild = r[1];
      var a1 = c.height / c.width, a2 = bild.naturalHeight / Math.max(1, bild.naturalWidth);
      if (!bild.naturalWidth || Math.abs(a1 - a2) / a1 > 0.05) return Infinity;
      var h = Math.max(8, Math.round(RASTER_B * a1));
      var p = rasterPunkte(c, RASTER_B, h), q = rasterPunkte(bild, RASTER_B, h), s = 0;
      for (var k = 0; k < p.length; k += 4) s += Math.abs(p[k] - q[k]) + Math.abs(p[k + 1] - q[k + 1]) + Math.abs(p[k + 2] - q[k + 2]);
      return s / (RASTER_B * h * 3);
    });
  }
  function wieTitelbild(doc, quelle) {
    if (!quelle) return Promise.resolve(false);
    return titelbildAbweichung(doc, quelle).then(function (d) { return d <= GLEICH_SCHWELLE; }, function () { return false; });
  }
  // lesbare Seiten nach der Regel: Seite 1 (= Titelbild) und die zwei folgenden; mindestens eine Seite bleibt verschwommen
  function regelScharf(anzahl) { return anzahl >= 4 ? [1, 2, 3] : anzahl === 3 ? [1, 2] : [1]; }

  window.ftPdf = { MAX_UNSCHARF: MAX_UNSCHARF, pdfjs: pdfjs, pdfLib: pdfLib, oeffnen: oeffnen, rendern: rendern,
    ersteSeite: ersteSeite, scharfeSeite: scharfeSeite, unscharfeSeite: unscharfeSeite, einblick: einblick, unscharfProPdf: unscharfProPdf, schriftBereit: schriftBereit,
    titelbildAbweichung: titelbildAbweichung, wieTitelbild: wieTitelbild, regelScharf: regelScharf };
})();

// ---------- Dateien des Materials: mehrere Dateien, Seitenvorschau, Seiten entfernen, Einblick ----------
(function () {
  'use strict';
  var liste = document.querySelector('[data-dateien]');
  var form = liste && liste.closest('form');
  if (!form) return;
  var zone = form.querySelector('.dropzone');
  var input = zone.querySelector('input[type="file"]');
  var zoneText = zone.querySelector('.dropzone-text');
  var limit = parseInt(zone.getAttribute('data-limit'), 10) || 0;
  var leerHinweis = form.querySelector('[data-dateien-leer]');
  var einblickFeld = form.elements.einblick_info;
  var einblickInput = form.querySelector('input[name="einblick[]"]');
  var einblickZeigen = form.elements.einblick_zeigen;
  var materialId = liste.getAttribute('data-material');
  var hatteEinblick = liste.hasAttribute('data-einblick');
  var pdfjs = window.ftPdf.pdfjs, pdfLib = window.ftPdf.pdfLib, oeffnen = window.ftPdf.oeffnen;
  var rendern = window.ftPdf.rendern;
  var scharfFeld = form.elements.seiten_scharf;
  var titelbildGespeichert = liste.getAttribute('data-titelbild') || '';
  var AUGE = '<svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2.062 12.348a1 1 0 0 1 0-.696 10.75 10.75 0 0 1 19.876 0 1 1 0 0 1 0 .696 10.75 10.75 0 0 1-19.876 0"/><circle cx="12" cy="12" r="3"/></svg>';
  var AUGE_ZU = '<svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10.733 5.076a10.744 10.744 0 0 1 11.205 6.575 1 1 0 0 1 0 .696 10.747 10.747 0 0 1-1.444 2.49"/><path d="M14.084 14.158a3 3 0 0 1-4.242-4.242"/><path d="M17.479 17.499a10.75 10.75 0 0 1-15.417-5.151 1 1 0 0 1 0-.696 10.75 10.75 0 0 1 4.446-5.143"/><path d="m2 2 20 20"/></svg>';

  function alle(sel, w) { return Array.prototype.slice.call((w || document).querySelectorAll(sel)); }
  function groesse(b) { return b >= 1048576 ? (b / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(b / 1024)) + ' KB'; }
  function el(tag, klasse, text) { var e = document.createElement(tag); if (klasse) e.className = klasse; if (text != null) e.textContent = text; return e; }
  function istPdf(name) { return /\.pdf$/i.test(name); }
  function sortiert(set) { return Array.from(set).sort(function (a, b) { return a - b; }); }
  function seitenText(n) { return n + (n === 1 ? ' Seite' : ' Seiten'); }

  // ---------- Einträge ----------
  // { el, name, groesse, gespeichert (Nr. oder null), datei (File, bei neuen), bytes, doc, anzahl, weg (Set markierter Seiten),
  //   scharf (Set: Seiten, die im Einblick lesbar sind; sonst verschwommen), scharfAnfang (zum Vergleich) }
  var eintraege = [];
  var dateienGeaendert = false;

  function eintragZeile(e) {
    var zeile = e.el;
    var kopf = zeile.querySelector('.v-datei-kopf');
    e.zahl = zeile.querySelector('[data-seitenzahl]');
    e.status = el('p', 'v-datei-status');
    e.status.hidden = true;
    zeile.appendChild(e.status);
    var knopf = zeile.querySelector('[data-seiten-zeigen]');
    if (knopf) {
      knopf.addEventListener('click', function () {
        var offen = knopf.getAttribute('aria-expanded') === 'true';
        knopf.setAttribute('aria-expanded', String(!offen));
        knopf.textContent = offen ? 'Seiten ansehen' : 'Seiten ausblenden';
        if (offen) { if (e.panel) e.panel.hidden = true; return; }
        seitenZeigen(e);
      });
    }
    var weg = zeile.querySelector('input[name="datei_entfernen[]"]');
    if (weg) {
      weg.addEventListener('change', function () {
        zeile.classList.toggle('wird-entfernt', weg.checked);
        dateienGeaendert = true;
        aenderung();
      });
    }
    var wegNeu = zeile.querySelector('[data-neu-weg]');
    if (wegNeu) {
      wegNeu.addEventListener('click', function () {
        eintraege.splice(eintraege.indexOf(e), 1);
        zeile.remove();
        neueUebernehmen();
        aenderung();
      });
    }
    return e;
  }

  // gespeicherte Dateien (vom Server gerendert)
  alle('.v-dok[data-gespeichert]', liste).forEach(function (zeile) {
    var roh = zeile.getAttribute('data-scharf'); // leer = keine Seite lesbar (z. B. Lösungen)
    var scharf = (roh === null ? '1' : roh).split(',').filter(Boolean).map(Number);
    eintraege.push(eintragZeile({ el: zeile, name: zeile.getAttribute('data-name'), gespeichert: parseInt(zeile.getAttribute('data-gespeichert'), 10), pdf: zeile.hasAttribute('data-pdf'), weg: new Set(), scharf: new Set(scharf), scharfAnfang: scharf.join(',') }));
  });

  function neueZeile(datei) {
    var zeile = el('div', 'v-dok v-datei-neu');
    var kopf = el('div', 'v-datei-kopf');
    kopf.innerHTML = '<svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/></svg>';
    var name = el('span', 'v-datei-name');
    name.appendChild(el('strong', '', datei.name));
    var klein = el('small', '', groesse(datei.size) + ' · neu');
    klein.appendChild(el('span')).setAttribute('data-seitenzahl', '');
    name.appendChild(klein);
    var knoepfe = el('span', 'v-datei-knoepfe');
    if (istPdf(datei.name)) {
      var zeigen = el('button', 'knopf knopf-klein knopf-hell', 'Seiten ansehen');
      zeigen.type = 'button';
      zeigen.setAttribute('data-seiten-zeigen', '');
      zeigen.setAttribute('aria-expanded', 'false');
      knoepfe.appendChild(zeigen);
    }
    var weg = el('button', 'v-datei-weg', 'Entfernen');
    weg.type = 'button';
    weg.setAttribute('data-neu-weg', '');
    knoepfe.appendChild(weg);
    kopf.appendChild(name);
    kopf.appendChild(knoepfe);
    zeile.appendChild(kopf);
    return zeile;
  }

  function hinzufuegen(dateien) {
    var vorher = eintraege.length;
    Array.prototype.forEach.call(dateien, function (d) {
      var doppelt = eintraege.some(function (e) { return e.datei && e.datei.name === d.name && e.datei.size === d.size && e.datei.lastModified === d.lastModified; });
      if (doppelt) return;
      var e = eintragZeile({ el: neueZeile(d), name: d.name, datei: d, original: d, gespeichert: null, pdf: istPdf(d.name), weg: new Set(), scharf: new Set([1]), scharfAnfang: '1' });
      eintraege.push(e);
      liste.appendChild(e.el);
      if (e.pdf) seitenZaehlen(e);
    });
    if (eintraege.length !== vorher) {
      dateienGeaendert = true;
      var titel = document.getElementById('titel');
      var erste = eintraege.filter(function (e) { return e.datei; })[0];
      if (titel && !titel.value.trim() && erste) {
        titel.value = erste.name.replace(/\.[^.]+$/, '').replace(/[_-]+/g, ' ').trim();
        titel.dispatchEvent(new Event('input', { bubbles: true }));
      }
    }
    neueUebernehmen();
    aenderung();
  }

  // Das echte Dateifeld enthält immer genau die neuen Dateien der Liste
  function neueUebernehmen() {
    var dt = new DataTransfer();
    eintraege.forEach(function (e) { if (e.datei) dt.items.add(e.datei); });
    input.files = dt.files;
  }

  function aenderung() {
    var sichtbar = eintraege.some(function (e) { var w = e.el.querySelector('input[name="datei_entfernen[]"]'); return !(w && w.checked); });
    if (leerHinweis) leerHinweis.hidden = sichtbar;
    zoneText.textContent = eintraege.length ? 'Weitere Dateien hierher ziehen oder klicken' : 'Dateien hierher ziehen oder klicken';
    var summe = eintraege.reduce(function (s, e) { return s + (e.datei ? e.datei.size : 0); }, 0);
    zone.classList.toggle('zu-gross', !!limit && summe > limit);
    var anzeige = zone.querySelector('.dropzone-datei');
    anzeige.hidden = !(limit && summe > limit);
    anzeige.textContent = limit && summe > limit ? 'Zusammen ' + groesse(summe) + ' – zu gross für einmal Speichern (höchstens ' + groesse(limit) + '). Speichere in mehreren Schritten.' : '';
    form.dispatchEvent(new Event('ft-dateien'));
  }

  input.addEventListener('change', function () {
    var gewaehlt = Array.prototype.slice.call(input.files || []);
    hinzufuegen(gewaehlt);
  });
  ['dragenter', 'dragover'].forEach(function (t) { zone.addEventListener(t, function (ev) { ev.preventDefault(); zone.classList.add('drueber'); }); });
  ['dragleave', 'drop'].forEach(function (t) { zone.addEventListener(t, function () { zone.classList.remove('drueber'); }); });
  zone.addEventListener('drop', function (ev) {
    ev.preventDefault();
    if (ev.dataTransfer && ev.dataTransfer.files.length) hinzufuegen(ev.dataTransfer.files);
  });

  // ---------- PDF lesen ----------
  function bytesHolen(e) {
    if (e.bytes) return Promise.resolve(e.bytes);
    var p = e.datei
      ? e.original.arrayBuffer()
      : fetch('verwaltung-material.php?id=' + encodeURIComponent(materialId) + '&pdf=' + e.gespeichert, { credentials: 'same-origin' })
          .then(function (r) { if (!r.ok) throw new Error('Laden'); return r.arrayBuffer(); });
    return p.then(function (b) { e.bytes = new Uint8Array(b); return e.bytes; });
  }
  function docHolen(e) {
    if (e.doc) return Promise.resolve(e.doc);
    return bytesHolen(e).then(oeffnen).then(function (doc) {
      e.doc = doc;
      e.anzahl = doc.numPages;
      zahlZeigen(e);
      return doc;
    });
  }
  function zahlZeigen(e) {
    if (!e.zahl || !e.anzahl) return;
    var weg = e.weg.size;
    var scharf = sortiert(e.scharf).filter(function (n) { return n <= e.anzahl && !e.weg.has(n); });
    e.zahl.textContent = ' · ' + seitenText(e.anzahl) + (weg ? ' (' + weg + ' werden entfernt)' : '')
      + ' · im Einblick lesbar: ' + (scharf.length ? (scharf.length === 1 ? 'Seite ' : 'Seiten ') + scharf.join(', ') : 'keine');
  }
  function seitenZaehlen(e) {
    docHolen(e).then(umfangVorschlagen).then(function () { return regelPruefen(e); }).catch(function () { meldung(e, 'Diese PDF lässt sich nicht lesen. Sie wird trotzdem so gespeichert.', true); });
  }

  // ---------- Regel: Ist Seite 1 einer neuen PDF dasselbe Bild wie das Titelbild, sind auch die Seiten 2 und 3 lesbar ----------
  function titelbildQuelle() {
    var d = form.elements.bild && form.elements.bild.files && form.elements.bild.files[0];
    if (d) return URL.createObjectURL(d);
    var weg = document.getElementById('bild_entfernen');
    return weg && weg.checked ? '' : titelbildGespeichert;
  }
  function regelPruefen(e) {
    // nur neue PDFs, bei denen noch die Vorgabe gilt (Seite 1 lesbar) und die noch nicht geprüft sind
    if (!e.datei || !e.pdf || e.geprueft || entfernt(e) || sortiert(e.scharf).join(',') !== '1') return Promise.resolve();
    var quelle = titelbildQuelle();
    if (!quelle) return Promise.resolve();
    return docHolen(e).then(function (doc) { return window.ftPdf.wieTitelbild(doc, quelle); }).then(function (gleich) {
      e.geprueft = true;
      if (!gleich || sortiert(e.scharf).join(',') !== '1') return;
      e.scharf = new Set(window.ftPdf.regelScharf(e.anzahl));
      if (e.raster) alle('.v-seite', e.raster).forEach(function (s) { markierungZeigen(e, s); });
      zahlZeigen(e);
      if (grossOffen === e) grossAktualisieren();
    }).catch(function () {}).then(function () {
      if (quelle.indexOf('blob:') === 0) URL.revokeObjectURL(quelle);
    });
  }
  // neues Titelbild gewählt: noch nicht geprüfte PDFs jetzt prüfen
  if (form.elements.bild) form.elements.bild.addEventListener('change', function () { eintraege.forEach(function (e) { if (e.anzahl) regelPruefen(e); }); });
  function meldung(e, text, fehler) {
    e.status.hidden = !text;
    e.status.textContent = text || '';
    e.status.classList.toggle('fehler', !!fehler);
  }
  // Umfang («12 Seiten») vorschlagen, solange das Feld leer ist oder einen Vorschlag enthält
  var umfang = document.getElementById('umfang');
  function umfangVorschlagen() {
    if (!umfang || (umfang.value.trim() && !umfang.hasAttribute('data-vorschlag'))) return;
    var pdfs = eintraege.filter(function (e) { return e.pdf && !entfernt(e); });
    if (!pdfs.length || pdfs.some(function (e) { return !e.anzahl; })) return;
    var summe = pdfs.reduce(function (s, e) { return s + e.anzahl - e.weg.size; }, 0);
    if (summe < 1) return;
    umfang.value = seitenText(summe);
    umfang.setAttribute('data-vorschlag', '');
    umfang.dispatchEvent(new Event('input', { bubbles: true }));
  }
  if (umfang) umfang.addEventListener('input', function (ev) { if (ev.isTrusted) umfang.removeAttribute('data-vorschlag'); });
  function entfernt(e) { var w = e.el.querySelector('input[name="datei_entfernen[]"]'); return !!(w && w.checked); }

  // ---------- Seiten als Bildchen ----------
  var warteschlange = Promise.resolve();
  function seitenZeigen(e) {
    if (!e.panel) {
      e.panel = el('div', 'v-seiten');
      e.raster = el('div', 'v-seiten-raster');
      e.raster.setAttribute('role', 'list');
      var fuss = el('div', 'v-seiten-fuss');
      e.info = el('p', 'v-seiten-info', 'Klicke auf eine Seite, um sie gross anzusehen. «Scharf» / «Verschwommen» legt fest, wie die Seite im Einblick für Besucher erscheint (scharf mit «© fabulousteaching» darüber). Mit dem Papierkorb markierst du Seiten, die beim Speichern entfernt werden.');
      e.alleZurueck = el('button', 'pfeil-link', 'Markierung aufheben');
      e.alleZurueck.type = 'button';
      e.alleZurueck.hidden = true;
      e.alleZurueck.addEventListener('click', function () {
        e.weg.clear();
        alle('.v-seite', e.raster).forEach(function (s) { markierungZeigen(e, s); });
        wegGeaendert(e);
      });
      fuss.appendChild(e.info);
      fuss.appendChild(e.alleZurueck);
      e.panel.appendChild(e.raster);
      e.panel.appendChild(fuss);
      e.el.appendChild(e.panel);
      e.raster.innerHTML = '<p class="v-seiten-laden">Seiten werden geladen …</p>';
      docHolen(e).then(function (doc) {
        e.raster.innerHTML = '';
        var beobachter = 'IntersectionObserver' in window ? new IntersectionObserver(function (eintr) {
          eintr.forEach(function (x) {
            if (!x.isIntersecting) return;
            beobachter.unobserve(x.target);
            var kachel = x.target;
            warteschlange = warteschlange.then(function () {
              return rendern(doc, +kachel.getAttribute('data-seite'), 170).then(function (c) { kachel.querySelector('.v-seite-bild').appendChild(c); });
            }).catch(function () {});
          });
        }, { rootMargin: '300px' }) : null;
        for (var nr = 1; nr <= doc.numPages; nr++) {
          var s = seiteKachel(e, nr);
          e.raster.appendChild(s);
          if (beobachter) beobachter.observe(s);
          else (function (k) { warteschlange = warteschlange.then(function () { return rendern(doc, +k.getAttribute('data-seite'), 170).then(function (c) { k.querySelector('.v-seite-bild').appendChild(c); }); }); })(s);
        }
      }).catch(function () {
        e.raster.innerHTML = '';
        meldung(e, 'Die Seiten dieser PDF lassen sich nicht anzeigen (vielleicht ist sie geschützt oder beschädigt). Sie wird unverändert gespeichert.', true);
      });
    }
    e.panel.hidden = false;
  }

  function seiteKachel(e, nr) {
    var s = el('div', 'v-seite');
    s.setAttribute('role', 'listitem');
    s.setAttribute('data-seite', nr);
    var gross = el('button', 'v-seite-bild');
    gross.type = 'button';
    gross.setAttribute('aria-label', 'Seite ' + nr + ' gross ansehen');
    gross.addEventListener('click', function () { grossZeigen(e, nr); });
    var leiste = el('div', 'v-seite-leiste');
    leiste.appendChild(el('span', 'v-seite-nr', 'Seite ' + nr));
    var weg = el('button', 'v-seite-weg');
    weg.type = 'button';
    weg.innerHTML = '<svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 6h18"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6"/><path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>';
    weg.addEventListener('click', function () { umschalten(e, nr); });
    leiste.appendChild(weg);
    var blur = el('button', 'v-seite-scharf');
    blur.type = 'button';
    blur.addEventListener('click', function () { scharfUmschalten(e, nr); });
    s.appendChild(gross);
    s.appendChild(blur);
    s.appendChild(leiste);
    markierungZeigen(e, s);
    return s;
  }
  function markierungZeigen(e, s) {
    var nr = +s.getAttribute('data-seite');
    var weg = e.weg.has(nr);
    s.classList.toggle('weg', weg);
    var k = s.querySelector('.v-seite-weg');
    k.setAttribute('aria-pressed', String(weg));
    k.setAttribute('aria-label', weg ? 'Seite ' + nr + ' behalten' : 'Seite ' + nr + ' entfernen');
    k.title = weg ? 'Doch behalten' : 'Seite entfernen';
    var scharf = e.scharf.has(nr);
    s.classList.toggle('scharf', scharf);
    var b = s.querySelector('.v-seite-scharf');
    b.innerHTML = (scharf ? AUGE : AUGE_ZU) + '<span>' + (scharf ? 'Scharf' : 'Verschwommen') + '</span>';
    b.setAttribute('aria-pressed', String(scharf));
    b.setAttribute('aria-label', 'Seite ' + nr + ' im Einblick ' + (scharf ? 'scharf (zum Verschwommen-Zeigen klicken)' : 'verschwommen (zum Scharf-Zeigen klicken)'));
    b.title = scharf ? 'Im Einblick lesbar – klicken zum Verschwommen-Zeigen' : 'Im Einblick verschwommen – klicken zum Scharf-Zeigen';
  }
  function scharfUmschalten(e, nr) {
    if (e.scharf.has(nr)) e.scharf.delete(nr); else e.scharf.add(nr);
    var s = e.raster && e.raster.querySelector('.v-seite[data-seite="' + nr + '"]');
    if (s) markierungZeigen(e, s);
    zahlZeigen(e);
    if (grossOffen === e) grossAktualisieren();
  }
  function umschalten(e, nr) {
    if (e.weg.has(nr)) e.weg.delete(nr);
    else {
      if (e.weg.size + 1 >= e.anzahl) { meldung(e, 'Mindestens eine Seite muss bleiben. Um die ganze Datei zu entfernen, nimm «Entfernen».', true); return; }
      e.weg.add(nr);
    }
    var s = e.raster && e.raster.querySelector('.v-seite[data-seite="' + nr + '"]');
    if (s) markierungZeigen(e, s);
    wegGeaendert(e);
  }
  function wegGeaendert(e) {
    zahlZeigen(e);
    meldung(e, e.weg.size ? seitenText(e.weg.size) + ' ' + (e.weg.size === 1 ? 'wird' : 'werden') + ' beim Speichern entfernt: ' + Array.from(e.weg).sort(function (a, b) { return a - b; }).join(', ') + '.' : '');
    if (e.alleZurueck) e.alleZurueck.hidden = !e.weg.size;
    umfangVorschlagen();
    if (grossOffen === e) grossAktualisieren();
  }

  // ---------- Grosse Ansicht ----------
  var dlg = null, grossOffen = null, grossNr = 1, grossAuftrag = 0;
  function grossBauen() {
    dlg = el('dialog', 'v-seite-gross');
    dlg.innerHTML = '<div class="v-gross-kopf"><strong data-g-titel></strong><button type="button" class="v-gross-zu" data-g-zu aria-label="Schliessen">×</button></div>'
      + '<div class="v-gross-bild" data-g-bild></div>'
      + '<div class="v-gross-fuss"><button type="button" class="knopf knopf-klein knopf-hell" data-g-zurueck>‹ Vorherige</button>'
      + '<span class="v-gross-mitte"><button type="button" class="knopf knopf-klein knopf-hell" data-g-scharf></button>'
      + '<button type="button" class="knopf knopf-klein" data-g-weg></button></span>'
      + '<button type="button" class="knopf knopf-klein knopf-hell" data-g-weiter>Nächste ›</button></div>';
    document.body.appendChild(dlg);
    dlg.querySelector('[data-g-zu]').addEventListener('click', function () { dlg.close(); });
    dlg.querySelector('[data-g-zurueck]').addEventListener('click', function () { blaettern(-1); });
    dlg.querySelector('[data-g-weiter]').addEventListener('click', function () { blaettern(1); });
    dlg.querySelector('[data-g-weg]').addEventListener('click', function () { umschalten(grossOffen, grossNr); });
    dlg.querySelector('[data-g-scharf]').addEventListener('click', function () { scharfUmschalten(grossOffen, grossNr); });
    dlg.addEventListener('click', function (ev) { if (ev.target === dlg) dlg.close(); });
    dlg.addEventListener('keydown', function (ev) {
      if (ev.key === 'ArrowLeft') { ev.preventDefault(); blaettern(-1); }
      if (ev.key === 'ArrowRight') { ev.preventDefault(); blaettern(1); }
    });
    dlg.addEventListener('close', function () { grossOffen = null; });
  }
  function grossZeigen(e, nr) {
    if (!dlg) grossBauen();
    grossOffen = e;
    grossNr = nr;
    if (!dlg.open) dlg.showModal();
    grossAktualisieren(true);
  }
  function blaettern(d) {
    if (!grossOffen) return;
    var n = grossNr + d;
    if (n < 1 || n > grossOffen.anzahl) return;
    grossNr = n;
    grossAktualisieren(true);
  }
  function grossAktualisieren(neuZeichnen) {
    var e = grossOffen;
    var weg = e.weg.has(grossNr);
    dlg.querySelector('[data-g-titel]').textContent = e.name + ' · Seite ' + grossNr + ' von ' + e.anzahl;
    var k = dlg.querySelector('[data-g-weg]');
    k.textContent = weg ? 'Seite doch behalten' : 'Diese Seite entfernen';
    k.classList.toggle('knopf-hell', weg);
    var sch = e.scharf.has(grossNr);
    var ks = dlg.querySelector('[data-g-scharf]');
    ks.innerHTML = (sch ? AUGE_ZU : AUGE) + ' ' + (sch ? 'Im Einblick verschwommen zeigen' : 'Im Einblick scharf zeigen');
    dlg.querySelector('[data-g-titel]').textContent += sch ? ' · im Einblick scharf' : ' · im Einblick verschwommen';
    dlg.querySelector('[data-g-zurueck]').disabled = grossNr <= 1;
    dlg.querySelector('[data-g-weiter]').disabled = grossNr >= e.anzahl;
    var box = dlg.querySelector('[data-g-bild]');
    box.classList.toggle('weg', weg);
    if (!neuZeichnen) return;
    var auftrag = ++grossAuftrag;
    var breite = Math.min(1100, Math.max(400, box.clientWidth || 800)) * Math.min(2, window.devicePixelRatio || 1);
    rendern(e.doc, grossNr, breite).then(function (c) {
      if (auftrag !== grossAuftrag) return;
      box.innerHTML = '';
      box.appendChild(c);
    });
  }

  // ---------- Beim Speichern: Seiten entfernen, Einblick erzeugen ----------
  var bereit = false;
  var knopf = form.querySelector('button[type="submit"]');

  function seitenEntfernen(e) {
    return Promise.all([pdfLib(), bytesHolen(e)]).then(function (r) {
      var lib = r[0];
      return lib.PDFDocument.load(r[1]).then(function (src) {
        var behalten = src.getPageIndices().filter(function (i) { return !e.weg.has(i + 1); });
        return lib.PDFDocument.create().then(function (neu) {
          return neu.copyPages(src, behalten).then(function (seiten) {
            seiten.forEach(function (s) { neu.addPage(s); });
            return neu.save({ useObjectStreams: true });
          });
        });
      });
    }).then(function (bytes) {
      var datei = new File([bytes], e.name, { type: 'application/pdf', lastModified: Date.now() });
      e.bytes = bytes;
      var neu = new Set();
      e.scharf.forEach(function (n) {
        if (e.weg.has(n)) return;
        var davor = 0;
        e.weg.forEach(function (w) { if (w < n) davor++; });
        neu.add(n - davor);
      });
      e.scharf = neu;
      var alt = e.doc;
      e.doc = null; // neu öffnen (für den Einblick)
      if (alt) { if (typeof alt.destroy === 'function') alt.destroy(); else if (alt.loadingTask) alt.loadingTask.destroy(); }
      if (e.datei) {
        e.datei = datei;
        neueUebernehmen();
      } else {
        var feld = form.querySelector('input[name="ersetzen[' + e.gespeichert + ']"]');
        if (!feld) {
          feld = el('input');
          feld.type = 'file';
          feld.name = 'ersetzen[' + e.gespeichert + ']';
          feld.hidden = true;
          form.appendChild(feld);
        }
        var dt = new DataTransfer();
        dt.items.add(datei);
        feld.files = dt.files;
      }
    });
  }

  function einblickErzeugen() {
    var pdfs = eintraege.filter(function (e) { return e.pdf && !entfernt(e); });
    var dt = new DataTransfer();
    var info = [];
    var kette = window.ftPdf.schriftBereit();
    pdfs.forEach(function (e) {
      kette = kette.then(function () {
        return docHolen(e).then(function (doc) {
          return window.ftPdf.einblick(doc, e.scharf, window.ftPdf.unscharfProPdf(pdfs.length)).then(function (r) {
            var d = { name: e.name, anzahl: r.anzahl, bilder: [] };
            r.bilder.forEach(function (b) {
              d.bilder.push({ k: dt.items.length, nr: b.nr, scharf: b.scharf });
              dt.items.add(new File([b.blob], 'seite.jpg', { type: 'image/jpeg' }));
            });
            info.push(d);
          });
        }).catch(function () { /* diese PDF ohne Einblick */ });
      });
    });
    return kette.then(function () {
      einblickInput.files = dt.files;
      einblickFeld.value = info.length ? JSON.stringify(info) : '';
    });
  }

  function knopfText(t) { if (knopf) { knopf.disabled = !!t; if (t) knopf.textContent = t; } }
  var knopfOriginal = knopf ? knopf.innerHTML : '';

  // Auswahl «scharf» pro PDF fürs Speichern: {"alt": {Nr: [Seiten]}, "neu": [[Seiten], …]}
  function scharfEintragen() {
    var daten = { alt: {}, neu: [], neu_geprueft: [] };
    eintraege.forEach(function (e) {
      if (e.gespeichert != null) { if (e.pdf) daten.alt[e.gespeichert] = sortiert(e.scharf); }
      else if (e.datei) { daten.neu.push(e.pdf ? sortiert(e.scharf) : [1]); daten.neu_geprueft.push(!!e.geprueft); }
    });
    if (scharfFeld) scharfFeld.value = JSON.stringify(daten);
  }
  function scharfGeaendert() {
    return eintraege.some(function (e) { return e.pdf && !entfernt(e) && sortiert(e.scharf).join(',') !== e.scharfAnfang; });
  }

  form.addEventListener('submit', function (ev) {
    if (bereit) return;
    scharfEintragen();
    var quelle = form.querySelector('input[name="quelle"]:checked');
    if (quelle && quelle.value === 'link') { einblickFeld.value = ''; einblickInput.files = new DataTransfer().files; return; }
    var summe = eintraege.reduce(function (s, e) { return s + (e.datei ? e.datei.size : 0); }, 0);
    if (limit && summe > limit) {
      ev.preventDefault(); ev.stopImmediatePropagation();
      zone.scrollIntoView({ behavior: 'smooth', block: 'center' });
      return;
    }
    var mitWeg = eintraege.filter(function (e) { return e.weg.size && !entfernt(e); });
    var einblick = einblickZeigen && einblickZeigen.checked && eintraege.some(function (e) { return e.pdf && !entfernt(e); })
      && (dateienGeaendert || mitWeg.length || !hatteEinblick || scharfGeaendert());
    if (!mitWeg.length && !einblick) return;

    ev.preventDefault();
    ev.stopImmediatePropagation();
    knopfText(mitWeg.length ? 'Seiten werden entfernt …' : 'Einblick wird vorbereitet …');
    var fehlerBei = null;
    var regel = einblick ? eintraege.reduce(function (p, e) { return p.then(function () { return regelPruefen(e); }); }, Promise.resolve()) : Promise.resolve();
    mitWeg.reduce(function (p, e) {
      return p.then(function () {
        return seitenEntfernen(e).then(function () { e.weg.clear(); }, function (f) { if (window.console) console.warn('Seiten entfernen:', f); fehlerBei = e; throw new Error('Seiten'); });
      });
    }, regel).then(function () {
      if (!einblick) return;
      knopfText('Einblick wird vorbereitet …');
      return einblickErzeugen();
    }).then(function () {
      scharfEintragen(); // nach dem Entfernen von Seiten mit der neuen Nummerierung
      bereit = true;
      if (knopf) { knopf.disabled = false; knopf.innerHTML = knopfOriginal; }
      form.requestSubmit ? form.requestSubmit() : form.submit();
    }).catch(function () {
      if (knopf) { knopf.disabled = false; knopf.innerHTML = knopfOriginal; }
      if (fehlerBei) {
        meldung(fehlerBei, 'Bei dieser PDF lassen sich keine Seiten entfernen (sie ist wohl geschützt). Hebe die Markierung auf, um sie unverändert zu speichern.', true);
        fehlerBei.el.scrollIntoView({ behavior: 'smooth', block: 'center' });
      }
    });
  }, true);

  aenderung();
})();

// ---------- Übersicht: nach Status, Fach und Titel auswählen ----------
(function () {
  'use strict';
  var bereich = document.querySelector('[data-v-filter]');
  if (!bereich) return;
  var eintraege = Array.prototype.slice.call(document.querySelectorAll('.v-liste > .v-eintrag'));
  var statusKnoepfe = Array.prototype.slice.call(document.querySelectorAll('[data-status-filter]'));
  var fachKnoepfe = Array.prototype.slice.call(bereich.querySelectorAll('[data-fach-filter]'));
  var suche = bereich.querySelector('[data-v-suche]');
  var treffer = bereich.querySelector('[data-v-treffer]');
  var trefferWort = bereich.querySelector('[data-v-treffer-wort]');
  var zurueck = bereich.querySelector('[data-v-zuruecksetzen]');
  var leer = document.querySelector('[data-v-leer]');
  var SPEICHER = 'ft-verwaltung-auswahl';

  // Auswahl bleibt erhalten, wenn man ein Material bearbeitet und zurückkommt
  var zustand = { status: '', fach: '', suche: '' };
  try { var g = JSON.parse(sessionStorage.getItem(SPEICHER) || 'null'); if (g) zustand = { status: g.status || '', fach: g.fach || '', suche: g.suche || '' }; } catch (e) {}
  if (!fachKnoepfe.some(function (k) { return k.getAttribute('data-fach-filter') === zustand.fach; })) zustand.fach = '';
  suche.value = zustand.suche;

  function hatFach(el, fach) { return (' ' + el.getAttribute('data-faecher') + ' ').indexOf(' ' + fach + ' ') !== -1; }
  function passtText(el, begriffe) { var t = el.getAttribute('data-suche') || ''; return begriffe.every(function (b) { return t.indexOf(b) !== -1; }); }

  function anwenden() {
    var begriffe = zustand.suche.toLowerCase().trim().split(/\s+/).filter(Boolean);
    var n = 0;
    var proFach = {};
    eintraege.forEach(function (el) {
      var grund = (!zustand.status || el.getAttribute('data-status') === zustand.status) && passtText(el, begriffe);
      if (grund) el.getAttribute('data-faecher').split(' ').forEach(function (f) { proFach[f] = (proFach[f] || 0) + 1; });
      var sichtbar = grund && (!zustand.fach || hatFach(el, zustand.fach));
      el.hidden = !sichtbar;
      if (sichtbar) n++;
    });
    var alleGrund = eintraege.filter(function (el) { return (!zustand.status || el.getAttribute('data-status') === zustand.status) && passtText(el, begriffe); }).length;
    statusKnoepfe.forEach(function (k) { k.setAttribute('aria-pressed', String(k.getAttribute('data-status-filter') === zustand.status)); });
    fachKnoepfe.forEach(function (k) {
      var f = k.getAttribute('data-fach-filter');
      k.setAttribute('aria-pressed', String(f === zustand.fach));
      var z = k.querySelector('[data-zahl]');
      var anzahl = f ? (proFach[f] || 0) : alleGrund;
      if (z) z.textContent = anzahl;
      k.classList.toggle('ist-leer', !anzahl);
    });
    treffer.textContent = n;
    trefferWort.textContent = n === 1 ? 'Material' : 'Materialien';
    zurueck.hidden = !(zustand.status || zustand.fach || zustand.suche.trim());
    if (leer) leer.hidden = n !== 0;
    try { sessionStorage.setItem(SPEICHER, JSON.stringify(zustand)); } catch (e) {}
  }

  statusKnoepfe.forEach(function (k) {
    k.addEventListener('click', function () {
      var s = k.getAttribute('data-status-filter');
      zustand.status = zustand.status === s ? '' : s; // nochmals klicken: wieder alle
      anwenden();
    });
  });
  fachKnoepfe.forEach(function (k) {
    k.addEventListener('click', function () { zustand.fach = k.getAttribute('data-fach-filter'); anwenden(); });
  });
  suche.addEventListener('input', function () { zustand.suche = suche.value; anwenden(); });
  zurueck.addEventListener('click', function () { zustand = { status: '', fach: '', suche: '' }; suche.value = ''; anwenden(); });
  anwenden();

  // Nach dem Speichern zum bearbeiteten Material springen. Die Auswahl bleibt dabei, wie sie ist:
  // Passt das Material nicht mehr dazu (z. B. Entwurf veröffentlicht, während nur Entwürfe gezeigt
  // werden), geht es beim nächsten sichtbaren Material weiter.
  if (location.hash.indexOf('#m-') === 0) {
    var ziel = document.getElementById(decodeURIComponent(location.hash.slice(1)));
    if (ziel && ziel.hidden) {
      var pos = eintraege.indexOf(ziel);
      var danach = eintraege.slice(pos + 1).filter(function (el) { return !el.hidden; })[0];
      var davor = eintraege.slice(0, Math.max(pos, 0)).filter(function (el) { return !el.hidden; }).pop();
      ziel = danach || davor || null;
    }
    if (ziel) {
      ziel.classList.add('v-markiert');
      setTimeout(function () { ziel.scrollIntoView({ block: 'center' }); }, 0);
      setTimeout(function () { ziel.classList.remove('v-markiert'); }, 2500);
    } else if (leer && !leer.hidden) {
      setTimeout(function () { leer.scrollIntoView({ block: 'center' }); }, 0);
    }
  }
})();

// ---------- Einblick für bestehende Materialien erstellen ----------
(function () {
  'use strict';
  var bereich = document.querySelector('[data-einblick-erstellen]');
  if (!bereich || !window.ftPdf) return;
  var P = window.ftPdf;
  var start = bereich.querySelector('[data-einblick-start]');
  var stand = bereich.querySelector('[data-einblick-stand]');
  var balken = bereich.querySelector('[data-einblick-balken]');
  var csrf = bereich.querySelector('input[name="csrf"]').value;
  var eintraege = Array.prototype.slice.call(bereich.querySelectorAll('li[data-material]'));
  var alleNeu = bereich.hasAttribute('data-alle'); // «Alle Einblicke neu erstellen»
  var laeuft = false;

  function status(li, text, art) {
    li.querySelector('[data-status]').textContent = text;
    li.className = art || '';
    li.querySelector('.v-einblick-zeichen').textContent = art === 'fertig' ? '✓' : art === 'fehler' ? '!' : art === 'arbeit' ? '…' : '•';
  }

  // Ein Material: zuerst die Regel prüfen (Seite 1 = Titelbild → Seiten 1–3 lesbar), dann bei Bedarf den Einblick
  // neu erstellen. Rückgabe: { pdfs, regel: Anzahl PDFs mit mehr lesbaren Seiten, neu: Einblick erstellt? }
  function material(li) {
    var id = li.getAttribute('data-material');
    var pdfs = JSON.parse(li.getAttribute('data-pdfs') || '[]');
    var bild = li.getAttribute('data-bild') || '';
    var regel = { scharf: {}, geprueft: [] };
    var mehr = 0;
    var vorrat = {}; // schon geladene PDFs (für den Einblick nicht zweimal laden)
    function laden(pdf) {
      if (vorrat[pdf.nr]) return Promise.resolve(vorrat[pdf.nr]);
      return fetch('verwaltung-material.php?id=' + encodeURIComponent(id) + '&pdf=' + pdf.nr, { credentials: 'same-origin' })
        .then(function (r) { if (!r.ok) throw new Error('Laden'); return r.arrayBuffer(); })
        .then(function (b) { return new Uint8Array(b); });
    }
    var pruefen = bild ? pdfs.filter(function (p) { return p.regel; }) : [];
    return pruefen.reduce(function (kette, pdf) {
      return kette.then(function () {
        return laden(pdf).then(function (bytes) {
          vorrat[pdf.nr] = bytes;
          return P.oeffnen(bytes).then(function (doc) {
            return P.wieTitelbild(doc, bild).then(function (gleich) {
              regel.geprueft.push(pdf.nr);
              var wahl = gleich ? P.regelScharf(doc.numPages) : [1];
              if (wahl.join(',') !== '1') { pdf.scharf = wahl; regel.scharf[pdf.nr] = wahl; mehr++; }
              if (doc.loadingTask) doc.loadingTask.destroy();
            });
          });
        }).catch(function () { /* nicht lesbar: ungeprüft lassen */ });
      });
    }, Promise.resolve()).then(function () {
      var form = new FormData();
      form.append('csrf', csrf);
      form.append('id', id);
      form.append('regel', JSON.stringify(regel));
      // Einblick vorhanden und nichts geändert: nur vermerken, dass geprüft ist
      if (li.hasAttribute('data-einblick') && !alleNeu && !mehr) {
        form.append('nur_regel', '1');
        return senden(form).then(function () { return { pdfs: 0, regel: 0, neu: false }; });
      }
      var info = [];
      var nr = 0;
      return pdfs.reduce(function (kette, pdf) {
        return kette.then(function () {
          return laden(pdf)
            .then(function (b) { delete vorrat[pdf.nr]; return P.oeffnen(b); })
            .then(function (doc) {
              return P.einblick(doc, pdf.scharf, P.unscharfProPdf(pdfs.length)).then(function (e) {
                var d = { name: pdf.name, anzahl: e.anzahl, bilder: [] };
                e.bilder.forEach(function (b) { d.bilder.push({ k: nr, nr: b.nr, scharf: b.scharf }); form.append('einblick[]', b.blob, 'seite.jpg'); nr++; });
                info.push(d);
                if (doc.loadingTask) doc.loadingTask.destroy();
              });
            })
            .catch(function () { /* diese PDF lässt sich nicht lesen – ohne sie weiter */ });
        });
      }, Promise.resolve()).then(function () {
        if (!info.length) throw new Error('Die PDF lässt sich nicht lesen (vielleicht geschützt).');
        form.append('einblick_info', JSON.stringify(info));
        return senden(form).then(function () { return { pdfs: info.length, regel: mehr, neu: true }; });
      });
    });
  }
  function senden(form) {
    return fetch('verwaltung-einblick.php', { method: 'POST', body: form, credentials: 'same-origin' })
      .then(function (r) { return r.json().catch(function () { return { ok: false, fehler: 'Antwort des Servers unklar.' }; }); })
      .then(function (j) { if (!j.ok) throw new Error(j.fehler || 'Fehler'); return j; });
  }

  start.addEventListener('click', function () {
    if (laeuft) return;
    laeuft = true;
    start.disabled = true;
    balken.hidden = false;
    var fertig = 0, geprueft = 0, mitRegel = 0, fehler = 0;
    window.addEventListener('beforeunload', warnen);
    P.schriftBereit().then(function () {
      return eintraege.reduce(function (kette, li, i) {
        return kette.then(function () {
          stand.textContent = 'Material ' + (i + 1) + ' von ' + eintraege.length + ' …';
          status(li, 'wird erstellt …', 'arbeit');
          li.scrollIntoView({ block: 'nearest' });
          return material(li).then(function (r) {
            if (r.regel) mitRegel++;
            if (!r.neu) { geprueft++; status(li, 'geprüft, bleibt wie er ist', 'fertig'); return; }
            fertig++;
            status(li, (r.regel ? 'fertig, Seite 1 ist das Titelbild: Seiten 2 und 3 lesbar' : 'fertig') + (r.pdfs > 1 ? ' (' + r.pdfs + ' PDFs)' : ''), 'fertig');
          }, function (f) {
            fehler++;
            status(li, f.message, 'fehler');
          }).then(function () {
            balken.firstElementChild.style.width = Math.round((i + 1) / eintraege.length * 100) + '%';
          });
        });
      }, Promise.resolve());
    }).then(function () {
      window.removeEventListener('beforeunload', warnen);
      laeuft = false;
      stand.textContent = 'Fertig: ' + fertig + (fertig === 1 ? ' Einblick erstellt' : ' Einblicke erstellt')
        + (mitRegel ? ' (davon ' + mitRegel + ' mit lesbaren Seiten 2 und 3)' : '')
        + (geprueft ? ', ' + geprueft + ' geprüft und unverändert' : '')
        + (fehler ? ', ' + fehler + ' mit Problem (siehe Liste).' : '.');
      start.innerHTML = 'Zu meinen Materialien';
      start.disabled = false;
      start.addEventListener('click', function () { location.href = 'verwaltung.php'; }, { once: true });
    });
  });
  function warnen(e) { e.preventDefault(); e.returnValue = ''; }
})();

// ---------- Formular: Unterkategorien nur für die gewählten Fächer zeigen ----------
(function () {
  'use strict';
  var bloecke = document.querySelectorAll('[data-themen-fach]');
  if (!bloecke.length) return;
  function zeigen() {
    Array.prototype.forEach.call(bloecke, function (b) {
      var fach = document.querySelector('input[name="faecher[]"][value="' + b.getAttribute('data-themen-fach') + '"]');
      b.hidden = !(fach && fach.checked);
    });
  }
  document.addEventListener('change', function (e) {
    var t = e.target;
    if (t.name === 'faecher[]') zeigen();
    if (t.name !== 'themen[]') return;
    // zweite Ebene: «Schall» gewählt → «Schall und Licht» auch; übergeordnete abgewählt → genauere auch
    if (t.checked && t.getAttribute('data-eltern')) {
      var oben = document.querySelector('input[name="themen[]"][value="' + t.getAttribute('data-eltern') + '"]');
      if (oben) oben.checked = true;
    }
    if (!t.checked) {
      Array.prototype.forEach.call(document.querySelectorAll('input[name="themen[]"][data-eltern="' + t.value + '"]'), function (k) { k.checked = false; });
    }
  });
  zeigen();
})();

// ---------- Alle Dateien übernommener Materialien auf einmal hochladen (verwaltung-dateien.php) ----------
(function () {
  'use strict';
  var bereich = document.querySelector('[data-sammel]');
  if (!bereich || !bereich.querySelector('[data-sammel-zone]')) return;
  var zone = bereich.querySelector('[data-sammel-zone]');
  var input = zone.querySelector('input[type=file]');
  var stand = bereich.querySelector('[data-sammel-stand]');
  var balken = bereich.querySelector('[data-sammel-balken]');
  var unbekanntFeld = bereich.querySelector('[data-sammel-unbekannt]');
  var csrf = bereich.querySelector('input[name="csrf"]').value;
  var limit = parseInt(zone.getAttribute('data-limit'), 10) || 0;
  var zeilen = {}; // vergleichbarer Dateiname → Zeile der Liste
  Array.prototype.forEach.call(bereich.querySelectorAll('li[data-schluessel]'), function (li) { zeilen[li.getAttribute('data-schluessel')] = li; });
  var laeuft = false;

  // gleich wie import_dateiname() in inc/inhalt.php
  function schluessel(name) {
    return name.replace(/\\/g, '/').split('/').pop().normalize('NFC').toLowerCase()
      .replace(/\s*\(\d+\)(?=\.[a-z0-9]+$)/, '').trim().replace(/[\s_]+/g, '_');
  }
  function status(li, text, art) {
    li.querySelector('[data-status]').textContent = text;
    li.className = art || '';
    li.querySelector('.v-einblick-zeichen').textContent = art === 'fertig' ? '✓' : art === 'fehler' ? '!' : art === 'arbeit' ? '…' : '•';
  }

  // Inhalt einer ZIP-Datei: [{ name, holen() → Promise<Blob> }] (liest nur, was gebraucht wird)
  function zipLesen(datei) {
    var fehler = function () { return new Error('«' + datei.name + '» lässt sich nicht öffnen. Bitte entpacken und die PDFs hierher ziehen.'); };
    var ab = Math.max(0, datei.size - 66000);
    return datei.slice(ab).arrayBuffer().then(function (b) {
      var v = new DataView(b), p = b.byteLength - 22;
      while (p >= 0 && v.getUint32(p, true) !== 0x06054b50) p--;
      if (p < 0) throw fehler();
      var n = v.getUint16(p + 10, true), laenge = v.getUint32(p + 12, true), start = v.getUint32(p + 16, true);
      if (n === 0xffff || start === 0xffffffff) throw fehler();
      return datei.slice(start, start + laenge).arrayBuffer().then(function (z) {
        var d = new DataView(z), q = 0, liste = [];
        for (var i = 0; i < n; i++) {
          if (d.getUint32(q, true) !== 0x02014b50) throw fehler();
          var nl = d.getUint16(q + 28, true);
          liste.push(eintrag(d.getUint16(q + 10, true), d.getUint32(q + 20, true), d.getUint32(q + 42, true),
            new TextDecoder().decode(new Uint8Array(z, q + 46, nl))));
          q += 46 + nl + d.getUint16(q + 30, true) + d.getUint16(q + 32, true);
        }
        return liste;
      });
    });
    function eintrag(art, groesse, ort, name) {
      return { name: name, holen: function () {
        return datei.slice(ort, ort + 30).arrayBuffer().then(function (k) {
          var h = new DataView(k), von = ort + 30 + h.getUint16(26, true) + h.getUint16(28, true);
          var roh = datei.slice(von, von + groesse);
          if (art === 0) return roh;
          if (art !== 8 || !window.DecompressionStream) throw fehler();
          return new Response(roh.stream().pipeThrough(new DecompressionStream('deflate-raw'))).blob();
        });
      } };
    }
  }

  function hochladen(li, blob) {
    var name = li.getAttribute('data-name');
    if (limit && blob.size > limit) return Promise.reject(new Error('zu gross für den Server'));
    var form = new FormData();
    form.append('csrf', csrf);
    form.append('aktion', 'datei');
    form.append('datei', new File([blob], name, { type: 'application/pdf' }));
    return fetch('verwaltung-dateien.php', { method: 'POST', body: form, credentials: 'same-origin' })
      .then(function (r) { return r.json().catch(function () { return { ok: false, fehler: 'Antwort des Servers unklar' }; }); })
      .then(function (j) { if (!j.ok) throw new Error(j.fehler || 'Fehler'); return j; });
  }

  function starten(dateien) {
    if (laeuft || !dateien.length) return;
    laeuft = true;
    zone.setAttribute('aria-disabled', 'true');
    unbekanntFeld.hidden = true;
    stand.textContent = 'Dateien werden gelesen …';
    var probleme = [];
    Promise.all(dateien.map(function (d) {
      if (!/\.zip$/i.test(d.name)) return [{ name: d.name, holen: function () { return Promise.resolve(d); } }];
      return zipLesen(d).catch(function (f) { probleme.push(f.message); return []; });
    })).then(function (listen) {
      var arbeit = [], gesehen = {}, unbekannt = [], schonDa = 0;
      [].concat.apply([], listen).forEach(function (e) {
        if (!/\.pdf$/i.test(e.name) || /(^|\/)(__MACOSX\/|\._)/.test(e.name)) return;
        var s = schluessel(e.name), li = zeilen[s];
        if (gesehen[s]) return;
        gesehen[s] = true;
        if (!li) { unbekannt.push(e.name.split('/').pop()); return; }
        if (li.classList.contains('fertig')) { schonDa++; return; }
        arbeit.push({ li: li, holen: e.holen });
      });
      if (unbekannt.length) probleme.push((unbekannt.length === 1 ? 'Diese Datei gehört' : unbekannt.length + ' Dateien gehören') + ' zu keinem Material in der Liste: ' + unbekannt.slice(0, 5).join(', ') + (unbekannt.length > 5 ? ' …' : ''));
      if (probleme.length) { unbekanntFeld.textContent = probleme.join(' '); unbekanntFeld.hidden = false; }
      if (!arbeit.length) {
        stand.textContent = schonDa ? (schonDa === 1 ? 'Diese Datei ist' : 'Alle ' + schonDa + ' Dateien sind') + ' schon auf dem Server und den Materialien zugeordnet. Du musst sie nicht nochmals hochladen.' : 'Keine passende PDF gefunden.';
        return;
      }
      window.addEventListener('beforeunload', warnen);
      balken.hidden = false;
      balken.firstElementChild.style.width = '0';
      var gut = 0, schlecht = 0;
      return arbeit.reduce(function (kette, a, i) {
        return kette.then(function () {
          stand.textContent = 'Datei ' + (i + 1) + ' von ' + arbeit.length + ' wird hochgeladen …';
          status(a.li, 'wird hochgeladen …', 'arbeit');
          return a.holen().then(function (b) { return hochladen(a.li, b); }).then(function () {
            gut++;
            status(a.li, 'hochgeladen', 'fertig');
          }, function (f) {
            schlecht++;
            status(a.li, f.message, 'fehler');
          }).then(function () { balken.firstElementChild.style.width = Math.round((i + 1) / arbeit.length * 100) + '%'; });
        });
      }, Promise.resolve()).then(function () {
        window.removeEventListener('beforeunload', warnen);
        if (!schlecht && !probleme.length) { location.href = 'verwaltung-dateien.php?hochgeladen=' + gut; return; } // bestätigt und zeigt den nächsten Schritt
        stand.textContent = gut + (gut === 1 ? ' Datei' : ' Dateien') + ' hochgeladen' + (schlecht ? ', ' + schlecht + ' mit Problem (siehe Liste). Lege dieselben Dateien noch einmal ab: Es fehlen nur noch diese.' : '.');
      });
    }).then(function () {
      laeuft = false;
      zone.removeAttribute('aria-disabled');
      input.value = '';
    });
  }
  function warnen(e) { e.preventDefault(); e.returnValue = ''; }

  input.addEventListener('change', function () { starten(Array.prototype.slice.call(input.files)); });
  ['dragenter', 'dragover'].forEach(function (t) {
    zone.addEventListener(t, function (e) { e.preventDefault(); zone.classList.add('drueber'); });
  });
  ['dragleave', 'drop'].forEach(function (t) {
    zone.addEventListener(t, function () { zone.classList.remove('drueber'); });
  });
  zone.addEventListener('drop', function (e) {
    e.preventDefault();
    starten(Array.prototype.slice.call(e.dataTransfer.files));
  });
})();

// ---------- Übersicht: Materialien ankreuzen und als Materialpaket zusammenstellen ----------
(function () {
  var leiste = document.querySelector('[data-paketleiste]');
  if (!leiste) return;
  var los = leiste.querySelector('[data-paket-los]');
  var anzahl = leiste.querySelector('[data-paket-anzahl]');
  var SPEICHER = 'ft-verwaltung-paketwahl';
  function boxen() { return Array.prototype.slice.call(document.querySelectorAll('[data-paket-wahl]')); }
  function aktualisieren() {
    var ids = boxen().filter(function (b) { return b.checked; }).map(function (b) { return b.value; });
    leiste.hidden = !ids.length;
    anzahl.textContent = ids.length;
    los.href = 'verwaltung-material.php?paket=' + (ids.length ? ids.map(encodeURIComponent).join(',') : '1');
    try { if (ids.length) sessionStorage.setItem(SPEICHER, JSON.stringify(ids)); else sessionStorage.removeItem(SPEICHER); } catch (e) {}
  }
  // Angekreuztes bleibt angekreuzt, auch wenn die Seite nach «Veröffentlichen» usw. neu lädt
  try {
    var gemerkt = JSON.parse(sessionStorage.getItem(SPEICHER) || '[]');
    if (gemerkt.length) boxen().forEach(function (b) { if (gemerkt.indexOf(b.value) !== -1) b.checked = true; });
  } catch (e) {}
  document.addEventListener('change', function (e) { if (e.target.matches('[data-paket-wahl]')) aktualisieren(); });
  leiste.querySelector('[data-paket-leeren]').addEventListener('click', function () {
    boxen().forEach(function (b) { b.checked = false; });
    aktualisieren();
  });
  // Mit dem Zusammenstellen ist die Auswahl erledigt
  los.addEventListener('click', function () { try { sessionStorage.removeItem(SPEICHER); } catch (e) {} });
  aktualisieren(); // z. B. nach «Zurück» im Browser
})();

// ---------- Original ansehen: alle Seiten scharf, ohne Schriftzug (nur für die Verwaltung) ----------
// Jede PDF wird erst geladen, wenn man zu ihr scrollt; die Seiten werden nacheinander gezeichnet.
(function () {
  var bereich = document.querySelector('[data-original]');
  if (!bereich || !window.ftPdf) return;
  var P = window.ftPdf;
  var GROESSEN = { klein: 170, mittel: 260, gross: 560 };
  var AUGE = '<svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2.062 12.348a1 1 0 0 1 0-.696 10.75 10.75 0 0 1 19.876 0 1 1 0 0 1 0 .696 10.75 10.75 0 0 1-19.876 0"/><circle cx="12" cy="12" r="3"/></svg>';
  var dpr = Math.min(2, window.devicePixelRatio || 1);

  function el(tag, klasse, text) {
    var x = document.createElement(tag);
    if (klasse) x.className = klasse;
    if (text !== undefined) x.textContent = text;
    return x;
  }
  function seitenText(n) { return n === 1 ? '1 Seite' : n + ' Seiten'; }

  // ---------- Seitengrösse (bleibt gespeichert) ----------
  var groesse = 'mittel';
  try { groesse = localStorage.getItem('ft-original-groesse') || groesse; } catch (e) {}
  if (!GROESSEN[groesse]) groesse = 'mittel';
  function groesseSetzen(g) {
    groesse = g;
    bereich.style.setProperty('--seite-breite', GROESSEN[g] + 'px');
    document.querySelectorAll('[data-groesse]').forEach(function (b) { b.setAttribute('aria-pressed', b.getAttribute('data-groesse') === g ? 'true' : 'false'); });
    try { localStorage.setItem('ft-original-groesse', g); } catch (e) {}
    // grösser als gezeichnet? Diese Seiten noch einmal schärfer zeichnen, sobald sie sichtbar sind
    dateien.forEach(function (d) { d.seiten.forEach(function (s) { if (s.breite && s.breite < breiteFuer(s.fig) * 0.85) { s.breite = 0; seitenBeobachter.observe(s.fig); } }); });
  }
  document.querySelectorAll('[data-groesse]').forEach(function (b) {
    b.addEventListener('click', function () { groesseSetzen(b.getAttribute('data-groesse')); });
  });
  var sprung = document.querySelector('[data-original-sprung]');
  if (sprung) sprung.addEventListener('change', function () {
    var ziel = sprung.value && document.getElementById(sprung.value);
    if (ziel) ziel.scrollIntoView({ behavior: 'smooth', block: 'start' });
    sprung.value = '';
  });

  // ---------- PDFs laden (höchstens 4 gleichzeitig offen; fertig gezeichnete werden wieder geschlossen) ----------
  var dateien = Array.prototype.slice.call(bereich.querySelectorAll('[data-original-pdf]')).map(function (box) {
    return { box: box, url: box.getAttribute('data-original-pdf'), name: box.getAttribute('data-name') || '',
      scharf: new Set(JSON.parse(box.getAttribute('data-scharf') || '[]')), doc: null, laden: null, anzahl: 0, seiten: [], aufgebaut: false };
  });
  var offen = [];
  function oeffnen(d) {
    if (d.doc) return Promise.resolve(d.doc);
    if (!d.laden) {
      d.laden = fetch(d.url, { credentials: 'same-origin' })
        .then(function (r) { if (!r.ok) throw new Error('Laden'); return r.arrayBuffer(); })
        .then(function (b) { return P.oeffnen(new Uint8Array(b)); })
        .then(function (doc) { d.doc = doc; offen.push(d); aufraeumen(d); return doc; });
      d.laden.catch(function () { d.laden = null; });
    }
    return d.laden;
  }
  function fertig(d) { return d.seiten.length && d.seiten.every(function (s) { return s.breite > 0; }); }
  function aufraeumen(behalten) {
    while (offen.length > 4) {
      var i = -1;
      for (var k = 0; k < offen.length; k++) {
        if (offen[k] !== behalten && offen[k] !== gross.d && !offen[k].arbeit && fertig(offen[k])) { i = k; break; }
      }
      if (i < 0) return;
      var x = offen.splice(i, 1)[0];
      try { x.doc.destroy(); } catch (e) {}
      x.doc = null; x.laden = null;
    }
  }

  // ---------- Zeichnen: eine Seite nach der anderen ----------
  var schlange = Promise.resolve();
  function einreihen(f) { var p = schlange.then(f); schlange = p.catch(function () {}); return p; }
  function breiteFuer(fig) { return Math.max(300, Math.min(1400, Math.round((fig.clientWidth || GROESSEN[groesse]) * dpr))); }
  function alsBild(c) {
    return new Promise(function (ok) { c.toBlob(function (b) { ok(b); }, 'image/jpeg', 0.92); });
  }
  function seiteZeichnen(s) {
    if (s.breite || s.wartet) return;
    s.wartet = true;
    var d = s.d;
    einreihen(function () {
      var breite = breiteFuer(s.fig);
      d.arbeit = (d.arbeit || 0) + 1;
      return oeffnen(d).then(function (doc) { return P.rendern(doc, s.nr, breite); })
        .then(function (c) {
          s.knopf.style.aspectRatio = c.width + ' / ' + c.height;
          return alsBild(c);
        })
        .then(function (blob) {
          if (!blob) throw new Error('Bild');
          if (s.url) URL.revokeObjectURL(s.url);
          s.url = URL.createObjectURL(blob);
          s.img.src = s.url;
          s.breite = breite;
          s.fig.classList.remove('laedt', 'fehler');
        })
        .catch(function () { s.fig.classList.add('fehler'); s.fig.classList.remove('laedt'); })
        .then(function () { s.wartet = false; d.arbeit--; if (fertig(d)) aufraeumen(null); });
    });
  }
  var seitenBeobachter = new IntersectionObserver(function (eintraege) {
    eintraege.forEach(function (e) {
      if (!e.isIntersecting) return;
      seitenBeobachter.unobserve(e.target);
      seiteZeichnen(e.target._seite);
    });
  }, { rootMargin: '900px 0px' });

  // ---------- Eine PDF aufbauen: Platzhalter für jede Seite ----------
  function aufbauen(d) {
    if (d.aufgebaut) return;
    d.aufgebaut = true;
    var ziel = d.box.querySelector('[data-seiten]');
    var zahl = d.box.querySelector('[data-seitenzahl]');
    ziel.innerHTML = '<p class="v-hinweis">PDF wird geladen …</p>';
    oeffnen(d).then(function (doc) {
      d.anzahl = doc.numPages;
      if (zahl) zahl.textContent = seitenText(d.anzahl) + ' · ' + zahl.textContent;
      return doc.getPage(1).then(function (p) { var v = p.getViewport({ scale: 1 }); return v.width / v.height; });
    }).then(function (verhaeltnis) {
      ziel.innerHTML = '';
      for (var nr = 1; nr <= d.anzahl; nr++) {
        var fig = el('figure', 'v-original-seite laedt');
        var knopf = el('button', 'v-original-bild');
        knopf.type = 'button';
        knopf.style.aspectRatio = String(verhaeltnis);
        knopf.setAttribute('aria-label', 'Seite ' + nr + ' gross ansehen');
        var img = el('img');
        img.alt = 'Seite ' + nr;
        img.decoding = 'async';
        knopf.appendChild(img);
        fig.appendChild(knopf);
        var cap = el('figcaption', '', 'Seite ' + nr);
        if (d.scharf.has(nr)) {
          var b = el('span', 'v-original-einblick');
          b.title = 'Im Einblick für Besucher lesbar (mit Schriftzug)';
          b.innerHTML = AUGE + '<span>Einblick</span>';
          cap.appendChild(b);
        }
        fig.appendChild(cap);
        ziel.appendChild(fig);
        var s = { d: d, nr: nr, fig: fig, knopf: knopf, img: img, breite: 0 };
        fig._seite = s;
        d.seiten.push(s);
        knopf.addEventListener('click', (function (s) { return function () { grossZeigen(s.d, s.nr); }; })(s));
        seitenBeobachter.observe(fig);
      }
    }).catch(function () {
      d.aufgebaut = false;
      ziel.innerHTML = '';
      ziel.appendChild(el('p', 'v-hinweis v-fehlt', 'Diese PDF lässt sich hier nicht anzeigen (vielleicht geschützt). Öffne sie in einem neuen Tab.'));
    });
  }
  var dateiBeobachter = new IntersectionObserver(function (eintraege) {
    eintraege.forEach(function (e) {
      if (!e.isIntersecting) return;
      var d = e.target._datei;
      if (!d.box.open) return;
      dateiBeobachter.unobserve(e.target);
      aufbauen(d);
    });
  }, { rootMargin: '600px 0px' });
  dateien.forEach(function (d) {
    d.box._datei = d;
    dateiBeobachter.observe(d.box);
    d.box.addEventListener('toggle', function () { if (d.box.open && !d.aufgebaut) aufbauen(d); });
  });

  // ---------- Grosse Ansicht mit Blättern ----------
  var gross = { dlg: null, d: null, nr: 1, auftrag: 0 };
  function grossBauen() {
    var dlg = el('dialog', 'v-seite-gross v-original-gross');
    dlg.innerHTML = '<div class="v-gross-kopf"><strong data-g-titel></strong><button type="button" class="v-gross-zu" data-g-zu aria-label="Schliessen">×</button></div>'
      + '<div class="v-gross-bild" data-g-bild></div>'
      + '<div class="v-gross-fuss"><button type="button" class="knopf knopf-klein knopf-hell" data-g-zurueck>‹ Vorherige</button>'
      + '<span class="v-gross-mitte" data-g-info></span>'
      + '<button type="button" class="knopf knopf-klein knopf-hell" data-g-weiter>Nächste ›</button></div>';
    document.body.appendChild(dlg);
    dlg.querySelector('[data-g-zu]').addEventListener('click', function () { dlg.close(); });
    dlg.querySelector('[data-g-zurueck]').addEventListener('click', function () { blaettern(-1); });
    dlg.querySelector('[data-g-weiter]').addEventListener('click', function () { blaettern(1); });
    dlg.addEventListener('click', function (ev) { if (ev.target === dlg) dlg.close(); });
    dlg.addEventListener('keydown', function (ev) {
      if (ev.key === 'ArrowLeft') { ev.preventDefault(); blaettern(-1); }
      if (ev.key === 'ArrowRight') { ev.preventDefault(); blaettern(1); }
    });
    dlg.addEventListener('close', function () { gross.d = null; });
    gross.dlg = dlg;
  }
  function grossZeigen(d, nr) {
    if (!gross.dlg) grossBauen();
    gross.d = d;
    gross.nr = nr;
    if (!gross.dlg.open) gross.dlg.showModal();
    grossZeichnen();
  }
  function blaettern(r) {
    if (!gross.d) return;
    var n = gross.nr + r;
    if (n < 1 || n > gross.d.anzahl) return;
    gross.nr = n;
    grossZeichnen();
  }
  function grossZeichnen() {
    var d = gross.d, nr = gross.nr, dlg = gross.dlg;
    dlg.querySelector('[data-g-titel]').textContent = d.name + ' · Seite ' + nr + ' von ' + d.anzahl;
    dlg.querySelector('[data-g-info]').textContent = d.scharf.has(nr) ? 'Im Einblick lesbar (mit Schriftzug)' : 'Im Einblick verschwommen';
    dlg.querySelector('[data-g-zurueck]').disabled = nr <= 1;
    dlg.querySelector('[data-g-weiter]').disabled = nr >= d.anzahl;
    var box = dlg.querySelector('[data-g-bild]');
    var auftrag = ++gross.auftrag;
    var breite = Math.min(1400, Math.max(500, (box.clientWidth || 900) - 28)) * dpr;
    box.classList.add('laedt');
    oeffnen(d).then(function (doc) { return P.rendern(doc, nr, breite); }).then(function (c) {
      if (auftrag !== gross.auftrag) return;
      box.classList.remove('laedt');
      box.innerHTML = '';
      c.style.width = Math.round(c.width / dpr) + 'px';
      box.appendChild(c);
      box.scrollTop = 0;
    }).catch(function () {
      if (auftrag !== gross.auftrag) return;
      box.classList.remove('laedt');
      box.textContent = 'Diese Seite lässt sich nicht anzeigen.';
    });
  }

  groesseSetzen(groesse);
})();
