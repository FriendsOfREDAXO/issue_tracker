# E-Mail Templates für Issue Tracker

## Übersicht

Der Issue Tracker verschickt seine Benachrichtigungen als HTML-E-Mails mit Textfassung. Fünf Arten lassen sich als
Vorlage anpassen; die übrigen Mails nutzen feste Texte aus den Sprachdateien und dasselbe Gerüst.

## Features

### 1. HTML-Design
- **Responsives Gerüst** (max. 600px) mit einfarbigem Kopf: Titel der Website, Domain und Menütitel des Issue Trackers
- **Betreff** beginnt mit der Domain, z. B. `[example.org] …`
- **Informationsboxen**, **Schaltflächen** für Links zu Issues und **Badges** für Priorität und Kategorie
- **Automatisch erzeugte Textfassung** (ohne CSS, Links mit Adresse)

### 2. Template-Typen

Es gibt 5 anpassbare E-Mail-Typen, jeweils in Deutsch und Englisch:

1. **Neues Issue** (`new_issue`)
   - Wird versendet, wenn ein neues Issue erstellt wird
   - Enthält: Titel, Kategorie, Priorität, Beschreibung, Ersteller

2. **Neuer Kommentar** (`new_comment`)
   - Wird versendet, wenn ein Kommentar hinzugefügt wird
   - Enthält: Issue-Titel, Kommentar-Text, Kommentator

3. **Status-Änderung** (`status_change`)
   - Wird versendet, wenn der Status geändert wird
   - Enthält: Issue-Titel, alter Status, neuer Status

4. **Zuweisung** (`assignment`)
   - Wird versendet, wenn ein Issue zugewiesen wird
   - Enthält: Issue-Details, Beschreibung

5. **Erinnerung** (`reminder`)
   - Wird versendet, wenn jemand über „Erinnerung senden“ die zuständige Person erinnert
   - Enthält: Issue-Details, Status, Fälligkeit, Beschreibung (gekürzt auf 500 Zeichen), Absender der Erinnerung

Die Vorlagen liegen in `rex_issue_tracker_settings` unter den Schlüsseln `email_template_<typ>_<sprache>`,
z. B. `email_template_new_issue_de`. Gewählt wird die Sprache aus dem REDAXO-Profil des Empfängers (`de`/`en`),
sonst Deutsch.

**Nicht als Vorlage anpassbar** sind die Mails zu Antwort mit Statuswechsel, Erwähnung, Beobachter, Duplikat,
privaten Nachrichten, Rundschreiben, „Erneut per E-Mail senden“ und die Mails an Review-Gäste. Ihre Texte kommen aus
den Sprachdateien; die Mails zu Antwort mit Statuswechsel, Erwähnung, Beobachter und Duplikat in der Sprache des
Empfängers.

### 3. Template-Verwaltung

#### Bearbeiten von Templates
- Unter **Einstellungen → E-Mail-Templates** (nur Admins) können alle Templates angepasst werden
- Links die Auswahl der Vorlage und der Sprache (Deutsch/English), darunter die Platzhalter – ein Klick fügt sie ein
- Bearbeitet wird der HTML-Quelltext in einem Textfeld; die Vorschau zeigt das Ergebnis mit Beispielwerten
- **Test an mich senden** schickt die Vorlage mit Beispielwerten an die eigene Adresse

#### Zurücksetzen auf Standard
- Unter **Alle Vorlagen auf Standard zurücksetzen** stellt **Zurücksetzen** die mitgelieferten Vorlagen wieder her
- Bestätigungsdialog schützt vor versehentlichem Zurücksetzen
- Setzt **alle 10 Templates** (5 Typen × 2 Sprachen) zurück

## Platzhalter

Folgende Platzhalter stehen in den Templates zur Verfügung. Nicht jeder Platzhalter wird in jeder Mail befüllt; was fehlt,
bleibt als Text stehen.

