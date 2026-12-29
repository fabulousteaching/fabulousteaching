# fabulousteaching.ch – Lehrerwebseite

Grundlayout der Website mit Startseite («Über mich»), Unterrichtsmaterialien,
Rätsellabor, Lerntools und Verwaltung. Farben und Stil kommen aus dem Logo
(Aquarell-Orange, Labortisch-Anthrazit, Holzbraun, bunte Kolben).

## Seiten

| Datei | Inhalt |
|---|---|
| `index.php` | Home: Begrüssung, **Über mich** (Foto + Text), Überblick, Materialvorschau |
| `unterrichtsmaterialien.php` | Bibliothek: kleine Kacheln (Titelbild, Titel, Kurzbeschreibung, Preis) mit Fach-Reitern und Suche; ein Klick öffnet die Details im Fenster |
| `material.php` | Alle Angaben zu einem Material (eigene Seite zum Teilen; `?fenster=1` liefert den Inhalt fürs Fenster) |
| `raetsellabor.php` | Infoseite mit Knopf zu https://raetsellabor.fabulousteaching.ch |
| `tools.php` | Lerntools: Vokaboom, Teilmal, der Adventskalender «Der Advents-Fall» und die Klassen-Tafel (Classroom-Screen) (`lerntools.php` leitet vorübergehend hierher weiter) |
| `uebungslabor.php` | Übungslabor: Fach wählen (Mathematik, Englisch, NMG), dann üben |
| Reiter «Arbeitsblattgenerator» | keine eigene Seite: führt direkt (neuer Tab) zu https://arbeitsblattgenerator.fabulousteaching.ch (`ARBEITSBLATT_URL` in `inc/start.php`) |
| `login.php` | Anmeldung (beim allerersten Aufruf: eigenes Konto einrichten). Nirgends verlinkt – der Login-Knopf erscheint nur auf Geräten, auf denen du dich schon angemeldet hast |
| `bereich.php` | «Mein Bereich» nach dem Login: geschützte Materialien, Abmelden |
| `download.php` | Gratis-Downloads (`?material=ID`): eine Datei unter ihrem Originalnamen, mehrere als ZIP; «nur nach dem Login» erst nach der Anmeldung |
| `verwaltung.php` | **Verwaltung** (nur Administrator): alle Materialien mit Auswahl nach Status, Fach und Titel; Reihenfolge, Entwürfe |
| `verwaltung-material.php` | Material hochladen bzw. bearbeiten |
| `verwaltung-einblick.php` | Einblick (Seitenbilder) für bestehende Materialien mit PDF erstellen |
| `verwaltung-ansehen.php` | «Original ansehen»: alle Seiten der hochgeladenen Dateien scharf und ohne Schriftzug (zum Prüfen; bei Paketen die Dateien aller Teile) |
| `verwaltung-faecher.php` | Fächer anlegen, umbenennen, sortieren (= Reiter) |
| `verwaltung-zahlung.php` | **Zahlungen einrichten** (Payrexx, Angaben zur Anbieterin, Verkauf aus/Test/an) |
| `verwaltung-verkaeufe.php` | Alle Verkäufe, Umsatz, Download-Link nochmals schicken |
| `warenkorb.php` | Warenkorb und Kasse (E-Mail, AGB) → Weiterleitung zu Payrexx |
| `bestellung.php` | Nach der Zahlung: Downloads und Quittung (Link mit geheimem Schlüssel) |
| `kauf-download.php` | Liefert gekaufte Dateien aus (Frist und Höchstzahl) |
| `zahlung-meldung.php` | Webhook für Payrexx |
| `agb.php`, `datenschutz.php`, `impressum.php` | Rechtliche Seiten (Name und Adresse kommen aus den Zahlungs-Einstellungen) |

Gemeinsame Teile liegen in `inc/` (Kopf mit Navigation, Fusszeile, Symbole),
die Gestaltung in `assets/css/stil.css`.

## Automatisch veröffentlichen (GitHub → Infomaniak)

Jede Änderung auf dem Branch `main` wird automatisch per verschlüsseltem FTP
(FTPS) auf fabulousteaching.ch hochgeladen
(`.github/workflows/veroeffentlichen.yml`). Auf dem Server wird dabei **nichts
gelöscht**: Dein Konto, geschützte Dateien und andere Ordner (z. B. ein
Rätsellabor-Ordner) bleiben unangetastet.

### Einmalig einrichten

1. **Infomaniak:** Im Manager beim Webhosting unter «FTP / SSH» ein FTP-Konto
   anlegen (oder ein bestehendes nehmen). Notieren:
   - Server-Adresse (sieht etwa so aus: `xxxx.ftp.infomaniak.com`)
   - Benutzername und Passwort
