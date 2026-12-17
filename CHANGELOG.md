# Changelog

Alle nennenswerten Änderungen am Issue Tracker AddOn werden hier dokumentiert.

## [Unveröffentlicht]

### Sicherheit
- **Review: nur Adressen der eigenen Website.** Eine Anmerkung speichert und verlinkt ihre Seitenadresse nur noch, wenn sie zu dieser Website gehört (Server oder YRewrite-Domain), sonst gilt der Pfad. Bisher konnte ein Gast eine fremde Adresse speichern; die Mail an andere Gäste hätte deren persönlichen Schlüssel dorthin geschickt. Pfade verlieren außerdem Steuerzeichen, und der persönliche Link leitet nur noch innerhalb der Website weiter, damit nichts auf eine fremde Website führt. Gilt auch für schon gespeicherte Anmerkungen. (@ynamite)

### Geändert
- **Anhänge: nur gängige Dateitypen.** Erlaubt sind JPG, PNG, GIF, WebP, AVIF, SVG, PDF, EPS, Word, Excel und PowerPoint (`.docx`, `.xlsx`, `.pptx`), MP4 und ZIP. SVG-Dateien werden beim Hochladen mit dem Bereiniger des Medienpools bereinigt. Bilder, PDF und Videos öffnen im Browser, alles andere wird heruntergeladen.
- **Private Projekte:** Ihre Themen sehen nur Mitglieder, Ersteller und Zuständige (und Admins) – in Liste, Zählern, Ansicht, CSV- und PDF-Export, Projektkarte und verknüpften Themen.
- **Interne Kommentare** sehen nur Admins und Issue-Manager (Ansicht, Bearbeiten, Anhänge, E-Mails). Antworten auf einen internen Kommentar sind ebenfalls intern; interne Kommentare sind im Verlauf gekennzeichnet.
- **E-Mails, Beobachter und Erwähnungen** gehen nur an Benutzer, die das Thema sehen dürfen – auch nach einer späteren Änderung (privat, Projekt). Gilt für neue Themen, Kommentare, Statuswechsel, Zuweisungen, Erinnerungen, erneutes Senden und Verknüpfungen.
- **Darstellung von Beschreibungen und Kommentaren:** Bilder anderer Server erscheinen als Link, Inline-Styles werden entfernt, Texte von Review-Gästen ohne HTML. `#123` wird nur noch im Text verlinkt.
- **Review:** Gäste sehen bei anderen Gästen nur den Namen (sonst „Gast“), bei Backend-Benutzern ohne Namen „Agentur“. Wieder öffnen durch eine Antwort nur bei eigenen Anmerkungen. Links in Gast-Mails führen nur auf Seiten der Website (mit https).
- **Review – persönliche Links:** Pro Gast bleiben nur die drei neuesten Links (und der zuletzt benutzte) gültig. Links aus Benachrichtigungen gelten 7 Tage, Einladungen und kopierte Links weiter 30 Tage.
- **Review – Anmeldung:** Wer im Backend angemeldet ist, bleibt beim Öffnen eines Gast-Links er selbst (kurzer Hinweis „Gast-Link nicht verwendet“); ein Gast-Cookie gilt dann nicht. Beim Wechsel zwischen zwei Gast-Links erscheint kurz mittig, als wer man jetzt angemeldet ist. Ein kleiner Kreis mit Initialen neben „Review“ und die erste Zeile im Menü nennen die eigene Anmeldung.
- **Review – E-Mails an Gäste:** Unter dem Knopf steht ein deutlicher Hinweis, für welche Adresse die E-Mail bestimmt ist und dass der Link persönlich ist und nie weitergegeben werden darf (auch nicht durch Weiterleiten der E-Mail), mit Gültigkeitsdatum – in der Einladung und in jeder Benachrichtigung.
- **Statistik-API:** Die letzten Themen enthalten keine privaten Themen und keine Themen privater Projekte.
- **Gelöschte Themen** entfernen ihre Anhänge (Dateien) und Review-Anker.
- **Sicherung:** enthält jetzt die Projekteinstellungen (privat, eigenes Postfach, Status, Farbe, Fälligkeit) und stellt sie wieder her.

### Behoben
- Bearbeiten eines privaten Themas ohne Admin-Recht setzte es auf „öffentlich“ zurück.
- Beim Speichern wird das gewählte Projekt geprüft (nur Projekte mit Schreibrecht).
- CSV-Export: Werte, die mit `=`, `+`, `-` oder `@` beginnen, werden nicht mehr als Formel ausgeführt.
- Review-Leiste: Antworten wurden doppelt aufgeführt.

## [3.11.1] – 2026-12-17

### Geändert
- **Dokumentation auf den aktuellen Stand gebracht:** README, Handbuch, Installation, API, E-Mail-Vorlagen und Media Manager gegen den Code geprüft und korrigiert – u. a. vollständige Rechtetabelle mit `issue_tracker[reviews]`, Review-Runden, Druckübersicht, „Neu“-Kennzeichnung, Entwürfe, eigenes Postfach, Statusauswahl am Antwortformular, CSV-Export, Domainauswahl, alle Platzhalter und Mail-Typen, Tabellen- und Klassenliste, Standardwerte nach der Installation.

## [3.11.0] – 2026-12-17

Vielen Dank an Yves Torres (@ynamite) für die Druckübersicht, den ydeploy-Hinweis und die Fixes an den Bildschirmausschnitten und der Deinstallation.

### Neu
- **Review-Runde als Übersicht drucken:** „Übersicht drucken“ in der Runde öffnet alle offenen Anmerkungen mit Bildschirmausschnitt, Nummer und Text, nach Seiten geordnet. Über den Druckdialog des Browsers lässt sich die Seite als PDF speichern (A4 quer). Die Nummern sind die der Marker auf der Website; Antworten, interne Kommentare und erledigte Anmerkungen fehlen. (@ynamite)
- **Hinweis bei Deployment mit ydeploy:** Liegt der Ordner der Anhänge auf einer ausgelieferten Website im Release, wären Anhänge und Bildschirmausschnitte nach dem nächsten Deployment weg. Admins sehen das jetzt unter „Reviews“ und in den Einstellungen, mit der passenden Zeile für `shared_dirs` in `deploy.php`. (@ynamite)

### Sicherheit
- **CSV-Export nur mit Recht für den Issue Tracker:** Der Export prüfte nur, ob jemand im Backend angemeldet ist. Backend-Benutzer ohne Zugriff auf den Issue Tracker konnten so über die Adresse alle nicht privaten Themen als CSV laden. Jetzt gilt dasselbe Recht wie für die Themenliste, und der Export ist nur noch im Backend aufrufbar.

### Behoben
- **Domains im Themenformular:** Redakteure ohne Admin- oder Issue-Manager-Recht bekamen nie eine Domain zur Auswahl, weil eine nicht vorhandene Berechtigung abgefragt wurde. Jetzt zählt das Strukturrecht: Domains, deren Kategorie der Benutzer bearbeiten darf; Domains ohne eigene Kategorie nur mit Zugriff auf die ganze Struktur. `PermissionService::hasDomainAccess()` prüft ebenso, neu ist `PermissionService::hasMountAccess()`.
- **Review-Leiste unter strenger Content Security Policy:** Das Skript der Leiste trägt jetzt die Nonce von REDAXO (`rex_response::getNonce()`). Auf Websites mit `'strict-dynamic'` oder reiner Nonce-Regel in `script-src` hat der Browser es bisher blockiert.
- **Bildschirmausschnitte im Review:** Auf Websites mit Alpine.js blieb das Bild weiß, bei `<picture>` mit `<source>` fehlte das Foto. Karten mit WebGL (z. B. MapLibre) erscheinen jetzt ebenfalls im Bild. (@ynamite)
- **Anmerkung blieb beim Absenden hängen:** Videos, die nicht von selbst laden (z. B. `preload="none"`), hielten die Aufnahme endlos an. Im Bild erscheint jetzt das aktuelle Videobild oder das Poster. Dauert eine Aufnahme länger als 45 Sekunden, geht die Anmerkung ohne Bild raus. (@ynamite)
- **Anhänge an Themen und Antworten** gingen ohne Meldung verloren, wenn der Ordner `attachments` fehlte, zum Beispiel in einem neuen geteilten Ordner. Er wird jetzt beim Hochladen angelegt. (@ynamite)
- **Deinstallation:** `uninstall.php` entfernt jetzt auch die Tabellen für Beobachter, Erinnerungen, Erwähnungen und Zeiterfassung. Sie blieben bisher in der Datenbank stehen. (@ynamite)
- Statistik-API: Fehlerantworten senden den HTTP-Status jetzt vollständig (z. B. „401 Unauthorized“).

### Geändert
- Statische Analyse (rexstan, Stufe 5) bereinigt: E-Mail-Vorlagen speichern ohne Vergleich eines Objekts mit einer Zahl, Kategorien in den Einstellungen werden typsicher gefiltert, Spalten-Standardwert als Text. Nicht mehr genutzte interne Methode `NotificationService::getUsersForNotification()` entfernt.

## [3.10.0] – 2026-12-15

### Neu
- **Recht `issue_tracker[reviews]`:** Benutzer (z. B. eine Redakteursrolle) können Review-Runden anlegen und ihre eigenen verwalten – Teilnehmende und Gäste einladen, Links verschicken, Zugänge sperren –, ohne Issue-Manager zu sein. Runden anderer sehen sie nicht. Issue-Manager und Admins verwalten wie bisher alle Runden.

## [3.9.0] – 2026-12-15