- `{{recipient_name}}` - Name des Empfängers
- `{{issue_id}}` - ID des Issues
- `{{issue_title}}` - Titel des Issues
- `{{issue_category}}` - Kategorie des Issues (neues Issue, Zuweisung, Erinnerung)
- `{{issue_priority}}` - Priorität des Issues (neues Issue, Zuweisung, Erinnerung)
- `{{issue_description}}` - Beschreibung des Issues (neues Issue, Zuweisung, Erinnerung)
- `{{creator_name}}` - Name des Erstellers bzw. des Kommentar-Autors (neues Issue, neuer Kommentar)
- `{{comment_text}}` - Text des Kommentars (neuer Kommentar)
- `{{old_status}}` - Alter Status, übersetzt in die Sprache des Empfängers (bei Status-Änderungen)
- `{{new_status}}` - Neuer Status, übersetzt (bei Status-Änderungen)
- `{{changed_by}}` - Wer den Status geändert hat: Name, sonst Login (bei Status-Änderungen). Gespeicherte Vorlagen bekommen
  die Zeile „Geändert von“ beim Update automatisch, sofern sie `{{new_status}}</span>` enthalten
- `{{issue_url}}` - Einmaliger Deep-Link zum Issue (30 Tage gültig)
- `{{sent_by_name}}` - Wer die Erinnerung ausgelöst hat (nur Erinnerung)
- `{{issue_status}}` - Status (nur Erinnerung)
- `{{due_date}}` - Zeile „Fällig am …“ inkl. Beschriftung, leer ohne Fälligkeit (nur Erinnerung)
- `{{affected_page}}` - Zeile „Betroffene Seite: …“ inkl. Beschriftung: Titel und absolute Frontend-Adresse des Artikels bzw. die eingegebene Adresse, für Empfänger mit Rechten zusätzlich „Im Backend bearbeiten“. Leer, wenn keine Seite gesetzt ist. Steht in den Standardvorlagen am Ende des Infokastens; unveränderte Standardvorlagen werden beim Update automatisch ergänzt, angepasste Vorlagen nicht.

## Technische Details

### Klassen

#### EmailTemplateService
Service-Klasse für Template-Verwaltung:

```php
use FriendsOfREDAXO\IssueTracker\EmailTemplateService;

// HTML-Wrapper um Content generieren
$html = EmailTemplateService::getHtmlWrapper($content, $title);

// Standard-Templates abrufen
$templates = EmailTemplateService::getDefaultHtmlTemplates();

// Alle Templates zurücksetzen
$count = EmailTemplateService::resetToDefaults();

// Template laden
$template = EmailTemplateService::getTemplate('email_template_new_issue_de');

// Template speichern
EmailTemplateService::saveTemplate('email_template_new_issue_de', $htmlContent);
```

### HTML-Wrapper

Der `getHtmlWrapper()` erstellt eine vollständige HTML-E-Mail mit:
- Responsive Layout (max-width: 600px)
- `<style>`-Block mit den Klassen unten; der Kopf hat seine Farben inline
- Kopf mit Titel der Website, Domain und Menütitel (`MailSite::header()`)
- Strukturierte Content-Bereiche
- Footer mit Hinweistext (Name des Issue Trackers und der Website)

### Automatisches Wrapping

Beim Versand (`NotificationService::sendMail()` → `MailSite::wrap()`) wird erkannt, ob ein Template bereits ein
vollständiges HTML-Dokument ist:
- Ohne `<!DOCTYPE html>` bzw. `<html>` → Wrapping mit `getHtmlWrapper()`
- Vollständiges HTML → direkte Verwendung; fehlt der Kopf der Website, wird er nach `<body>` eingefügt

Dies ermöglicht sowohl:
- HTML-Snippets (nur Body-Content)
- Vollständige HTML-Dokumente

## Design-Elemente

### CSS-Klassen im Template