2. **Web-Ordner prüfen:** In den Einstellungen der Website *fabulousteaching.ch*
   steht, in welchem Ordner sie liegt – meist `/sites/fabulousteaching.ch`.
   Ist es ein anderer Ordner, siehe Schritt 3 «Variable».
3. **GitHub:** Im Repository *Settings → Secrets and variables → Actions*:
   - unter **Secrets** → *New repository secret* drei Einträge anlegen:
     `FTP_SERVER` (die Server-Adresse), `FTP_USERNAME`, `FTP_PASSWORD`
   - nur falls der Web-Ordner nicht `/sites/fabulousteaching.ch` ist: unter
     **Variables** → `FTP_ORDNER` mit dem richtigen Ordner anlegen
     (wenn das FTP-Konto direkt im Web-Ordner startet: `.`)
4. **Ersten Upload starten:** Im Repository *Actions → «Auf Infomaniak
   veröffentlichen» → Run workflow*. Nach ca. 1 Minute ist die Seite online.
5. **Sofort** `https://fabulousteaching.ch/login.php` öffnen und dein Konto
   einrichten. Danach ist die Einrichtung gesperrt.
6. Im Infomaniak-Manager das SSL-Zertifikat aktivieren und «HTTPS erzwingen»
   einschalten; PHP 8.1 oder neuer einstellen (Standard bei neuen Sites).

Gut zu wissen:
- Dateien mit gleichem Namen auf dem Server werden überschrieben. Eine alte
  `index.html` stört nicht – `index.php` hat Vorrang.
- Wird eine Datei aus dem Repository gelöscht, bleibt sie auf dem Server
  liegen. Bei Bedarf per FTP von Hand entfernen.
- Schlägt ein Upload fehl, zeigt GitHub unter *Actions* den Grund
  (z. B. «Login failed» = Zugangsdaten falsch, «No such file or directory» = Ordner falsch).

### Ohne GitHub (von Hand)

Den **Inhalt** dieses Repositorys (ohne `.git`, `.github`, `README.md`) per FTP
(z. B. FileZilla) oder Web-FTP in den Web-Ordner laden – so, dass `index.php`
direkt darin liegt. Die versteckten `.htaccess`-Dateien unbedingt mitkopieren
(sie sperren `inc/` und `daten/`).

## Verwaltung: Materialien hochladen

Nach dem Login unter **Mein Bereich → Verwaltung** (nur für Administratoren).

**Unterkategorien:** Unter *Fächer verwalten* hat jedes Fach «Unterkategorien» (anlegen,
umbenennen, sortieren, löschen). Beim Material wählst du sie in Schritt 3 (Einordnung). Bei
den Unterrichtsmaterialien erscheint ein Fach mit Unterkategorien geordnet mit Zwischentiteln
und einer Filterleiste (`?fach=…&thema=…`); ein Material kann in mehreren stehen. Ein Vorschlag
für Mathematik liegt in `daten/import/unterkategorien.json` (Zuordnung über die Herkunft der
übernommenen Materialien) und wird erst mit «Vorschlag übernehmen» angewendet. Materialien,
die erst danach übernommen werden (z. B. die Mathe-Spiele), landen automatisch in der
passenden Unterkategorie, solange es sie noch gibt (Umbenennen schadet nicht).

**Zweite Ebene:** Eine Unterkategorie kann unter eine andere gehängt werden (*Fächer verwalten*
→ Auswahl «unter «…»», nur eine Ebene tief), z. B. NMG → «Schall und Licht» → «Schall» und
«Licht». In der Bibliothek erscheint dann unter der gewählten Unterkategorie eine zweite Reihe
zum Anwählen (`?fach=nmg&thema=schall`); wer «Schall» hat, zählt automatisch auch zu «Schall
und Licht». Was zu beiden passt, steht bei «Schall und Licht» am Schluss.

**Reihenfolge in der Bibliothek** (automatisch, `materialien_ordnen()` in `inc/inhalt.php`):
In jedem Fach nach den Unterkategorien (Reihenfolge wie unter *Fächer verwalten*). Darin zuerst
die Materialpakete, jedes direkt gefolgt von seinen Materialien in der Reihenfolge des Pakets
(so, wie sie beim Paket stehen – meist die Unterrichtsreihenfolge). Steckt ein kleineres Paket
ganz in einem grösseren (z. B. «XXL Zeitformen» → «Zeitformen Theorieblätter»), steht es direkt
vor seinen Materialien. Tiefere Klassenstufen zuerst (Plus & Minus bis 10 → bis 20 → bis 100),
danach Einzelnes nach Titel (Zahlen der Grösse nach: 10'000 vor 100'000). Was nur der
übergeordneten Unterkategorie zugeordnet ist (z. B. nur «Schreiben»), kommt nach den genaueren;
ohne Unterkategorie am Schluss. «Alle Fächer» zeigt die Fächer nacheinander mit Zwischentiteln
(ein Material beim ersten seiner Fächer, Klick auf den Titel öffnet das Fach). Die Kacheln tragen
ihren Platz pro Fach in `data-rang`; die Pfeile in der Verwaltung ändern nur noch die Liste dort.