### Neu
- **Projekt als eigenes Postfach:** Schalter „Eigenes Postfach“ unter „Erweitert“ im Projektformular. Die Themen des Projekts erscheinen nur in seinem Ordner, nicht mehr unter „Alle aktiven“ und den übrigen Postfächern und Zählern (Suche, Erwähnungen und Entwürfe finden sie weiter).
- **„Neu“-Kennzeichnung:** Themen und Kommentare anderer Benutzer seit dem letzten Öffnen sind in der Liste (Postfach und Tabelle) mit „Neu“ markiert; „Alle aktiven“ und die Projektordner zeigen die Anzahl als Badge. Beim Öffnen gilt ein Thema als gelesen (Tabelle `issue_tracker_issue_reads`). Ältere Beiträge vor dem Update gelten als gelesen.
- **Antworten und Status ändern:** Statt „Antworten und erledigen“ gibt es am Antwortformular eine Statusauswahl („unverändert“ oder jeder andere Status, auch bei bereits erledigten Themen). Antwort und Statuswechsel gehen in einer gemeinsamen E-Mail raus.
- Status-Mail: neuer Platzhalter `{{changed_by}}` – wer den Status geändert hat. Gespeicherte Vorlagen bekommen die Zeile „Geändert von“ beim Update automatisch.
- API: `NotificationService::notifyCommentWithStatus()` (`notifyCommentWithClose()` bleibt erhalten)
- API: `Issue::unreadCondition()`, `Issue::unreadIds()`, `Issue::markRead()`, `Project::ownInboxCondition()`, `Project::setOwnInbox()` / `getOwnInbox()`.

### Geändert
- E-Mail-Benachrichtigungen: Betreff und Klartext-Mails (Schließen per Kommentar, Erwähnung, Beobachter, Duplikat, Erinnerung) in der Sprache des Empfängers statt fest auf Deutsch
- Status-Mails zeigen den Status übersetzt in der Sprache des Empfängers („Erledigt“ statt „closed“)
- Aktivitätsverlauf: Änderungen an der Beschreibung erscheinen als „Beschreibung geändert“, Vorher/Nachher lässt sich aufklappen (vorher stand der ganze Text zweimal da). Status und Priorität werden übersetzt angezeigt.

### Behoben
- **Wer hat geändert?** Benutzer ohne ausgefüllten Namen erschienen im Verlauf, in E-Mails, Listen, PDF und Export ohne Namen. Jetzt wird ersatzweise der Login angezeigt.
- Aktivitätsverlauf: Statuswechsel über die Schnellauswahl und „Antworten und erledigen“ erschienen nur als „updated“ bzw. „commented“
- Aktivitätsverlauf: doppelt kodierte Zeichen („&amp;amp;“)
- Menüs in der Seitenleiste (z. B. Zahnrad) wurden bei schmaleren Fenstern bzw. größerer Schrift am Rand der Leiste abgeschnitten

## [3.8.2] – 2026-12-06

### Behoben
- **Reiter „Postfach“ mit Zahl:** Die Zahl am Reiter zählt ungelesene Nachrichten, der Reiter öffnete aber das zuletzt benutzte Postfach (meist die Themen). Mit ungelesenen Nachrichten führt er jetzt direkt in den Posteingang der Nachrichten – in der App-Ansicht und in der klassischen Navigation.

## [3.8.1] – 2026-12-06

### Behoben
- **Entwurf ohne Zuständigkeit:** „Als Entwurf speichern“ verlangte schon eine Auswahl bei „Zuweisen an“. Ein Entwurf lässt sich jetzt ohne speichern; bis zur Veröffentlichung gilt dann „Alle (gemeinsame Zuständigkeit)“ und kann im Formular geändert werden.

## [3.8.0] – 2026-12-06

### Neu
- **Entwürfe:** Neue Themen lassen sich mit **Als Entwurf speichern** vorbereiten. Ein Entwurf ist nur für den Ersteller und Administratoren sichtbar und taucht für alle anderen nirgends auf – weder in Listen und Zählern noch im Wissen, in Exporten, Auswertungen, Reviews oder als Hinweis nach dem Login. Solange ein Thema Entwurf ist, gehen keine Benachrichtigungen raus (auch nicht bei Kommentaren, Zuweisung oder Erwähnungen).
- **Veröffentlichen:** In der Ansicht und im Formular eines Entwurfs; wahlweise mit oder ohne E-Mail. Mit E-Mail werden dieselben Benachrichtigungen verschickt wie beim Anlegen. Das Anlegedatum wird auf den Zeitpunkt der Veröffentlichung gesetzt, der Verlauf vermerkt sie.
- Postfach **Entwürfe** in der Seitenleiste (eigene Entwürfe, Administratoren sehen alle) und Kennzeichnung in der Liste.
- API: `Issue::setDraft()`, `Issue::isDraft()`, `Issue::publish()` und `Issue::draftCondition()` für eigene Abfragen.

## [3.7.1] – 2026-12-02

### Behoben
- **Links im Text des Hinweises:** Wer einem Link im Hinweistext folgt, hat den Hinweis damit gesehen; er erscheint auf der Zielseite nicht noch einmal.

## [3.7.0] – 2026-12-02

### Neu
- **Hinweis nach dem Login nur für bestimmte Rollen:** Beim Hinweis eines Themas lassen sich Rollen wählen; dann sehen ihn nur Benutzer mit einer dieser Rollen. Ohne Auswahl wie bisher alle. Die Anzeige „x von y haben ihn gesehen“ zählt nur die Zielgruppe.

## [3.6.0] – 2026-12-02

### Neu
- **Markdown in privaten Nachrichten:** Überschriften, Listen, Hervorhebungen, Zitate und Links werden formatiert angezeigt – in der Unterhaltung, beim Antworten und Weiterleiten und in der E-Mail mit vollem Text. Zum Schreiben steht derselbe Editor bereit wie bei Kommentaren. Internetadressen sind anklickbar, `#14` verweist auf das Thema.
- HTML in Nachrichten wird als Text angezeigt. Verlinkt werden nur Internetadressen, E-Mail und Backend-Seiten, Bilder erscheinen als Verweis und werden nicht von fremden Servern geladen.

### Geändert
- Die Vorschau in der Nachrichtenliste zeigt Klartext ohne Markdown-Zeichen.
- Überschriften, Zitate und Tabellen in Nachrichten und Kommentaren sind unabhängig vom Stil der Website und im Dunkelmodus lesbar.

### Behoben
- Kodierte Zeichen wie `&#40;` wurden in Themen und Kommentaren als Verweis auf ein Thema dargestellt.

## [3.5.1] – 2026-12-01

### Behoben
- Eine Reinstallation setzte Einstellungen zurück: Absendername und -adresse, Kategorien, Status, Prioritäten, Erinnerungsabstand, E-Mail-Schalter und angepasste E-Mail-Vorlagen. Jetzt werden nur fehlende Einstellungen angelegt.

## [3.5.0] – 2026-12-01

### Neu
- **Website in jeder E-Mail erkennbar:** Der Betreff beginnt mit der Domain (`[example.org] …`), der Kopf zeigt Titel der Website, Domain und den eigenen Menütitel. Das gilt auch für Nachrichten, Testmails, Review-Einladungen und eigene vollständige HTML-Vorlagen. Titel: Einstellung „Name dieser Website“, sonst der Name aus den REDAXO-Einstellungen.
- Steht als Absendername noch die Vorgabe „REDAXO Issue Tracker“, wird daraus „Website – Menütitel“. Eigene Namen bleiben.

### Geändert
- Kopf und Schaltflächen der E-Mails mit einfarbigem, kontrastreichem Grund – auch im Dunkelmodus lesbar.
- Nachrichten-Mails und Testmails nutzen denselben Versandweg wie alle anderen (Absenderadresse, Gerüst).

### Behoben
- Mails zu Erwähnungen, Duplikaten, Beobachtern und „Kommentar & Schließen“ verloren ihre Zeilenumbrüche, Links waren teils ohne Domain.
- Die Textfassung der E-Mails enthielt CSS und keine Link-Adressen.

## [3.4.0] – 2026-12-01

### Neu
- **Erneut per E-Mail senden** (nur Admins): Ein Thema mit dem aktuellen Text noch einmal verschicken – als Test an sich selbst, an Beteiligte oder an alle Benutzer des Issue Trackers, mit optionaler Nachricht. Die Anzahl der Empfänger und der Benutzer ohne E-Mail-Adresse steht dabei. Benachrichtigungs-Einstellungen und private Themen werden beachtet, der Versand steht im Aktivitätsverlauf.
- Die E-Mail gibt den Text formatiert aus (Markdown ohne HTML), Links auf Backend-Seiten haben die volle Adresse.

### Behoben
- Erinnerungen zu Themen mit Fälligkeitsdatum brachen mit einem Fehler ab (fehlender Import).

## [3.3.2] – 2026-12-01

### Geändert
- **Hinweis nach dem Login:** Der Text versteht Markdown (fett, Listen, Links). HTML wird weiterhin nicht ausgeführt.

## [3.3.1] – 2026-12-01

### Geändert
- „Kürzlich erledigt“: Die Zahl steht in einem schlichten Kreis statt auf grünem Grund.

## [3.3.0] – 2026-12-01

### Neu
- **Wissen per Tag:** Themen mit dem Tag „Info“ (Groß-/Kleinschreibung egal) stehen unter **Wissen** – auch wenn sie geschlossen sind. Bisher zählte nur der Status „Info“. Das Tag wird bei Installation und Update angelegt; Export und PDF folgen derselben Regel.

## [3.2.0] – 2026-12-01

### Neu: Hinweis nach dem Login
- Admins und Issue-Manager schalten an einem Thema den **Hinweis nach dem Login** ein (Titel, Text, optionales Enddatum). Alle Backend-Benutzer sehen ihn **genau einmal** in einem Fenster, sobald sie das Backend öffnen; ein Knopf führt zum Thema.
- Benutzer ohne Zugriff auf den Issue Tracker oder auf das private Thema sehen Titel und Text ohne Link.
- Am Thema steht, wie viele Benutzer den Hinweis gesehen haben; er lässt sich allen noch einmal zeigen.
- Neue Tabellen `rex_issue_tracker_announcements` und `rex_issue_tracker_announcement_reads` (werden beim Update angelegt).

## [3.1.0] – 2026-11-29