```html
<!-- Info-Box mit Border -->
<div class="info-box">
    <strong>Label:</strong> Value
</div>

<!-- Button/Call-to-Action -->
<a href="URL" class="button">Text →</a>

<!-- Badges -->
<span class="badge badge-danger">Hoch</span>
<span class="badge badge-warning">Mittel</span>
<span class="badge badge-info">Kategorie</span>
<span class="badge badge-success">Status</span>
<span class="badge badge-secondary">Sonstiges</span>

<!-- Beschreibungs-Box (code-style) -->
<div class="description">{{issue_description}}</div>

<!-- Warnungs-Box -->
<div class="warning">Warnung!</div>
```

### Farben

- **Kopf, Überschriften, Schaltflächen**: #24405f
- **Hintergrund**: #f4f4f4
- **Content**: #ffffff
- **Borders**: #e9ecef
- **Text**: #333333
- **Footer-Text**: #555555

## Verhalten bei Installation und Update

- Installation und Update legen nur **fehlende** Vorlagen an; vorhandene, auch angepasste, bleiben unverändert
- Ausnahmen: `{{affected_page}}` wird in unveränderte Standardvorlagen eingefügt, die Zeile mit `{{changed_by}}` in
  gespeicherte Status-Vorlagen (siehe Platzhalter)
- Eine Reinstallation setzt keine Vorlagen zurück; dafür gibt es **Zurücksetzen**

## Best Practices

### Template-Anpassungen

1. **Wichtige Farben inline setzen** - Manche E-Mail-Clients ignorieren `<style>`-Blöcke
2. **Responsive Breakpoints** - max-width: 600px für Desktop, 100% für Mobile
3. **Tabellen für Layout** - Wenn nötig (für sehr alte Clients)
4. **Farbkontraste beachten** - Mindestens 4.5:1 für Lesbarkeit
5. **Textfassung** - wird automatisch aus dem HTML erzeugt (`MailSite::text()`)

### Testen

E-Mail-Templates sollten getestet werden mit:
- Gmail (Web/Mobile)
- Outlook (Desktop/Web)
- Apple Mail
- Thunderbird

### Personalisierung

Templates können angepasst werden für:
- Corporate Design/CI
- Andere Farbschemata
- Zusätzliche Informationen

## Troubleshooting

### Templates werden nicht angezeigt
- Prüfen ob `email_enabled` in Settings aktiviert ist
- Datenbank-Tabelle `rex_issue_tracker_settings` prüfen
- Fehlt eine Vorlage in der Sprache des Empfängers, wird die deutsche genommen, sonst ein fest eingebauter Fallback

### HTML wird nicht gerendert
- Der Issue Tracker setzt `isHTML(true)` und eine Textfassung; zeigt das Programm nur Text, liegt es meist an dessen
  Einstellungen
- Server-Mailkonfiguration bzw. PHPMailer-Einstellungen prüfen

### Platzhalter werden nicht ersetzt
- Doppelte geschweifte Klammern verwenden: `{{key}}`
- Keine Leerzeichen in Platzhaltern
- Case-sensitive: `{{issue_title}}` nicht `{{Issue_Title}}`

### Reset funktioniert nicht
- Berechtigungen prüfen (nur Admins)
- Datenbank-Schreibrechte prüfen
- PHP-Fehlerlog konsultieren

## Sicherheit

- **Nur Admins** können Vorlagen bearbeiten, testen und zurücksetzen (Formulare mit CSRF-Schutz)
- **Beschreibung und Kommentar** (`{{issue_description}}`, `{{comment_text}}`): HTML wird entfernt und maskiert, danach
  wird einfaches Markdown umgesetzt (fett, kursiv, Links nur mit http(s) und mailto, Zeilenumbrüche)
- **Alle übrigen Platzhalter** (Titel, Namen, Kategorie, Status …) werden als Text eingesetzt; `{{affected_page}}` ist
  fertiges HTML aus dem AddOn
- **Deep-Links** mit Einmal-Tokens (30 Tage Gültigkeit)

## Support

Bei Fragen oder Problemen:
- GitHub Issues: [FriendsOfREDAXO/issue_tracker](https://github.com/FriendsOfREDAXO/issue_tracker)
- REDAXO Slack