**Einmalige Umbauten** (`daten/import/umbau.json`, Liste «umbauten»): «Physik» und
«Sachunterricht» wurden zu NMG verschoben und gelöscht, «Unser Auge» und das Paket «Licht &
Optik» stehen nur noch in NMG, dazu die Unterkategorien «Schall und Licht» (mit «Schall»,
«Licht») und «Recycling». Ein zweiter Schritt nimmt das Zeitformenspiel ins XXL-Paket
Zeitformen auf («paket_dazu»), ein dritter legt in NMG die Unterkategorie «Elektrizität» an, ein
vierter benennt Fächer um («umbenennen»: «Ethik & Werte und Normen» → «Religion, Kultur und
Ethik», «Fremdsprachen» → «Englisch») und löscht «Gestalten», falls leer («loeschen»: nur Fächer
ohne Materialien, auch ohne Entwürfe). Drei weitere legen Fächer zusammen und löschen die alten:
«Biologie» → NMG (Unterkategorie «Sexualkunde»), «Medien & Medientechnologie» und «Informatik &
ITG» → «Medien & Informatik», «Pädagogik (Schulfach)» → «Fachübergreifendes», später auch
«Digitale Bildung» → «Medien & Informatik», «Natur & Technik» → NMG und «Rätsel & Knobeleien» →
«Fachübergreifendes» mit
den Unterkategorien «Rätsel & Knobeleien», «Spiele für zwischendurch», «Klassenalltag &
Organisation» und «Sport & Bewegung»; unter «Rätsel & Knobeleien» liegen «Suchsel», «Finde die
Unterschiede» und «Kreuzworträtsel» (die Suchsel und das Kreuzworträtsel aus Deutsch stehen
zusätzlich in «Fachübergreifendes»). Eine Unterkategorie mit `"von_fach": true` bekommen
zusätzlich alle Materialien, die aus einem «von»-Fach kommen (auch eigene ohne Herkunft);
`"auch_nach"` (Liste von Herkünften) nimmt Materialien zusätzlich ins Ziel-Fach auf, ihre
bisherigen Fächer bleiben; `"eltern_ersetzen": true` bei einer Unterkategorie der zweiten Ebene
entfernt bei ihren Materialien die übergeordnete (sie gilt im Filter ohnehin mit).
Weitere Schritte legen neue Materialien aus dem Import-Paket als Entwurf an («anlegen»: Liste von
Herkünften, nur was noch fehlt; ein neues Materialpaket bekommt seine Teile aus `pakete.json`),
warten mit «wenn_da» (Liste von Herkünften), bis diese Materialien übernommen sind, und tragen
geänderte Texte nach («aus_import»: pro Herkunft Feld → Fingerabdruck des alten Werts; ersetzt wird
nur, wenn das Feld noch genau den alten Import-Stand hat, von Hand Geändertes bleibt; beim Bild
zählt die MD5-Prüfsumme der Datei). So kamen Wochenend-Tagebuch Version 4, die Ferien-Rückblicke
Sommer/Herbst/Sportferien, «Diagrammarten zuordnen», die Arbeitsblätter zur schriftlichen
Multiplikation und Division, die Serie 2 aller vier Rechenarten und deren Pakete live dazu (die erste Serie
bekam so «Serie 1» in Titel und Titelbild). Die übrigen Entwürfe aus dem Import bekamen
Dateinamen («dateien») für PDFs aus Canva; ein Schritt korrigiert dazu Titel, Seitenzahlen und
nimmt Halloween Logical und Halloween Portrait ins Paket Gruselgeschichten auf. Kunst bekam so die
Unterkategorien «Weihnachten», «Halloween», «Weitermalbilder» und «Ferien-Rückblick». Deutsch ist eingeteilt in
«Zeitformen» (› Theorieblätter, Merkposter, Arbeitsblätter), «Zeichensetzung», «Lesen & Hören», «Schreiben»
(› Wochenend-Tagebuch, Ferien-Rückblick, Gruselgeschichten) und «Rätsel & Logicals»; NMG hat zusätzlich
«Epochen und Zeitalter» (› Steinzeit, Römer, Wikinger, Mittelalter). Jeder Schritt läuft
auf dem Server genau einmal, sobald seine
Materialien da sind (vorher Sicherung, Vermerk in `daten/umbau-erledigt.json`); danach gilt nur
noch, was in der Verwaltung eingestellt wird. Neue Schritte unten anhängen, mit neuem Namen.