### Review: technischer Kontext und robuste Bildschirmausschnitte
- **Technische Details am Issue** (nur für Admins, aufklappbar): Browser mit Version, Fenster, Bildschirm und Pixeldichte, Farbschema, Sprache, Touch/„Bewegung reduzieren“, Status des Bildschirmausschnitts, Element (CSS-Pfad), Textausschnitt, **HTML-Ausschnitt** des markierten Elements und **JavaScript-Fehler** der Seite. Neue Spalten `html_snippet` und `tech` in `rex_issue_tracker_review_anchors` (werden beim Update angelegt).
- **Browserversion** in der Anzeige („Firefox 160 · macOS“ statt „Firefox · macOS“) – entscheidet oft, ob ein Fehler am Browser liegt. Die Zeile „Ansicht“ sehen ebenfalls nur noch Admins.
- **Keine schwarzen Bildschirmausschnitte mehr**: Zeichnet der Browser nichts (z. B. Firefox 160), wird das erkannt und einmal neu versucht; bleibt es leer, wird kein Bild angehängt, der Status steht in den technischen Details. Lücken im Ausschnitt bleiben weiß statt schwarz.
- HTML-Ausschnitt ohne Skripte und Event-Attribute, lange Attributwerte gekürzt, höchstens 4000 Zeichen; Anzeige nur maskiert. Gerätedaten werden serverseitig auf bekannte Felder geprüft.

## [3.0.0] – 2026-11-17

### Neu: Review im Frontend
Redaktion, Kundschaft oder eingeladene Gäste kommentieren die Website direkt im Frontend – zur ganzen Seite oder zu einem ausgewählten Element. Jede Anmerkung wird ein Issue; diskutiert wird im Frontend oder im Issue Tracker.

- **Review-Runden** (Issue Tracker → Reviews, Recht `issue_manager`): Titel, Hinweise, Projekt, Zuständigkeit, Kategorie (Standard „Review“), Seitenumfang, Startseite, Ablaufdatum.
- **Gäste einladen** per E-Mail mit persönlichem Link (gespeichert wird nur ein Hash, Ablauf, sofort sperrbar). Backend-Benutzer nehmen über ihre Anmeldung teil; Admins und Issue-Manager sehen alle aktiven Runden.
- **Review-Leiste** als Web Component `<it-review-bar>` (Shadow DOM – Stile der Website wirken nicht hinein): Bar oben oder unten zentriert, frei verschiebbar (auch per Tastatur), ausblendbar; Sidebar als Overlay mit Liste, Diskussion und Formular, auf dem Handy als Blatt von unten. Die Sidebar öffnet auf der dem Element gegenüberliegenden Seite und hält das Element sichtbar.
- **Element wählen** mit Hervorhebung und Beschriftung, ↑/↓ für umgebendes/inneres Element, Enter/Esc. Nummerierte Marker zeigen die Anmerkungen auf der Seite; „Auf der Seite zeigen“ springt zur Stelle.
- **Anker**: Slice (unsichtbare Marker nur für Reviewer), CSS-Pfad, Textausschnitt und Position im Element; „Abschnitt seitdem geändert/entfernt“ über eine Prüfsumme des Slices.
- **Bildschirmausschnitt** optional als Anhang (modern-screenshot, MIT – versteht modernes CSS), Element rot eingerahmt; dazu Ansicht (Fenstergröße) und Browser.
- **Arten**: Anmerkung, Wunsch, Fehler (Priorität hoch), Frage.
- **Issue-Ansicht**: Block „Review im Frontend“ mit Runde, Element, „Im Frontend zeigen“ und „Slice bearbeiten“; Gäste erscheinen als „Name (Gast)“.
- **Benachrichtigungen**: Gäste erhalten Antworten und Statusänderungen per E-Mail mit Link direkt zur Stelle; interne Kommentare sehen Gäste nie.
- **Schutz**: Kopfzeile + Herkunftsprüfung statt CSRF-Token, Honigtopf, Begrenzung je Person, `no-store`/`noindex` auf Seiten mit Leiste.
- **Leiste ausblenden** (wird zur kleinen Schaltfläche) oder **Review-Modus beenden**: Gäste werden abgemeldet, Backend-Benutzer blenden alles aus, bis sie „Im Frontend öffnen“ wählen.
- Seiten ohne URL-Rewriting (`index.php?article_id=…`) werden über `article_id` und `clang` unterschieden.
- Deutsch und Englisch; die Leiste folgt der Sprache der Seite.

### Verbessert
- Anzeigenamen von Gästen („Name (Gast)“) in Postfach, Thema, Kommentaren und E-Mails; Initialen ohne Klammerzusätze.
- Neue Kategorie „Review“ (wird bei Installation und Update ergänzt).
- README neu mit Screenshots aus einer Demo-Installation.

### Sicherheit
- **Anhänge** sind nur noch für angemeldete Backend-Benutzer abrufbar, die das Issue sehen dürfen (bisher genügte der Dateiname – auch über den Cache des Media Managers).

## [2.1.0] – 2026-11-10

### Neu

- **Druckdaten als Anhang:** InDesign- (`.indd`) und EPS-Dateien (`.eps`) können an Themen und Antworten angehängt werden – mit eigenem Symbol in der Anhangliste.

### Verbessert

- **Rückmeldung bei abgelehnten Dateien:** Dateien mit nicht erlaubtem Typ wurden bisher stillschweigend übersprungen – das Thema bzw. die Antwort wurde gespeichert, der Anhang fehlte einfach. Jetzt erscheint eine Warnung mit den Dateinamen und den erlaubten Typen; sie bleibt stehen, bis man sie schließt.
- **Eine Liste für erlaubte Dateitypen** (`Attachment::ALLOWED_EXTENSIONS`): Prüfung beim Speichern und die Dateiauswahl im Browser (`accept`) stimmen jetzt überein. Vorher bot die Dateiauswahl z. B. SVG, JSON oder 7z nicht an, obwohl sie erlaubt waren.

## [2.0.0] – 2026-10-22

Version 2.0 ist eine komplett neue Oberfläche für den Issue Tracker. Alle Funktionen, Rechte, Daten und Links aus E-Mails bleiben erhalten. Die Einzelheiten stehen in den Abschnitten der Vorabversionen (2.0.0-beta1 bis beta11) weiter unten.

### Was 2.0 gegenüber 1.x bringt

- **Wie Mail auf dem Mac**: Links die Postfächer (Mir zugewiesen, Beobachtet, Erwähnt, Überfällig, Status, Projekte, Wissen, Tags, gespeicherte Filter), in der Mitte die Liste mit Vorschau, rechts der Lesebereich mit dem Gesprächsverlauf. Die klassische Tabelle bleibt umschaltbar. Tastatur wie in Mail (↑/↓, R, T, F, U, ? für alle Kürzel), am Handy Schritt für Schritt wie am iPhone, hell und dunkel. Das Dashboard und die einzelnen Unterseiten sind im Postfach aufgegangen.
- **Eigenes Fenster über dem Backend**: Der Issue Tracker öffnet sich von jeder Backend-Seite aus (Menüpunkt, Knöpfe „Issue Tracker“ und „Neues Thema“ in der Kopfzeile) als Ebene, wahlweise als Fenster oder Vollbild. Seitenwechsel laufen per PJAX ohne Neuladen; Adresse, Zurück/Vor und Neuladen funktionieren, „Schließen“ oder Esc führen zur vorherigen Seite zurück.
- **Nachrichten** im selben Postfach: Posteingang, Gesendet, Antworten direkt unter der Nachricht, Weiterleiten, als ungelesen markieren, alle als gelesen markieren, Rundschreiben.
- **Kürzlich erledigt**: die in den letzten 7 Tagen erledigten Themen mit eigener Zahl.
- **Eigenschaften-Leiste** beim Anlegen und Bearbeiten (Zuweisen, Status, Priorität, Kategorie, Projekt, Fälligkeit, Tags, betroffene Seite); im Lesebereich Status und Priorität direkt an der Pill ändern.
- **Quick-Tags**: Tags direkt in der Liste setzen (Taste T), Admins legen neue Tags gleich dort an.
- **Betroffene Seite**: Artikel aus der Struktur (Linkmap) oder Adresse; „Neues Thema“ übernimmt die Backend-Seite, von der aus es angelegt wird. Auch in E-Mails, CSV- und PDF-Export.
- **Schriftgröße** (90–140 %) und **Spaltenbreiten** pro Benutzer einstellbar.
- **Sicherheit**: Alle Aktionen sind gegen CSRF geschützt (Formulare, Aktions-Links, API-Aufrufe), riskante Aktionen fragen vorher nach.

### Hinweise zum Update von 1.x

- Neue Tabellen und Spalten (u. a. betroffene Seite, Herkunftsseite) werden beim Update automatisch angelegt; Daten bleiben erhalten.
- Unveränderte Standard-Mailvorlagen werden automatisch um den neuen Platzhalter `{{affected_page}}` ergänzt. **Selbst angepasste Vorlagen bleiben unangetastet** – dort `{{affected_page}}` bei Bedarf von Hand einfügen (Einstellungen → E-Mail-Templates).
- Die Ebene über dem Backend ist standardmäßig an und lässt sich unter Einstellungen → Allgemein mit **„Als Vollbild öffnen“** abschalten; dann erscheint der Issue Tracker wie bisher innerhalb der REDAXO-Oberfläche.
- Eigene Stile oder Skripte, die sich auf die Klassen der 1.x-Oberfläche bezogen haben, müssen angepasst werden (neue Klassen mit Präfix `it-`).

### Korrekturen seit 2.0.0-beta11 (Prüfung aller Aktionen)

