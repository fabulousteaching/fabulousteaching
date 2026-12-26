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

  // ---------- Live-Vorschau der Karte ----------
  var vorschau = document.querySelector('.v-vorschau-karte');
  var form = document.querySelector('.v-formular');
  if (vorschau && form) {
    var karte = vorschau.querySelector('.karte');
    var bildBox = karte.querySelector('.karte-bild');
    var bildUrl = null;

    function wert(name) { var f = form.elements[name]; return f ? String(f.value || '').trim() : ''; }
    function gewaehlt(name) { return alle('input[name="' + name + '"]:checked', form); }

    function badges() {
      var links = bildBox.querySelector('.abzeichen.links');
      var rechts = bildBox.querySelector('.abzeichen.rechts');
      if (!links) { links = document.createElement('div'); links.className = 'abzeichen links'; bildBox.appendChild(links); }
      if (!rechts) { rechts = document.createElement('div'); rechts.className = 'abzeichen rechts'; bildBox.appendChild(rechts); }
      links.innerHTML = '';
      if (form.elements.neu && form.elements.neu.checked && !form.elements.neu.hasAttribute('data-abgelaufen')) links.insertAdjacentHTML('beforeend', '<span class="badge badge-neu">Neu</span>');
      var status = gewaehlt('status')[0];
      if (status && status.value === 'entwurf') links.insertAdjacentHTML('beforeend', '<span class="badge badge-entwurf">Entwurf</span>');
      var zugriff = gewaehlt('zugriff')[0];
      rechts.innerHTML = '';
      if (zugriff && zugriff.value === 'angemeldet') rechts.innerHTML = '<span class="badge">Login</span>';
      if (zugriff && zugriff.value === 'kauf') {
        var roh = wert('preis').replace(',', '.').replace(/[^0-9.]/g, '');
        var betrag = parseFloat(roh);
        rechts.innerHTML = '<span class="badge badge-preis">' + (isFinite(betrag) && betrag > 0 ? 'CHF ' + betrag.toFixed(2) : 'Preis') + '</span>';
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
      karte.style.setProperty('--f', erstes ? erstes.getAttribute('data-farbe') : '#f7a15c');
      karte.querySelector('.karte-fach').textContent = faecher.length
        ? faecher.map(function (f) { return f.getAttribute('data-name'); }).join(' · ') : 'Fach wählen';
      karte.querySelector('h3').textContent = wert('titel') || 'Titel des Materials';
      var beschr = karte.querySelector('.karte-beschr');
      beschr.innerHTML = wert('beschreibung') || '<p>Beschreibung …</p>';

      var meta = karte.querySelector('.karte-meta');
      if (!meta) { meta = document.createElement('ul'); meta.className = 'karte-meta'; beschr.after(meta); }
      var teile = [wert('typ'), wert('umfang')];
      meta.innerHTML = '';
      teile.filter(Boolean).forEach(function (t) { var li = document.createElement('li'); li.textContent = t; meta.appendChild(li); });
      meta.hidden = !meta.children.length;

      badges();
      bild(erstes);
    }

    form.addEventListener('input', aktualisieren);
    form.addEventListener('change', aktualisieren);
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