**Reiter «Spiele» (Sammlung):** Ein Fach mit dem Häkchen «Sammlung über alle Fächer» steht bei
den Unterrichtsmaterialien gleich unter «Alle Fächer». Innen erscheinen die Fächer als Reiter
(`?fach=spiele&thema=mathematik`). Ein Spiel bleibt in seinem Fach und ist zusätzlich in «Spiele».
Welche Materialien Spiele sind, steht in `daten/import/spiele.json` (nach Herkunft). Der Reiter
entsteht erst mit «Reiter «Spiele» anlegen» unter *Fächer verwalten*. Danach übernommene Spiele
kommen automatisch dazu.

**Reiter «Freebies» (automatisch):** Zuoberst bei den Unterrichtsmaterialien stehen alle
Gratis-Materialien (Preis 0 und eine Datei, ein Link oder ein Paket mit Teilen), innen nach Fach
(`?fach=freebies`, direkter Link für Instagram usw.). Nichts davon wird gespeichert: Wer einen Preis
auf 0 setzt, erscheint dort, wer einen Preis bekommt, verschwindet wieder. Ohne Gratis-Material
fehlt der Reiter. Die Suche findet sie auch mit «gratis».

**Klassenstufen:** Jedes Material hat Klassenstufen (Kindergarten, 1.–9. Klasse; Schritt 3). Die
Bibliothek filtert danach, auch nach mehreren auf einmal (`?klasse=3,4`). Material ohne Klassenstufe
erscheint dann nicht. Für übernommene Materialien gilt der Vorschlag aus `daten/import/klassen.json`
(aus Titeln und Eduki-Stichworten), sonst die Klassen aus dem früheren Zyklus. Beim Speichern im
Formular wird die Auswahl fest gespeichert. Der Zyklus wird daraus abgeleitet und nicht mehr angezeigt.

**Materialpakete:** In der Übersicht Materialien ankreuzen → «Als Materialpaket zusammenstellen»
oder oben «Materialpaket zusammenstellen». Im Formular (Schritt 1) wählst du die Teile mit Suche
und Fachfilter. Fächer, Klassenstufen, Art und Umfang werden ergänzt, und ein Preis rund 25 %
unter der Summe wird vorgeschlagen. Ein Paket braucht keine eigenen Dateien: Beim Download oder
Kauf bekommt man die Dateien aller Teile als ZIP (ein Ordner pro Teil). Hat es eigene Dateien,
gelten nur diese. Bei den Unterrichtsmaterialien stehen Pakete zuoberst und sind farbig umrandet.
Ist das Paket günstiger als die Teile einzeln, zeigen sie den Einzelpreis durchgestrichen und
«Du sparst … %». Im Detail stehen die Teile, und bei jedem Teil ein Hinweis aufs Paket. Pakete
ohne Preisvorteil meldet die Übersicht. Die Inhalte der übernommenen Pakete stehen in
`daten/import/pakete.json`.

**Dort bleiben, wo man war:** Nach dem Speichern oder Abbrechen eines Materials geht es zurück zur
Seite, von der man kam: Bibliothek mit derselben Auswahl (das Material wieder offen), Übersicht beim
Material (mit Fachfilter), Fächer oder Dateien. Nach anderen Aktionen (z. B. Veröffentlichen,
Löschen, Fächer speichern) bleibt die Seite an derselben Stelle, und die Rückmeldung erscheint unten.

**Direkt in der Bibliothek:** Angemeldete Administratoren sehen bei den Unterrichtsmaterialien
oben eine Leiste («Material hochladen», «Zur Verwaltung»), auf jeder Kachel einen Stift und im
Detailfenster bzw. auf `material.php` die Knöpfe «Bearbeiten» und «Ausblenden (Entwurf)» /
«Veröffentlichen». Nach dem Speichern geht es zurück in die Bibliothek (das Material öffnet
sich wieder, `?zeige=ID`) bzw. zurück auf die Seite des Materials (`zurueck=bibliothek|material`).
Neben dem Stift öffnet der Ordner das Fenster **«Verschieben»**: Fächer und deren Unterkategorien
ankreuzen, speichern (`verwaltung-verschieben.php`, gleiche Regeln wie im Formular). Die Kachel
wechselt sofort an den neuen Ort; fehlt dort noch ein Reiter oder eine Unterkategorie, lädt die
Seite neu und bleibt bei derselben Auswahl. «Freebies» steht nicht zur Wahl (ergibt sich aus dem Preis).