- Fix: Rückfragen vor riskanten Aktionen wurden beim direkten Aufruf einer Seite (Link aus einer E-Mail, Neuladen) übergangen – „Abbrechen“ führte die Aktion trotzdem aus. Betroffen waren u. a. Kommentar löschen, Backup einspielen, Mailvorlagen zurücksetzen, Projekt archivieren, gespeicherten Filter löschen, Erinnerung senden und „Aus Wissen entfernen“. Die Ebene fängt Formulare jetzt erst nach der Rückfrage ab.
- Fix: „Filter speichern“ verließ die Ebene und lud die ganze Seite neu; das Fenster bleibt jetzt in der Ebene.
- Fix: CSV- und PDF-Export brachen für Benutzer ohne Admin-Rechte mit einem Datenbankfehler ab (falscher Spaltenname). Exportiert werden jetzt die Themen, die der Benutzer sehen darf (wie in der Ansicht).
- Fix: Backup: Antworten auf Kommentare wurden ohne Bezug exportiert, und beim Import scheiterten Kommentare (falscher Spaltenname) – das Thema wurde ohne Kommentare angelegt. Ältere Sicherungen bleiben lesbar.
- Fix: Projekte ließen sich nicht mehr löschen (keine Schaltfläche, die alte Adresse ohne CSRF-Schutz). Neu: „Projekt löschen“ unten auf der Seite „Projekt bearbeiten“, mit Rückfrage und CSRF-Token; die alte Lösch-Adresse ist entfernt.
- Fix: „Projekt anlegen“ und „Projekt bearbeiten“ waren für Manager (`issue_tracker[issue_manager]`) gesperrt, obwohl das Menü sie anbot (falsches Recht in `package.yml`).
- Fix: Checklisten in Beschreibungen und Kommentaren, die der Benutzer nicht bearbeiten darf, wirkten anklickbar, die Änderung ging aber verloren. Sie werden jetzt nur angezeigt.
- Fix: Beim Löschen eines Kommentars blieben seine Antworten unsichtbar in der Datenbank und seine Anhänge als Dateien zurück; Antworten und Anhänge werden jetzt mitgelöscht.
- Fix: Im Lesebereich zeigten Verweise wie `#50` in Thema 5 auf Thema 5 (die Adresse wurde beim Umschreiben der Checklisten-Ziele mit ersetzt).
- Fix: Enthielt ein Kommentar oder eine Beschreibung den Text `_csrf_token`, fehlte dem zugehörigen Formular der Token („CSRF-Token ungültig“).
- Handbuch (Hilfe), README und Installationsanleitung auf die neue Oberfläche aktualisiert.

### Sicherheit

- Keine CSRF-Token mehr in Adressen (Browserverlauf, Referrer, Server-Logs): Thema löschen (Lesebereich und Tabelle), Nachricht löschen, Anhang löschen, Tag löschen und Projektmitglied entfernen sind jetzt kleine POST-Formulare mit verstecktem Token und Rückfrage (`data-confirm`), optisch unverändert. Die Server-Seite führt diese Aktionen nur noch per POST mit Token aus; alte Links mit Token in der Adresse bewirken nichts mehr.
- API-Aufrufe (Quick-Tags, Tags in der Eigenschaften-Leiste, „Neuen API-Token generieren“) schicken den Token im POST-Body statt in der Adresse; „Neuen API-Token generieren“ nimmt nur noch POST an.
- Die Ansicht Postfach/Tabelle und „Filter zurücksetzen“ werden nur noch per POST mit Token gespeichert bzw. zurückgesetzt. `view_mode` und `reset_filter` in der Adresse (Lesezeichen, alte Links) wirken nur auf die aktuelle Anzeige und ändern nichts Gespeichertes.
- Das zuletzt genutzte Postfach wird beim Anzeigen nur vorgemerkt und erst per POST mit Token gespeichert; ein untergeschobener Aufruf (Bild, Iframe) ändert die gespeicherte Einstellung nicht mehr. Die Sortierung im Nachrichtenverlauf akzeptiert nur noch `asc`/`desc`.

## [2.0.0-beta11] – 2026-10-22

- Fix: Antworten auf eine Nachricht (Antwortfeld unter der Nachricht) scheiterte mit „CSRF-Token ungültig“ – das Formular schickt das Token jetzt mit.

## [2.0.0-beta10] – 2026-10-22

- Das Doppelpfeil-Symbol für den Status in der Symbolleiste ist entfernt (wurde leicht mit „Weiterleiten“ verwechselt). Der Status wird an der Status-Pill im Kopf des Themas geändert.

## [2.0.0-beta9] – 2026-10-22

- Fix: „Bearbeiten“ (Stift) und „Antworten“ an einem Kommentar zeigten in manchen Backends nur ein leeres Feld – das Formular wurde per `style.display` statt über das `hidden`-Attribut eingeblendet und blieb bei Stilen mit festem `[hidden]` unsichtbar.
- **Status und Priorität direkt an der Pill ändern**: Ein Klick auf die Status- bzw. Prioritäts-Pill im Lesebereich öffnet das Auswahlmenü (bisher nur über die Symbole in der Symbolleiste).

## [2.0.0-beta8] – 2026-10-22

- **Vollbild-App ohne iframe**: Die Ebene liegt jetzt direkt in der Backend-Seite; Seitenwechsel im Issue Tracker laufen per PJAX nach REDAXO-Konvention. Anfragen mit `X-PJAX: true` und dem Container `#it-app` rendert REDAXO ohne Backend-Layout (`rex_be_controller`), der Server liefert nur den App-Rahmen samt Inhalt – keine Navigation, kein Seitenkopf, keine erneut ausgeführten Skripte. Nach jedem Wechsel wird wie bei REDAXOs eigenem PJAX `rex:ready` auf dem neuen Inhalt ausgelöst (Auswahllisten, Editoren, Formulare usw. werden darüber neu aufgebaut).
- **Schneller**: Die Ebene erscheint beim Klick sofort mit einem Platzhalter (Kopfleiste und Spalten), der Inhalt folgt. Beim Zeigen auf den Menüpunkt oder die Knöpfe in der Kopfzeile werden Inhalt und Dateien der App vorab geladen, nach dem Laden einer Backend-Seite holt der Browser die Dateien im Leerlauf in den Cache (versionierte Adressen wie im REDAXO-Seitenkopf, ein gemeinsamer Cache mit den Seiten des Issue Trackers). Lokal gemessen (Median, Klick bis Inhalt sichtbar, beta7 → beta8): Öffnen 94 → 61 ms, mit Vorabladen 17 ms; Postfach wechseln 90 → 56 ms; Quick-Tag 40 → 7 ms. Lesebereich weiterhin nur als Teil nachgeladen. Kleine Aktionen zeigen das Ergebnis sofort (Tags in der Liste, Status-Menü, Beobachten, gelesen/ungelesen) und werden vom Server bestätigt bzw. bei Fehlern zurückgenommen. Statt eines Ladebildschirms erscheint bei längeren Wechseln (ab 150 ms) eine dezente Leiste oben im Fenster. Scrollpositionen von Seitenleiste und Liste sowie Spaltenbreiten bleiben bei Wechseln erhalten.
- **Adresse und Verlauf**: Solange die Ebene offen ist, steht die Adresse des Issue Trackers in der Adresszeile. Zurück/Vor blättern in der App (Lesebereich ohne Neuladen der Liste), Zurück vor die erste Ansicht schließt die Ebene, Vor öffnet sie wieder. „Schließen“ und Esc stellen die Adresse der Seite darunter wieder her, ohne sie neu zu laden; der Fokus kehrt zum Auslöser zurück. Neuladen und direkte Links (z. B. aus E-Mails) zeigen den Issue Tracker gleich im Fenster über dem Backend; „Schließen“ führt dann zur zuletzt besuchten Backend-Seite (sonst zur Startseite).
- **Formulare in der Ebene**: Filter (GET), Aktionen (POST mit CSRF-Token), Uploads mit Anhängen (FormData), Weiterleitungen nach dem Speichern und Fehlermeldungen landen in der Ebene. Downloads (CSV, Backup) laden normal herunter, Links zu anderen Backend-Seiten öffnen im ganzen Fenster, `target="_blank"` bleibt unberührt. Linkmap und Medienpool schreiben direkt in die Felder der Ebene (gleiches Dokument). Die Warnung bei ungespeicherten Änderungen gilt jetzt auch beim Schließen der Ebene, bei Wechseln in der App und bei Zurück.
- **Aufräumen**: Beim Wechsel und beim Schließen werden Editoren (EasyMDE samt Listener), Beobachter, Timer, Tag-Fenster und an `<body>` gehängte Fenster abgebaut; globale Ereignisse sind nur einmal gebunden (keine doppelten Bindungen nach PJAX-Wechseln).
- **Ohne Inline-Skripte**: `onclick`/`onsubmit`/`onchange`-Attribute und das Inline-Skript für das Nachrichten-Badge sind ersetzt – Rückfragen über REDAXOs `data-confirm`, Antworten/Bearbeiten über `data-it-toggle-reply`/`data-it-toggle-edit`, Sofort-Absenden über `data-it-autosubmit` (jetzt per `requestSubmit`), Badge über `data-it-unread-badge`. Doppelte Rückfragen (Inline-Handler und `data-confirm`) entfallen.
- `issue_tracker.js` aufgeteilt in einmalige, delegierte Bindungen und eine Initialisierung je Inhalt (`rex:ready` mit Container); neue Hilfe `window.ITEditors` (Editoren anlegen und abbauen). `it-mail.js`, `it-ui.js` initialisieren je Container. „REDAXO-Seite verlinken“ jetzt auch im Antwortfeld des nachgeladenen Lesebereichs.
- Entfernt: iframe-Rahmen und Brücke zum Elternfenster (`ITLauncher`, `it-app-framed`, `it-app-lock`, `it-ov-frame`, Ladebildschirm); Body-Klasse `it-app-mode`.
- `AppShell`: neue Methoden `isPjax()`, `overlayStart()`, `overlayEnd()`, `assetUrl()`, `cssFiles()`, `jsFiles()`; der App-Rahmen trägt Schriftgröße und Spaltenbreiten als `data-it-scale`/`data-it-cols`. Das Startskript in der Kopfzeile (`it-launcher.js`) bleibt klein; Inhalt und Dateien lädt es erst beim Öffnen.
- Fix: Ein Betreff nur aus Leerzeichen wird auch serverseitig abgelehnt.

## [2.0.0-beta7] – 2026-10-21