1. **Material hochladen** – in vier Schritten:
   1. *Dateien* hineinziehen oder auswählen – auch mehrere (PDF, Word, PowerPoint, Excel,
      ZIP, Bilder, Audio) – oder einen *Link* angeben. Bei PDFs zeigt «Seiten ansehen» alle
      Seiten als Bildchen (gross ansehen mit Klick, blättern mit den Pfeiltasten); mit dem
      Papierkorb markierte Seiten werden beim Speichern entfernt. Gespeicherte Dateien lassen
      sich genauso ansehen, kürzen oder entfernen.
   2. *Beschreibung*: Titel, Kurzbeschreibung (für die Kachel; leer = Anfang der
      Beschreibung ohne Zwischentitel) und Beschreibung (mit Formatierungsleiste, siehe unten).
   3. *Einordnung*: ein oder mehrere Fächer, Stufe, Materialart, Umfang, Schlagwörter.
   4. *Vorschau & Sichtbarkeit*: Vorschaubild (auch mit Ctrl + V aus der Zwischenablage), «Alle», «Nur für mich (nach dem Login)» oder «Kostenpflichtig»,
      «Veröffentlicht» oder «Entwurf», Abzeichen «Neu».
   Rechts zeigt eine Live-Vorschau, wie die Kachel aussehen wird.

   **Einblick:** Beim Speichern erzeugt der Browser aus jeder PDF lesbare Bilder der Seiten auf
   «Scharf» (Standard: nur Seite 1) mit grossem «© fabulousteaching» darüber und winzige,
   verschwommene Bildchen der übrigen Seiten (`uploads/seiten/`). Unter «Seiten ansehen» schaltet
   ein Klick auf «Scharf» / «Verschwommen» jede Seite um (auch in der grossen Ansicht); die Wahl
   wird pro Datei gespeichert (`dateien[].scharf`) und gilt auch für «Einblick erstellen». In der Detailansicht folgen sie als Slides nach dem Titelbild
   (Pfeile oder wischen, Seite 1 lässt sich gross ansehen); auf der Kachel blättert das Bild
   beim Darüberfahren mit der Maus durch diese Seiten. Abschalten mit dem
   Häkchen «Einblick zeigen». Für Materialien, die schon vorher eine PDF hatten, zeigt die
   Übersicht «Einblick erstellen» (`verwaltung-einblick.php`): ein Klick erstellt ihn für alle
   (Seite offen lassen, bis «Fertig» erscheint); «Alle Einblicke neu erstellen» ersetzt bestehende.
   **Regel «Seite 1 = Titelbild»:** Ist Seite 1 einer PDF dasselbe Bild wie das Titelbild, sind auch
   die Seiten 2 und 3 lesbar (bei 3 Seiten nur Seite 2; mindestens eine Seite bleibt verschwommen).
   Der Browser vergleicht beide Bilder auf einem groben Raster (`ftPdf.wieTitelbild`, Grenze
   `GLEICH_SCHWELLE` in `assets/js/verwaltung.js`: dieselbe Seite liegt bei 1.5–5, leicht geänderte
   Fassungen um 15, andere Seiten ab 23). Das gilt für neue PDFs im Formular und auf der Seite
   «Einblick erstellen»; dort stehen auch bestehende Materialien, bei denen es noch nicht geprüft ist
   (PDF mit der Vorgabe «nur Seite 1», ohne Vermerk `dateien[].geprueft`). Von Hand gewählte Seiten
   bleiben, wie sie sind.
   Bildschirmfotos lassen sich technisch nie ganz verhindern –
   der Schriftzug macht sie aber unbrauchbar.

   **Original ansehen:** Zum Prüfen zeigt «Ansehen» (Übersicht), «Original ansehen» (Bibliothek,
   Seite des Materials, Formular) bzw. `verwaltung-ansehen.php?id=…` alle Seiten so, wie sie nach
   dem Kauf ankommen: scharf, ohne Schriftzug, nur für Administratoren. Der Browser zeichnet die
   Seiten mit PDF.js erst beim Hinscrollen (Grösse Klein/Mittel/Gross, ein Klick öffnet die Seite
   gross, Pfeiltasten blättern). Ein Paket ohne eigene Dateien zeigt die Dateien seiner Teile, je
   als Abschnitt. Seiten, die im Einblick lesbar sind, tragen die Marke «Einblick».

   **Herunterladen:** Eine Datei heisst beim Herunterladen so wie beim Hochladen. Mehrere
   Dateien kommen als ZIP-Datei mit dem Titel des Materials (auch nach dem Kauf).
2. **Übersicht**: Klick auf «veröffentlicht» oder «Entwürfe» zeigt nur diese (nochmals
   klicken: alle), die Fach-Reiter und die Suche grenzen weiter ein. Die Auswahl und die
   Häkchen bleiben nach dem Bearbeiten, Veröffentlichen, Zurückziehen und Löschen erhalten, bis
   man «Auswahl aufheben» klickt. Passt ein Material danach nicht mehr zur Auswahl (z. B. ein
   veröffentlichter Entwurf bei «Entwürfe»), geht es beim nächsten sichtbaren Material weiter.
   Bearbeiten, veröffentlichen/zurückziehen, Reihenfolge ändern,
   löschen (die Dateien werden mitgelöscht). «Alle Beispiele löschen» entfernt die Platzhalter.
3. **Fächer verwalten**: Name, Farbe und Symbol; die Reihenfolge ist die der Reiter.
   Ein Fach lässt sich erst löschen, wenn kein Material mehr dazugehört.
4. **Materialien übernehmen** (`verwaltung-import.php`): Liegt ein vorbereitetes Paket in
   `daten/import/` (`materialien.json` und Titelbilder in `bilder/`), zeigt die Übersicht
   einen Hinweis. Auf der Seite ordnest du die Fächer zu (fehlende werden neu angelegt),
   wählst Entwurf oder veröffentlicht und legst die Materialien mit einem Klick an.
   Jedes Material merkt sich seine Herkunft (Feld `quelle`) und wird nie doppelt angelegt.
   Die Dateien lädst du danach pro Material mit «Bearbeiten» hoch. Enthält das Paket
   Kurzbeschreibungen (Feld `kurz`), bekommen neue Materialien sie gleich mit; für schon
   angelegte bietet die Übersicht «Kurzbeschreibungen ergänzen» an (überschreibt keine
   eigenen). Mit dem Feld `gruppe` lassen sich Teile des Pakets für sich ansehen und anlegen.
5. **Dateien für übernommene Materialien** (`verwaltung-dateien.php`): Nennt das Paket die
   Dateinamen (Feld `dateien`), lädst du alle PDFs auf einmal hoch – einzeln oder als ZIP.
   Jede Datei wird anhand ihres Namens dem richtigen Material zugeordnet (auch mehreren, z. B.
   Einzelmaterial und Materialpaket). Schon hochgeladene Dateien blendet die Liste aus. Kommt eine
   neue Fassung unter neuem Namen, nennt das Feld `dateien_alt` die bisherigen Namen: Die neue Datei
   ersetzt dann beim Hochladen die alte (so bei «Schriftliche Addition Serie 1.pdf»). Danach
   lassen sich alle Entwürfe, deren Dateien vollständig sind, gemeinsam veröffentlichen – samt
   den Materialpaketen aus dem Paket, deren Teile damit alle veröffentlicht sind. **Die PDFs selbst gehören nie ins Repository** (es ist
   öffentlich, und bezahlte Dateien wären dort gratis zu haben).

Die Seitenvorschau nutzt PDF.js und pdf-lib; beide liegen in `assets/vendor/` (Lizenzen
und Versionen in `assets/vendor/LIESMICH.txt`) und werden nur in der Verwaltung geladen.

Wo die Daten liegen (nur auf dem Server, nie im Repository – der automatische
Upload überschreibt sie deshalb nicht):

| Was | Ort |
|---|---|
| Fächer und Materialien | `daten/inhalt.json` |
| Sicherungen (die letzten 30 Fassungen) | `daten/sicherung/` |
| Öffentliche Dateien | `uploads/materialien/` |
| Geschützte Dateien | `daten/dateien/` |
| Vorschaubilder | `uploads/vorschau/` |
| Einblick (Seitenbilder) | `uploads/seiten/` |
| Zahlungs-Einstellungen inkl. Payrexx-Schlüssel | `daten/zahlung.php` |
| Bestellungen | `daten/bestellungen/` |
| Protokoll der Zahlungen (ohne Schlüssel) | `daten/zahlung.log` |

Für eine Sicherung diese Ordner gelegentlich per FTP herunterladen.

**Abzeichen «Neu»:** Neue Materialien zeigen es automatisch einen Monat lang ab der ersten
Veröffentlichung (Häkchen im Formular, standardmässig gesetzt). Danach verschwindet es von selbst.

**Grösse der Dateien:** Die Datei `.user.ini` erlaubt Uploads bis 64 MB. Zeigt das
Formular trotzdem eine kleinere Grenze, im Infomaniak-Manager bei der Website unter
den PHP-Einstellungen `upload_max_filesize` und `post_max_size` erhöhen.