- **Status als Pill**: In der Liste steht der Status als farbige Pill; beim Anlegen und Bearbeiten ist der Status ein eigener Chip in der Eigenschaften-Leiste.
- **Vollbild-App (wie MediaPlace)**: Der Issue Tracker öffnet sich als eigene Ebene über dem Backend – mit eigener Kopfleiste (Symbol, „Issue Tracker“, aktueller Bereich, Postfach/Einstellungen/Hilfe und „Schließen“). Im Postfach ist das Fenster so hoch wie der Bildschirm: Postfächer, Liste und Lesebereich scrollen jeweils für sich, die Seite dahinter scrollt nie (kein Durchscrollen). Die Symbolleiste des Lesebereichs und der Listenkopf bleiben oben, „Antworten“ über die Symbolleiste (Taste R). Formulare, Einstellungen und Hilfe haben einen Scrollbereich. Bis 1199 px bleibt die schrittweise Navigation (Postfächer → Liste → Thema), die Kopfleiste mit „Schließen“ steht immer oben.
- **Von jeder Backend-Seite aus**: Der Menüpunkt „Issue Tracker“ und zwei neue Knöpfe in der Kopfzeile des Backends („Issue Tracker“, „Neues Thema“) öffnen die App als Ebene über der aktuellen Seite. „Schließen“ oder Esc (wenn kein Eingabefeld, Menü oder Fenster offen ist) führt ohne Neuladen dorthin zurück; der Fokus kehrt zum Auslöser zurück. Direkte Links (z. B. aus E-Mails) öffnen die App ebenfalls; „Schließen“ führt dann zur zuletzt besuchten Backend-Seite (sonst zur Startseite). Links zu anderen Backend-Seiten (z. B. „Bearbeiten“ eines Artikels) öffnen im ganzen Fenster. Ohne JavaScript führen Menüpunkt und Knöpfe einfach zur Seite. Nicht auf der Anmeldeseite und in Popups (Linkmap, Medienpool).
- **Neues Thema zur aktuellen Seite**: „Neues Thema“ (Kopfzeile oder in der App) übernimmt die Backend-Seite, von der aus der Issue Tracker geöffnet wurde: Hinweis „Gemeldet von der Backend-Seite …“ im Formular (abwählbar); wird gerade ein Artikel bearbeitet, ist er als „Betroffene Seite“ vorbelegt. Gespeichert und im Lesebereich unter „Gemeldet von Seite“ verlinkt. Nur Backend-Adressen dieser Installation werden übernommen (Prüfung auf dem Server; keine API-Aufrufe, Abmelde-Links oder CSRF-Token).
- **Einstellung „Als Vollbild öffnen“** (Allgemein, Standard: an). Ausgeschaltet erscheint der Issue Tracker wie bisher innerhalb der REDAXO-Oberfläche: keine festen Bereiche, keine eigenen Scrollbereiche, die Seite scrollt; keine Knöpfe in der Kopfzeile.
- Neue Klasse `AppShell` (Rahmen, Prüfung von Backend-Adressen), neue Assets `css/it-app.css`, `js/it-app.js` (nur auf Seiten des Issue Trackers) und `css/it-launcher.css`, `js/it-launcher.js` (klein, auf den übrigen Backend-Seiten für Benutzer mit Zugriff). Die Seite dahinter wird über eine eigene Klasse am `<html>` gesperrt; REDAXO-Stile bleiben unberührt.
- Datenbank: neue Spalten `source_url` (varchar 500, NULL) und `source_title` (varchar 255, NULL) in `rex_issue_tracker_issues`; neue Methoden `Issue::getSourceUrl()`, `getSourceTitle()`, `setSource()`. Auch im Backup-Export/-Import enthalten (beim Import erneut geprüft).
- **Fenster oder Vollbild** (wie MediaPlace): Der Issue Tracker öffnet als großes Fenster über der abgedunkelten Backend-Seite; der Knopf neben „Schließen“ vergrößert auf die ganze Fläche und zurück. Die Wahl merkt sich der Browser. Auf schmalen Bildschirmen immer ganze Fläche.

## [2.0.0-beta6] – 2026-10-21