**Beschreibung formatieren:** Die Leiste über dem Textfeld bietet Schriftart (Standard,
rund, verspielt, Handschrift), Grösse, Fett, Kursiv, Unterstrichen, sieben Schriftfarben,
vier Textmarker, Aufzählung, nummerierte Liste und «Formatierung entfernen». Die
Tastenkürzel Ctrl + B / I / U funktionieren auch. Eingefügter Text kommt immer ohne fremde
Formatierung (z. B. aus Word) an. Gezählt werden nur die sichtbaren Zeichen (höchstens 2000). Die ganze Beschreibung
erscheint in der Detailansicht, auf der Kachel steht die Kurzbeschreibung.
Der Server speichert nur erlaubte Formatierungen (`inc/textformat.php`); alles andere,
etwa Links, Bilder oder Skripte, wird entfernt. Ältere Beschreibungen ohne Formatierung
erscheinen unverändert.

**Titelbild einfügen:** Ein Bild kopieren (z. B. Rechtsklick → «Bild kopieren» oder ein
Bildschirmfoto), im Formular auf «Titelbild einfügen» klicken und Ctrl + V drücken
(Mac: ⌘ + V). Ctrl + V funktioniert auch irgendwo auf der Formularseite, solange kein
Textfeld aktiv ist. Ein Bild lässt sich ausserdem auf das Feld ziehen. Die Karte rechts
zeigt das Bild sofort; hochgeladen wird es beim Speichern. Sehr grosse Bilder verkleinert
der Browser vorher auf höchstens 2000 Pixel, der Server danach auf 900 Pixel (WebP).

**Vorschaubild aus PDF:** Ohne eigenes Bild versucht die Website, die erste PDF-Seite
als Vorschau zu verwenden. Das klappt nur, wenn auf dem Server die PHP-Erweiterung
Imagick aktiv ist; sonst einfach ein Bild hochladen.

## Materialien verkaufen (Payrexx)

Bezahlt wird mit TWINT, Kredit- oder Debitkarte (je nachdem, was im Payrexx-Konto aktiv ist).
Einen Kauf auf Rechnung gibt es nicht.

**Ablauf:** Material mit Preis → «In den Warenkorb» → Warenkorb (E-Mail, AGB) → Zahlungsseite
von Payrexx → zurück auf `bestellung.php` mit den Downloads → E-Mail mit dem Download-Link.
Eine Bestellung gilt erst als bezahlt, wenn Payrexx sie auf Nachfrage der Website als
«confirmed» meldet. Die Meldung (Webhook) liefert nur die Bestellnummer.

**Einrichten (einmalig, in der Verwaltung unter «Zahlungen»):**
1. Instanz-Name (Teil vor `.payrexx.com`) und API-Schlüssel (Payrexx → Einstellungen → API) eintragen.
   Der Schlüssel liegt nur auf dem Server in `daten/zahlung.php`, nie im Repository.
2. «Verbindung prüfen».
3. In Payrexx einen Webhook anlegen: `https://fabulousteaching.ch/zahlung-meldung.php` (Format JSON).
4. Name, Adresse und Kontakt-E-Mail eintragen (Impressum, AGB, Quittung).
5. Verkauf: «Test – nur ich» zum Ausprobieren (dazu in Payrexx den Testmodus einschalten), danach «An».

**Preise:** Beim Material unter «Wer darf herunterladen?» → «Kostenpflichtig» und Preis eingeben.
Die Datei liegt dann geschützt in `daten/dateien/` und ist nur nach dem Kauf erhältlich.
Einmalige Preisänderungen für übernommene Materialien stehen in `daten/import/preise.json`
(Herkunft → [alter Preis, neuer Preis] in Rappen; gilt nur, solange noch der alte Preis gesetzt ist).
Wird so ein Gratis-Material kostenpflichtig (z. B. das Paket «Einmaleins-Spiele» und seine Teile),
wandern seine Dateien dabei in den geschützten Ordner.

**E-Mail-Versand:** Infomaniak schaltet die PHP-Funktion mail() ab. Die Kauf-E-Mails gehen deshalb
angemeldet über ein Postfach (SMTP, `mail.infomaniak.com`, Port 465 SSL oder 587 STARTTLS, Zertifikat
wird geprüft). Adresse und Passwort trägst du in Verwaltung → Zahlungen ein; sie liegen nur auf dem
Server (`daten/zahlung.php`). Absender ist die Postfach-Adresse, Antworten gehen an die Kontakt-E-Mail.
«Test-E-Mail schicken» prüft den Versand. Ohne Postfach versucht die Website mail().

**Zahlungsprotokoll:** Verwaltung → Zahlungen zeigt die letzten Meldungen von Payrexx und Zahlungen
(`daten/zahlung.log`); bricht die Verarbeitung einer Meldung ab, steht die Ursache dort, und Payrexx
bekommt HTTP 500 (und versucht es später nochmals). Ein Fehler beim Versand der Kauf-E-Mail bricht
nichts ab, sondern steht mit Ursache im Protokoll. Fehlt nach dem Bezahlen die E-Mail mit dem
Download-Link, holen die nächste Meldung oder die Bestellseite sie nach (höchstens 3 Versuche,
die Verkaufsmeldung an dich nur beim ersten).

**Downloads:** Der Link gilt 60 Tage, jede Datei bis zu 20 Mal (`DOWNLOAD_TAGE`, `DOWNLOAD_MAX`
in `inc/zahlung.php`). Die E-Mails gehen von `noreply@fabulousteaching.ch` aus.

**Lokal testen:** Mit den Umgebungsvariablen `FT_PAYREXX_API` (eigene Test-Schnittstelle) und
`FT_MAIL_ORDNER` (E-Mails als Dateien statt verschicken). Auf dem Server sind sie nicht gesetzt.

## Inhalte anpassen

- **Über-mich-Text:** in `index.php` beim Kommentar `TODO` den Platzhalter ersetzen.
- **Foto:** `assets/bilder/ueber-mich.webp` (Hochformat 4:5, 800 × 1000 px). Dazu gehört
  `assets/bilder/ueber-mich-bein.webp`: das freigestellte Bein, das unten aus dem Rahmen
  hängt (gleiche Breite, beginnt 8 px oberhalb der Foto-Unterkante). Ohne diese Datei wird
  das Foto einfach normal im Rahmen gezeigt.
- **Materialien und Fächer:** am einfachsten über die Verwaltung (siehe oben).
  `daten/materialien.php` enthält nur noch die Grundeinstellung (Stufen, Start-Fächer,
  Beispiele) und gilt, solange in der Verwaltung noch nichts gespeichert wurde.
- **Adresse des Rätsellabors:** in `inc/start.php` (`RAETSELLABOR_URL`).
- **Menüpunkte:** in `inc/kopf.php` (Liste `$menue`).

## Konten

- Das erste Konto legst du über `login.php` selbst an; es ist **Administrator**.
  Gespeichert wird es in `daten/benutzer.php` (Passwort nur als sicherer Hash).
  Diese Datei kommt nicht ins Git.
- Weitere Konten: in `daten/benutzer.php` ergänzen:
  `'name' => ['hash' => '…', 'rolle' => 'mitglied'],` – Mitglieder sehen geschützte
  Materialien, aber nicht die Verwaltung (`'rolle' => 'admin'` für weitere Administratoren).
  Den Hash erzeugt `php -r 'echo password_hash("NeuesPasswort", PASSWORD_DEFAULT);'`.
- Passwort vergessen: `daten/benutzer.php` per FTP löschen und das Konto neu einrichten.
- Nach 8 Fehlversuchen innert 15 Minuten wird der Login für dieses Gerät kurz gesperrt.
- **Login-Knopf nur für dich:** Besucherinnen und Besucher sehen keinen Login-Knopf (weder
  oben noch in der Fusszeile) und auch keine Materialien «nur nach dem Login». Wer sich
  anmeldet, kann ankreuzen «Login-Knopf auf diesem Gerät anzeigen»; dann merkt sich das
  Gerät dies mit dem Cookie `ft_login_knopf` (rund ein Jahr). Auf jedem anderen Gerät
  erreichst du die Anmeldung über `https://fabulousteaching.ch/login.php`. Der Knopf ist
  nur Anzeige – geschützt ist die Verwaltung weiterhin durch Benutzername und Passwort.

## Lokal ansehen

Mit installiertem PHP im Hauptordner dieses Repositorys:

```bash
php -S localhost:8000
```

Dann http://localhost:8000 öffnen.

## Datenschutz

Schriften (Nunito für Überschriften, Schriftzug und Spiele, Figtree für Text; Fredoka und
Bricolage Grotesque in Marken-Schriftzügen, Fredoka und Patrick Hand auch als Auswahl in
den Kurzbeschreibungen – alle SIL Open Font License) und Symbole (Lucide, ISC)
liegen auf dem eigenen Server. Es werden keine Google-Fonts oder andere
externen Dienste geladen. Ein Sitzungs-Cookie entsteht nur auf der Login-Seite
und nach dem Anmelden – normale Besucherinnen und Besucher erhalten keines
(ebenso das Cookie `ft_login_knopf`, das nur nach dem Anmelden gesetzt wird).
Wer etwas in den Warenkorb legt, bekommt das technisch nötige Cookie `ft_korb`
(nur Material-IDs, 30 Tage).