- **Kürzlich erledigt**: neues Postfach unter „Themen“ mit den in den letzten 7 Tagen erledigten Themen und einer auffälligen grünen Zahl. Die Liste zeigt das Datum des Erledigens und sortiert die zuletzt erledigten nach oben.
- Postfach-Spalte standardmäßig etwas breiter, damit die Beschriftungen nicht abgeschnitten werden.
- **Fenster ohne feste Höhe**: Das Postfach folgt dem normalen Seitenfluss und die Seite scrollt wie jede REDAXO-Seite. Postfächer und Liste bleiben unter dem REDAXO-Kopf stehen (sticky) und scrollen nur selbst, wenn sie höher als das Fenster sind; die Symbolleiste des Lesebereichs bleibt oben, „Antworten“ bleibt am unteren Fensterrand erreichbar. Spaltenhintergrund und Trennlinien laufen neben langen Themen durch.
- **Eigenschaften-Leiste beim Anlegen und Bearbeiten**: Zuweisen an, Priorität, Kategorie, Projekt, Fälligkeit, Tags und betroffene Seite stehen als Chips oben im Formular (wie im Lesebereich) und werden mit dem neuen Thema gespeichert. Die bisherigen Einzelfelder dafür entfallen (keine doppelten Felder); Status, Privat, AddOn, Version usw. bleiben unter „Weitere Angaben“. Pflichtfeld „Zuweisen an“ wird vor dem Absenden geprüft, die Prüfung auf dem Server bleibt. Admins können in der Leiste direkt ein neues Tag anlegen.
- **Schnelles Tagging in der Liste**: Tag-Symbol in jeder Zeile (bei Zeigen, Fokus und in der ausgewählten Zeile) und in der Tabelle sowie Taste **T** öffnen ein kleines Fenster mit Suche und ankreuzbaren Tags; Änderungen gelten sofort, die Tag-Pillen der Zeile und der Lesebereich werden aktualisiert. „Neues Tag anlegen“ nur für Benutzer, die Tags verwalten dürfen. Neue API-Funktion `issue_tracker_tags` (nur Backend, CSRF-Token, Rechte wie beim Bearbeiten des Themas).
- **Betroffene Seite**: Optional einen Artikel aus der Struktur über das REDAXO-Link-Widget (Linkmap) wählen oder eine Adresse eingeben (https://… oder Pfad ab „/“, andere Schemata werden abgelehnt). Im Lesebereich und in der Vollansicht als Chip und unter den Angaben mit „Seite ansehen“ (Frontend) und „Bearbeiten“ (nur mit Rechten auf Kategorie und Sprache). Auch im Backup-Export/-Import enthalten.
- Datenbank: neue Spalten `article_id`, `clang_id` (int, NULL) und `affected_url` (varchar 500, NULL) in `rex_issue_tracker_issues` (per `rex_sql_table::ensureColumn`, läuft beim Update automatisch).
- Neue Methoden in `Issue`: `getArticleId()`, `getClangId()`, `setAffectedArticle()`, `getAffectedUrl()`, `setAffectedUrl()`, `getAffectedArticle()`, `isValidAffectedUrl()`.
- **Sicherheit**: Alle Aktionen der Themenansicht (Kommentare, Status, Tags, Beobachter, Checklisten, Verknüpfungen) sind jetzt gegen CSRF geschützt; bisher hatten nur die Schnellbearbeitung von Priorität und Zuweisung einen Token.
- **Betroffene Seite in E-Mails und Exporten**: Neuer Platzhalter `{{affected_page}}` für die E-Mail-Vorlagen – eine komplette Zeile „Betroffene Seite: …“ mit Titel und absoluter Frontend-Adresse (bzw. der eingegebenen Adresse), für Empfänger mit Rechten auf Kategorie und Sprache zusätzlich „Im Backend bearbeiten“. Ohne betroffene Seite bleibt er leer (keine leere Beschriftung). Die Standardvorlagen enthalten ihn; beim Update werden unveränderte Standardvorlagen automatisch ergänzt, angepasste bleiben unangetastet. Auch die Text-Mails (Erwähnung, Antworten und erledigen) nennen die Seite. Im PDF-Export steht sie als Zeile unter dem Titel, im CSV-Export als eigene Spalte. In der Vorlagen-Seite als anklickbarer Platzhalter mit Vorschau.
- CSV-Export brach bei Themen mit leeren Feldern (z. B. ohne Kategorie) mit einem Fehler ab – behoben.
- Neue Methoden: `Issue::toAbsoluteUrl()`, `Issue::getAffectedPageSummary()`, `NotificationService::buildAffectedPageHtml()` / `buildAffectedPageText()`.
- **Weitere laden** ohne Neuladen der Seite: Die nächsten 50 Einträge werden angehängt; Auswahl, Lesebereich, Scrollposition und Tastaturbedienung bleiben erhalten, der Fokus springt auf den ersten neuen Eintrag, ↑/↓ blättert von dort weiter, die Adresse merkt sich den Umfang. Anzeige „50 von 120“ und Ansage für Screenreader. Ohne JavaScript bleibt die Auswahl beim Nachladen ebenfalls erhalten.
- **Sicherheit (CSRF)**: Gespeicherte Filter (speichern, als Standard festlegen – bisher ein GET-Link –, löschen) sowie alle übrigen Formulare und Aktions-Links des AddOns prüfen jetzt einen Token: Thema anlegen/bearbeiten, Anhang löschen (zusätzlich nur mit Bearbeitungsrecht für das Thema), Thema und Nachricht löschen, Nachricht und Rundschreiben senden, Projekt anlegen/bearbeiten, Mitglieder hinzufügen/entfernen, eigene Einstellungen, Einstellungen, Tags, E-Mail-Vorlagen (speichern, testen, zurücksetzen), Backup-Import und API-Token erzeugen (jetzt POST).
- **Bedienung**:
  - Warnung vor dem Verlassen mit ungespeicherten Eingaben (Abbrechen, andere Links, Fenster schließen) beim Anlegen/Bearbeiten von Themen und beim Schreiben von Nachrichten.
  - Kurze Einblendung nach dem Speichern („Thema #12 wurde angelegt.“, „Ihre Antwort wurde gespeichert.“), verschwindet nach einigen Sekunden, bleibt bei Maus oder Fokus stehen.
  - Betroffene Seite: ungültige Adresse wird schon beim Verlassen des Feldes gemeldet (gleiche Regel wie auf dem Server), das Absenden öffnet dann das Feld; neuer Knopf **Keine Seite** entfernt Artikel und Adresse.
  - Schnell-Tags: leerer Zustand mit Hinweis („Noch keine Tags vorhanden …“), ohne Tags und ohne Recht zum Anlegen kein leeres Suchfeld.
  - **Tastaturkürzel-Übersicht** über die Taste **?** oder das Zahnrad-Menü; Kürzel stehen auch in den Tooltips und als `aria-keyshortcuts`. ↑/↓ blättert vom fokussierten Eintrag aus weiter.
  - Menüs der Seitenleiste (z. B. … bei Projekten) öffnen sich bei wenig Platz nach oben statt unten abgeschnitten zu werden (z. B. 1280 × 720).
  - Leere Postfächer erklären, warum sie leer sind (Erwähnt, Beobachtet, Überfällig, Kürzlich erledigt, Mir zugewiesen, Von mir erstellt); im Wissen ohne Recht kein „Neu“-Knopf.
  - Einheitliche Begriffe: „Thema“ statt „Issue“ und „erledigt“ statt „geschlossen“ in der deutschen Oberfläche (z. B. „Antworten und erledigen“, „Mit verwandtem Thema verknüpfen“), Anrede überall „Sie“; Hinweis der Eigenschaften-Leiste klarer formuliert.
- API `issue_tracker_comment_action` (Pinnen/Lösung): nur noch per POST mit CSRF-Token (`rex_csrf_token::factory('issue_tracker_comment_action')`) und mit denselben Rechten wie in der Themenansicht.

## [2.0.0-beta5] – 2026-10-19

- **Spaltenbreite ziehen**: Die Trennlinien zwischen Postfächern, Liste und Lesebereich lassen sich ziehen (auch per Pfeiltasten), begrenzt auf sinnvolle Breiten; Doppelklick stellt die Standardbreite wieder her. Die Breite wird pro Benutzer gespeichert.
- Überschriften im Postfach übernehmen keine Projekt-Schrift mehr für h1–h6 (z. B. Serifenschrift aus eigenen Backend-Stilen).

## [2.0.0-beta4] – 2026-10-19

- **Größere Schrift**: Texte auf REDAXO-Niveau (14–15 px statt 12–13 px), Nebenangaben mindestens 13 px; der Listentitel bricht um statt abgeschnitten zu werden.
- **Schriftgröße einstellbar**: Im Zahnrad-Menü „Schriftgröße“ mit A− / 100 % / A+ (90–140 %). Die Wahl gilt pro Benutzer auf allen Seiten des Issue Trackers und auf jedem Gerät.

## [2.0.0-beta3] – 2026-10-17

- **Nachrichten weiterleiten** (Taste F): an eine oder mehrere Personen, Betreff „WG: …“, eigene Notiz oben, darunter das Original deutlich als Zitat (Von, An, Datum, Betreff, Text). Nur Absender oder Empfänger der Nachricht dürfen weiterleiten; Empfänger werden wie bei neuen Nachrichten benachrichtigt. Nachrichten haben keine Dateianhänge, daher wird nur der Text übernommen.
- **Als ungelesen markieren** (Taste U, schaltet zwischen gelesen und ungelesen um) und **Alle als gelesen markieren** im Posteingang. Zähler in Seitenleiste und Reiter passen sich an.
- Neue Methoden in `Message`: `forward()`, `markAsUnread()`, `markAllAsRead()`, `buildForwardText()`. Keine Datenbankänderung.

## [2.0.0-beta2] – 2026-10-17

- **Alles in einem Mail-Fenster („Postfach“):** Themen, Nachrichten, Projekte und Wissen sind Postfächer in der Seitenleiste; das Dashboard entfällt. Reiter nur noch Postfach, Einstellungen, Hilfe. Alte Adressen (auch Links aus E-Mails) leiten auf das passende Postfach weiter.
- **Oberfläche passt sich dem Bereich an:** „Neu“ legt an, was gerade passt (Thema, Thema im Projekt, Nachricht, Wissenseintrag); Werkzeugleiste, Listenzeilen, Suche, Sortierung, Kopfzeile und leere Postfächer je Bereich. Projekte mit Projektkarte (Fortschritt, Mitglieder, Bearbeiten).
- **Zuklappbare Bereiche** in Seitenleiste, Lesefenster und Projektkarte; Zustand und zuletzt geöffnetes Postfach werden je Benutzer gemerkt.
- Lupe im Suchfeld sitzt jetzt mittig.

## [2.0.0-beta1] – 2026-10-17

Neues Aussehen in der Designsprache von Apple: Themen und Nachrichten funktionieren jetzt wie Mail auf dem Mac, alle anderen Seiten wie die macOS-Systemeinstellungen. Formulare sind aufgeräumt und für Nicht-Techniker verständlich. Alle Funktionen, Rechte und Links bleiben erhalten.

### Themen und Nachrichten wie Mail
- Drei Bereiche: links Postfächer (Alle aktiven, Mir zugewiesen, Von mir erstellt, Beobachtet, Erwähnt, Status, Projekte, Tags, Kategorien, gespeicherte Filter), in der Mitte die Liste mit Vorschau, rechts das Lesefenster mit Werkzeugleiste und Gesprächsverlauf.
- Tastatur: ↑/↓ blättert, Enter öffnet die Vollansicht, R springt zur Antwort. Ohne JavaScript funktioniert alles weiterhin über normale Links.
- Priorität und Zuständigkeit direkt aus dem Lesefenster ändern (mit Verlauf und Benachrichtigung).
- Am Handy wie am iPhone: Liste, dann Detail mit „‹ Themen“.
- Die bisherige Tabelle bleibt als Ansicht „Tabelle“ umschaltbar; die Wahl wird je Benutzer gemerkt.
- Links aus Benachrichtigungs-Mails (`issues/view&issue_id=…`) funktionieren unverändert.
- Nachrichten im selben Aufbau (Eingang, Gesendet, Neue Nachricht, Rundschreiben); Antworten direkt im Lesefenster.

### Aufgeräumte Formulare
- Neues Thema, Bearbeiten, Antworten, Nachrichten, Projekte und Einstellungen: Beschriftungen in Klartext mit kurzem Hinweis, nur das Wichtige sichtbar, seltene Angaben unter „Weitere Angaben“ bzw. „Erweitert“ (klappt automatisch auf, wenn dort etwas gesetzt ist).
- Pflichtfelder sind als solche beschriftet; Fehler stehen direkt am Feld und oben zusammengefasst, Eingaben bleiben erhalten.
- Priorität und Status als farbige Schaltflächen statt Auswahllisten; Projektfarbe als Farbfelder.
- E-Mail-Vorlagen: Platzhalter als anklickbare Bausteine mit verständlichen Namen und Live-Vorschau.
- Riskante Aktionen (Löschen, Zurücksetzen, Backup einspielen) stehen getrennt und fragen in Klartext nach.

### Übrige Seiten
- Übersicht mit Kacheln und „Zuletzt aktiv“, Projekte mit Farbe, Fortschritt und Mitgliedern, Wissensdatenbank, Einstellungen und persönliche Einstellungen mit Schaltern.
- Dunkles Theme (Profil-Einstellung und Systemeinstellung), Kontrast mindestens 4,5:1 bei eigenen Elementen, ohne seitliches Scrollen am Handy.

### Technik
- Styles und Skripte werden nur noch auf den Seiten des Issue Trackers geladen; eigene Klassen mit Präfix `it-`, REDAXO-Stile werden nicht überschrieben.
- CSV- und PDF-Export berücksichtigen jetzt auch die Filter „Zuständig“ und „Projekt“ und die in der Sitzung gespeicherten Filter.
- Neue Filter-Parameter `filter_assigned` und `filter_project` (auch in gespeicherten Filtern).

### Bugfixes
- „Bei Erwähnungen benachrichtigen“ ließ sich nicht ausschalten.
- Beim Speichern der E-Mail-Vorlagen wurden Zeilenumbrüche als CR/LF gespeichert.
- Einige Werte wurden in Fragmenten doppelt escaped.
- Das Nachrichten-Badge verursachte auf Seiten außerhalb des Issue Trackers einen JavaScript-Fehler.

## [1.8.0] – 2026-08-31

### Neue Funktionen
- **Neuer Menüpunkt „Wissen“**: Themen mit Status „Info“ verschwinden nicht mehr zwischen offenen Tickets in der normalen Liste, sondern werden unter „Wissen“ gesammelt, durchsuchbar (Titel/Beschreibung) und nach Kategorie gruppiert als Karten dargestellt. Filter nach Kategorie/Tag, respektiert private Themen wie gewohnt. Klick auf einen Eintrag öffnet die normale, bereits bestehende Detailansicht (inkl. Kommentare, Anhänge, Lightbox).

### Usability & Workflow (Projektbereich)
- **Suche/Filter/Pagination in der Projekt-Themenliste**: Die Issue-Tabelle innerhalb einer Projektansicht ist jetzt nach Titel/Beschreibung durchsuchbar, nach Status filterbar und blättert bei mehr als 20 Themen seitenweise, statt alles unsortiert auf einer Seite zu zeigen.
- **Projektliste filterbar**: Die Projektübersicht lässt sich jetzt nach Status (Aktiv/Abgeschlossen/Archiviert) filtern und nach Name/Beschreibung durchsuchen.
- **Tote Tab-Leiste in der Projektansicht entfernt**: Ein Rest einer 2026 wieder entfernten Kanban-Board-Funktion (Tab mit fehlender Übersetzung, führte ins Leere) wurde aufgeräumt.

### Usability & Workflow
- **Anhänge einheitlich per Lightbox ansehen**: Bilder, Videos und jetzt auch PDFs lassen sich überall (Issue-Ansicht, Kommentare, Antworten und jetzt auch im Bearbeiten-Formular) direkt in einer Lightbox öffnen, ohne die Datei herunterzuladen. PDFs werden inline als Vorschau eingebettet.
- **Galerie-Navigation in der Lightbox**: Bei mehreren Anhängen am selben Issue/Kommentar kann jetzt mit Pfeil-Buttons oder den Tastatur-Pfeiltasten durchgeblättert werden, statt die Lightbox für jede Datei neu öffnen zu müssen.
- **Anhänge im Bearbeiten-Formular jetzt ebenfalls per Lightbox nutzbar**: Bisher gab es dort nur ein statisches Vorschaubild ohne Lightbox-Anbindung – jetzt identisch zur Detailansicht.
- **Formular „Issue erstellen/bearbeiten“ übersichtlicher gegliedert**: Statt einer langen Feldliste ist das Formular jetzt in klare Abschnitte unterteilt („Worum geht es?“, „Einordnung“, „Zuständigkeit“, „Anhänge“). Selten benötigte technische Felder (Domains, YForm-Tabellen) sind in einem eigenen, einklappbaren „Erweiterte Optionen“-Bereich zusammengefasst.
- **Status beim Neuanlegen vereinheitlicht**: Neue Issues starten für normale Melder immer mit Status „Offen“ (Feld ist beim Erstellen ausgeblendet); Admins und Issue-Manager können weiterhin auch beim Anlegen direkt einen abweichenden Status setzen, z. B. um bereits erledigte Punkte zu dokumentieren. Serverseitig abgesichert, nicht nur im Formular ausgeblendet.
- **Feld „Version“ in die Erweiterten Optionen verschoben**: Betrifft meist die aktuelle Installation und ist den wenigsten Meldern bekannt – steht jetzt nicht mehr prominent neben Kategorie/Priorität, sondern im einklappbaren Bereich (klappt automatisch auf, wenn bereits ein Wert gesetzt ist).

### Bugfixes
- **Kaputtes Markup bei Video-Anhängen in hervorgehobenen Kommentaren behoben**: Ein doppelt eingefügter, nicht geschlossener HTML-Block sorgte dort für fehlerhaftes Rendering.

### Intern
- Anhänge-Vorschaukarten (Bild/Video/PDF/Icon + Lightbox-Link + Download/Löschen) sind jetzt über `Attachment::renderCard()` zentralisiert statt an fünf Stellen dupliziert – Grundlage für den behobenen Markup-Bug.

## [1.7.1] – 2026-08-08

### Bugfixes
- **Leere Einträge bei „Zugewiesener User“ behoben**: In der Create/Edit-Maske wurden Benutzer bisher ausschließlich über das Feld `name` angezeigt. Leere oder whitespace-only Namen führten zu unsichtbaren Optionen im Select-Dropdown. Die Anzeige verwendet jetzt eine robuste Fallback-Kette (`name` → `login` → `User #ID`) und trimmt Eingabewerte vor der Ausgabe.
- **@mention-Namensanzeige stabilisiert**: Dieselbe Fallback-Logik wird nun auch für die übergebenen Mention-Userdaten verwendet, damit Erwähnungslisten keine leeren Namen enthalten.
- **Benutzerliste bei Zuweisung auf Berechtigte eingeschränkt**: In der Maske `issue_tracker/issues/create` werden im Feld „Zugewiesener User“ jetzt nur noch aktive Benutzer mit Issue-Tracker-Zugriff angezeigt (Admin, `issue_tracker[]`, `issue_tracker[issuer]`, `issue_tracker[issue_manager]`).
- **Neue Option „Alle (gemeinsame Zuständigkeit)“**: Issues können nun ohne feste Einzelzuweisung mit gemeinsamer Zuständigkeit gespeichert werden. Die Option ist im Assignee-Select verfügbar und wird in Liste/Detailansicht entsprechend angezeigt.
- **Benachrichtigungen bei gemeinsamer Zuständigkeit**: Bei „Alle (gemeinsame Zuständigkeit)“ werden beim Erstellen eines neuen Issues alle berechtigten Issue-Tracker-Benutzer benachrichtigt, sofern deren Einstellung „Neue Issues per E-Mail“ aktiv ist. Der Ersteller selbst wird dabei weiterhin nicht benachrichtigt.

## [1.7.0] – 2026-03-29

### Neue Funktionen

## Neue Funktionen

- **@mention-System**: User können in Kommentaren per `@login` erwähnt werden
  - Autocomplete-Dropdown direkt im CodeMirror/EasyMDE-Editor (erscheint nach `@`-Eingabe, Navigation mit Pfeiltasten)
  - Erwähnungen werden in der neuen Tabelle `issue_tracker_mentions` gespeichert
  - Erwähnte User erhalten eine E-Mail-Benachrichtigung (individual abschaltbar über Präferenzen)
  - Neue Option in den Benachrichtigungs-Präferenzen: „Bei Erwähnungen"
- **Issue per Kommentar schließen** (GitHub-Stil): Checkbox „Schließen & kommentieren" im Kommentarformular
  - Schließt das Issue und speichert den Kommentar in einem Schritt
  - Sendet eine kombinierte E-Mail statt zwei separater Benachrichtigungen
  - Kommentar wird nur angezeigt, wenn das Issue noch nicht geschlossen/abgelehnt ist
- **Tags direkt in der Issue-Ansicht bearbeiten**: Tags können in der Sidebar der Detailansicht ohne den Edit-Modus verwaltet werden
  - Bestehende Tags zeigen ein ×-Symbol zum Entfernen (nur für berechtigte User)
  - Kleines Dropdown zum Hinzufügen weiterer Tags (zeigt nur noch nicht vergebene Tags)
- **Standard-Tags bei Installation/Update**: Die Tags Bug, Feature, Docs und Good Idea werden beim Installieren und Updaten automatisch angelegt (falls noch nicht vorhanden)
  
- **Interaktive Checklisten**: Aufgabenlisten in Beschreibungen und Kommentaren können per Klick direkt abgehakt werden
  - Markdown-Syntax: `- [ ] Offene Aufgabe` und `- [x] Erledigte Aufgabe`
  - Fortschrittsbalken mit Zähler (`x/y Aufgaben erledigt`) in der Detailansicht
  - Kompakter Fortschrittsbalken (4px) in der Issue-Liste wenn Checklisten vorhanden sind
  - Klick auf Checkbox speichert sofort via Server-Request, kein Seitenneulade
- **Zeiterfassung**: Zeit kann über den `/spent`-Befehl in Kommentaren erfasst werden
  - Unterstützte Formate: `2h`, `30m`, `1h 30m`, `90min`
  - `/spent` wird im angezeigten Kommentar ausgeblendet
  - Gesamtzeit aller Einträge im Details-Panel der Detailansicht sichtbar
  - Zeiteinträge werden im Aktivitätsprotokoll festgehalten
  - Neue Datenbank-Tabelle `rex_issue_tracker_time_entries` (id, issue_id, comment_id, user_id, minutes, note, created_at)
- **#Issue-Referenzen**: Verweise auf andere Issues in Kommentaren werden automatisch verlinkt
  - `#42` wird zu einem klickbaren Backend-Link auf Issue #42 – Syntax: Leerzeichen oder Satzzeichen vor/nach `#`, nicht direkt an Wortzeichen (`foo#42` wird nicht ersetzt)
  - Das referenzierte Issue erhält einen Cross-Reference-Eintrag im Aktivitätsverlauf
  - Referenzen innerhalb von Code-Blöcken werden nicht ersetzt

### Bugfixes
- **Doppeltes HTML-Encoding in Links**: `rex_url::backendPage()` liefert bereits HTML-kodierte URLs (`&amp;`) – wird jetzt mit `false` als drittem Parameter aufgerufen um eine rohe URL (`&`) zu erhalten, die dann korrekt einmalig durch `rex_escape()` im HTML-Attribut kodiert wird. Betrifft Checklisten-Formular-Action und `#Issue-Referenz`-Links.
- **#Issue-Referenz-Regex zu weit**: Regex `/#(\d+)/` durch `/(?<!\w)#(\d+)(?!\w)/` ersetzt um Treffer wie `foo#42` oder `#42px` zu vermeiden.

### Neue Klasse
- `FriendsOfREDAXO\IssueTracker\ContentRenderer`: Zentrale Render-Klasse für Beschreibungen und Kommentare
  - `render()`: Markdown-Rendering mit Checklisten, #Issue-Links und `/spent`-Filterung
  - `getChecklistProgress()`: Zählt offene/erledigte Checklisten-Items im Rohtext
  - `toggleChecklistItem()`: Togglet ein einzelnes Checklisten-Item per Index
  - `extractSpentMinutes()` / `stripSpentCommand()`: Parst und entfernt `/spent`-Befehle
  - `formatMinutes()`: Formatiert Minuten als lesbare Zeitangabe (`1h 30m`, `45m`)

### Neue Sprachschlüssel
- `issue_tracker_checklist_items` – „Aufgaben erledigt" / „tasks done"
- `issue_tracker_time_spent` – „Aufgewendete Zeit" / „Time spent"
- `issue_tracker_time_logged` – „Zeit erfasst" / „Time logged"
- `issue_tracker_referenced_in` – „In Issue erwähnt" / „Referenced in issue"

### Neue Datenbank-Tabelle
- `rex_issue_tracker_time_entries`: Speichert Zeiteinträge mit `issue_id`, `comment_id` (nullable), `user_id`, `minutes`, `note`, `created_at`

## [1.6.0] – 2026-03-28

### Neue Funktionen
- **@mention-System**: User können in Kommentaren per `@login` erwähnt werden
  - Autocomplete-Dropdown direkt im CodeMirror/EasyMDE-Editor (erscheint nach `@`-Eingabe, Navigation mit Pfeiltasten)
  - Erwähnungen werden in der neuen Tabelle `issue_tracker_mentions` gespeichert
  - Erwähnte User erhalten eine E-Mail-Benachrichtigung (individual abschaltbar über Präferenzen)
  - Neue Option in den Benachrichtigungs-Präferenzen: „Bei Erwähnungen"
- **Issue per Kommentar schließen** (GitHub-Stil): Checkbox „Schließen & kommentieren" im Kommentarformular
  - Schließt das Issue und speichert den Kommentar in einem Schritt
  - Sendet eine kombinierte E-Mail statt zwei separater Benachrichtigungen
  - Kommentar wird nur angezeigt, wenn das Issue noch nicht geschlossen/abgelehnt ist
- **Tags direkt in der Issue-Ansicht bearbeiten**: Tags können in der Sidebar der Detailansicht ohne den Edit-Modus verwaltet werden
  - Bestehende Tags zeigen ein ×-Symbol zum Entfernen (nur für berechtigte User)
  - Kleines Dropdown zum Hinzufügen weiterer Tags (zeigt nur noch nicht vergebene Tags)
- **Standard-Tags bei Installation/Update**: Die Tags Bug, Feature, Docs und Good Idea werden beim Installieren und Updaten automatisch angelegt (falls noch nicht vorhanden)

### Verbesserungen
- **Einheitliche Status-Label-Farben**: Liste und Detailansicht verwenden jetzt durchgehend dieselben Farben
  - `open → rot (danger)`, `in_progress → orange (warning)`, `planned → blau (info)`, `closed → grün (success)`, `rejected → grau (default)`, `info → dunkelblau (primary)`
- **Prioritäts-Label übersetzt**: Priorität wird jetzt als übersetztes Label angezeigt statt als roher DB-Schlüssel
- **Kombinierte Benachrichtigung**: `NotificationService::notifyCommentWithClose()` sendet eine E-Mail an alle Beteiligten wenn ein Issue via Kommentar geschlossen wird
- **Effizientere User-Abfrage**: Alle berechtigten User werden einmalig geladen und für Watcher-Panel wie @mention-Autocomplete genutzt

### Neue Datenbank-Tabelle
- `rex_issue_tracker_mentions`: Speichert @mention-Einträge mit `issue_id`, `comment_id`, `mentioned_user_id`, `created_by`, `created_at`

### Neue Datenbankspalte
- `rex_issue_tracker_notifications.email_on_mention` (tinyint, Standard: 1): Steuert @mention-E-Mail-Benachrichtigung pro User

## [1.5.1] – 2026-02-11

### Verbesserungen
- **Sidebar komplett neu gestaltet**: Issue-Detailansicht mit 5 klar getrennten Panels statt einer unübersichtlichen Einzelliste
  - Panel 1: Status & Priorität (inkl. Fälligkeitsdatum, Tags)
  - Panel 2: Personen (Zugewiesener, Ersteller)
  - Panel 3: Details (Kategorie, AddOn, Version, Daten, Domain, YForm, Projekt, verwandte Issues)
  - Panel 4: Aktionen (Statusänderung, Erinnerung) – nur für Berechtigte sichtbar
  - Panel 5: Beobachter (Watch/Unwatch, Liste, Einladung)
- **Einstellungen-Seite aktualisiert**: Benachrichtigungsbeschreibungen spiegeln jetzt das beteiligungsbasierte Modell wider
- **Info-Box in Einstellungen**: Erklärt das Benachrichtigungsmodell (Ersteller, Zugewiesener, Kommentierer, Beobachter)
- **Neue Sprachschlüssel**: Panel-Überschriften für Personen, Details und Aktionen (DE + EN)

## [1.5.0] – 2026-02-11

### Neue Funktionen
- **Beteiligungsbasierte Benachrichtigungen**: E-Mails werden nur noch an beteiligte User gesendet (Ersteller, Zugewiesener, Kommentierer, Beobachter) statt an alle berechtigten User
  - Neues Issue → nur der zugewiesene User wird informiert
  - Kommentare → alle Beteiligten (außer Kommentar-Autor)
  - Statusänderungen → alle Beteiligten (außer dem Ändernden)
- **Beobachter-System (Watchers)**: User können Issues beobachten und erhalten Benachrichtigungen
  - Watch/Unwatch-Button in der Issue-Detailansicht
  - Beobachterliste mit Anzahl in der Sidebar
  - Multi-Select zum Einladen weiterer Beobachter (für Ersteller, Manager, Admins)
  - Eingeladene Beobachter erhalten eine einmalige E-Mail-Benachrichtigung
  - Beobachter können von Managern/Admins wieder entfernt werden
- **Dashboard: Beobachtete Issues**: Neues Panel in der rechten Spalte zeigt alle Issues, die der User beobachtet (max. 10, mit Status-Farbe, Überf\u00e4llig-Warnung)\n- **Zugewiesener User als Pflichtfeld**: Jedes Issue muss einem Benutzer zugewiesen werden
  - Validierung sowohl client- als auch serverseitig
  - Aussagekräftige Fehlermeldung bei fehlendem Zugewiesenem

### Verbesserungen
- **Neue DB-Tabelle `issue_tracker_watchers`**: Speichert Issue-Beobachter mit Unique-Index
- **`getInvolvedUsers()`**: Neue Methode im NotificationService sammelt beteiligte User
- **`hasNotificationEnabled()`**: Prüft einzelne Benachrichtigungsspräferenzen pro User
- **Statusänderung**: Der ändernde User wird jetzt korrekt von der Benachrichtigung ausgeschlossen
- **Update-Script**: Legt Standard-Benachrichtigungseinträge für alle berechtigten User an

## [1.4.1] – 2026-02-11

### Bugfixes
- **E-Mail-Benachrichtigungen nur für Admins**: Nicht-Admin-Benutzer erhielten keine E-Mails, da die Berechtigungsprüfung per `LIKE` auf der `role`-Spalte nach Permission-Strings suchte statt nach Rollen-IDs. Berechtigungen werden jetzt korrekt über `rex_user::hasPerm()` geprüft.
- **issue_tracker[issue_manager]** wird jetzt bei Benachrichtigungen berücksichtigt (fehlte vorher)
- **Deaktivierte Benutzer** werden bei Benachrichtigungen korrekt ausgeschlossen (`status = 1`)
- **SQL-Injection-Schutz**: Whitelist-Validierung für Notification-Typ hinzugefügt

## [1.4.0] – 2026-02-11

### Neue Funktionen
- **Erinnerungs-Funktion**: Zugewiesene Benutzer können per Klick an offene Issues erinnert werden
  - Konfigurierbarer Cooldown (Standard: 24 Stunden) zwischen Erinnerungen pro Issue
  - Erinnerungs-Button in der Issue-Detailansicht (rot hervorgehoben)
  - Reminder-Tracking in eigener Datenbank-Tabelle mit History-Eintrag
- **Anpassbare Erinnerungs-Templates**: Reminder E-Mail-Vorlage ist über die Einstellungen anpassbar (DE + EN)
- **Sichere Markdown-Formatierung in E-Mails**: Beschreibungen und Kommentare in E-Mail-Templates unterstützen jetzt:
  - `**fett**` und `*kursiv*`
  - `[Linktext](URL)` für Links
  - Automatische Verlinkung von URLs und E-Mail-Adressen
  - Zeilenumbrüche werden zu `<br>` konvertiert
- **Neue Platzhalter**: `{{sent_by_name}}`, `{{issue_status}}`, `{{due_date}}` für E-Mail-Templates
- **Konfigurierbare Absender-Adresse**: Eigene E-Mail-Absenderadresse in den Einstellungen, mit PHPMailer-Konfiguration als Fallback

### Verbesserungen
- **Tabellendefinitionen zentralisiert**: Alle 14 DB-Tabellen in gemeinsame `table_setup.php` ausgelagert (von `install.php` und `update.php` genutzt)
- **Update-sicheres Template-Management**: Fehlende E-Mail-Templates werden bei Updates automatisch nachgerüstet, ohne bestehende zu überschreiben
- **E-Mail-Darstellung**: `white-space: pre-wrap` durch `nl2br()` ersetzt für saubere Zeilenumbrüche
- **Reminder Cooldown**: Einstellbar über Einstellungen → E-Mail mit Minimum 1 und Maximum 720 Stunden

### Bugfixes
- **E-Mail From-Adresse**: Absenderadresse wird korrekt aus PHPMailer-Konfiguration gelesen statt aus `rex::getProperty('server')` (URL statt E-Mail)

## [1.3.0] – 2026-02-09

### Neue Funktionen
- **Lightbox**: Bilder und Videos direkt in einer Lightbox ansehen
- **Status "Info"**: Neuer Status für informative Issues

### Verbesserungen
- Fehlende Übersetzungen ergänzt

## [1.2.0] – 2026-01-26

### Neue Funktionen
- **Verwandte Issues**: Issues können als verwandt markiert werden (vormals "Duplikat-Markierung")
- **Media Manager Integration**: Automatische Installation der Media Manager Typen bei Erstinstallation

### Verbesserungen
- E-Mail-Templates: Farben und Design verbessert
- Sprachdateien korrigiert und ergänzt
- SQL-Fehler behoben

## [1.1.0] – 2026-01-18

### Neue Funktionen
- **Export-Funktion**: Issues können exportiert werden
- **Gespeicherte Filter**: Häufig verwendete Filtereinstellungen speichern und als Standard festlegen

### Verbesserungen
- Zugriffsrechte korrigiert
- Nachrichtenansicht verbessert
- Fehlende Übersetzungen ergänzt
- Logische Button-Anordnung verbessert

## [1.0.1] – 2026-01-16

### Verbesserungen
- Komfort-Änderungen in der Bedienung
- Farbgebung und Sprachdateien korrigiert
- Seiten-Konfiguration angepasst

## [1.0.0] – 2026-01-09

### Initiales Release
- Vollständige Issue-Verwaltung mit Status-Tracking, Prioritäten und Kategorien
- Verschachtelte Kommentare mit Pin- und Lösungs-Markierung
- Projektmanagement mit Mitglieder-Zuordnung
- Privates Nachrichtensystem zwischen Benutzern
- E-Mail-Benachrichtigungen mit HTML-Templates und Deep-Links (One-Time-Token)
- Dashboard mit Statistiken und Widgets
- Tag-System mit Farbcodierung
- Dateianhang-Verwaltung
- Gespeicherte Filter mit Session-Speicherung
- Broadcast-Funktion für Admin-Nachrichten
- Vollständiger Aktivitätsverlauf
- Private Issues (nur für Ersteller und Admins)
- Anpassbarer Menü-Titel
- Dark Mode Unterstützung
- YRewrite & YForm Integration
