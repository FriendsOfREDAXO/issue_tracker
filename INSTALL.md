# REDAXO Issue Tracker - Installationsanleitung

## Schnellstart

1. **Addon installieren**
   - Gehe zu "AddOns" im REDAXO-Backend
   - Klicke bei "Issue Tracker" auf "Installieren"
   - Klicke auf "Aktivieren"

2. **Berechtigungen einrichten**
   - Gehe zu "Benutzer" → "Rollen"
   - Bearbeite eine Rolle oder erstelle eine neue
   - Aktiviere "Issue Tracker [issue_tracker[]]" (Voraussetzung für alle weiteren Rechte)
   - Optional: "Issue Tracker - Issue Manager [issue_tracker[issue_manager]]" oder
     "Issue Tracker - Reviews [issue_tracker[reviews]]" (siehe [Berechtigungen](#berechtigungen))
   - Speichern

3. **Erste Schritte**
   - Öffne den Issue Tracker über den Menüpunkt oder den Knopf „Issue Tracker“ in der Kopfzeile
   - Klicke auf „Neu“ (oder „Neues Thema“ in der Kopfzeile)
   - Fülle das Formular aus und speichere

4. **Update**
   - Neue Tabellen und Spalten legt das Update automatisch an, fehlende E-Mail-Vorlagen und Media-Manager-Typen ebenso
   - Eigene E-Mail-Vorlagen bleiben unverändert; den Platzhalter `{{affected_page}}` bei Bedarf von Hand ergänzen
   - Die Ebene über dem Backend lässt sich unter Einstellungen → Allgemein („Als Vollbild öffnen“) abschalten

5. **Deployment mit ydeploy**
   - Anhänge und Bildschirmausschnitte liegen im Data-Ordner des AddOns. Er gehört in `deploy.php` zu den geteilten
     Ordnern (`shared_dirs`), siehe README. Fehlt der Eintrag, weisen die Seiten „Reviews“ und „Einstellungen“ Admins darauf hin.

## Datenbank-Tabellen

Bei der Installation werden folgende Tabellen erstellt:

- `rex_issue_tracker_issues` - Haupt-Tabelle für Issues
- `rex_issue_tracker_comments` - Kommentare
- `rex_issue_tracker_tags` - Tags
- `rex_issue_tracker_issue_tags` - Zuordnung Issues ↔ Tags
- `rex_issue_tracker_notifications` - Benachrichtigungseinstellungen
- `rex_issue_tracker_settings` - Globale Einstellungen und E-Mail-Vorlagen
- weitere Tabellen für Anhänge, Verlauf, gespeicherte Filter, Projekte, Nachrichten, E-Mail-Token, Erinnerungen, Beobachter,
  Erwähnungen, Zeiteinträge, „Neu“-Kennzeichnung, Hinweise nach dem Login und das Review im Frontend (vollständige Liste in der README)

Außerdem legt die Installation die Media-Manager-Typen `issue_tracker_attachment` und `issue_tracker_thumbnail` an
(siehe [MEDIA_MANAGER.md](MEDIA_MANAGER.md)) und den Ordner `attachments` im Data-Ordner des AddOns.

## Standard-Einstellungen

Nach der Installation sind folgende Einstellungen aktiv:

### Kategorien
- Redaktion
- Technik
- AddOn
- Support
- Medien
- Struktur
- Review (für Anmerkungen aus dem Review im Frontend)

### Tags
- Bug
- Feature
- Docs
- Good Idea
- Info (Themen mit diesem Tag stehen unter „Wissen“)

### Status
- Offen
- In Arbeit
- Geplant
- Info (Wissenseinträge)
- Abgelehnt
- Erledigt

### Prioritäten
- Niedrig
- Normal
- Hoch
- Dringend

### E-Mail
- Benachrichtigungen: Aktiviert
- Absender-Name: "REDAXO Issue Tracker" – solange diese Vorgabe steht, wird beim Versand daraus „Name der Website – Menütitel“
- Absender-Adresse: leer (dann gilt die Adresse aus PHPMailer)
- Wartezeit zwischen zwei Erinnerungen: 24 Stunden

## Berechtigungen

### issue_tracker[]
Basis-Berechtigung für den Zugriff auf den Issue Tracker und Voraussetzung für die weiteren Rechte.
Benutzer mit dieser Berechtigung können:
- Issues ansehen, erstellen und kommentieren
- eigene und ihnen zugewiesene Issues bearbeiten (auch Status und Tags)
- Postfach, Filter, Export und Nachrichten nutzen

### issue_tracker[issuer]
Wird registriert und wie `issue_tracker[]` als Zugang gewertet (z. B. bei der Auswahl von Zuständigen),
schaltet derzeit aber nichts zusätzlich frei.

### issue_tracker[issue_manager]
Manager: alle Themen bearbeiten und löschen, private Themen sehen, Wissenseinträge pflegen, Projekte anlegen und verwalten,
interne Kommentare und Aktivitätsverlauf sehen, Hinweis nach dem Login setzen, alle Review-Runden verwalten.

### issue_tracker[reviews]
Review-Runden anlegen und die selbst angelegten verwalten: Teilnehmende und Gäste einladen, Links verschicken,
Zugänge sperren. Runden anderer Benutzer sind nicht sichtbar. Für eine Redakteursrolle gedacht, die Reviews
organisiert, ohne Issue-Manager zu sein.

### admin
Vollzugriff auf alle Funktionen.
Admins können zusätzlich:
- Einstellungen, Kategorien, Tags und E-Mail-Vorlagen ändern
- private Issues anlegen
- interne Kommentare erstellen
- Rundschreiben senden
- Issues erneut per E-Mail senden

## E-Mail-Konfiguration

Stelle sicher, dass das PHPMailer-AddOn korrekt konfiguriert ist:

1. Gehe zu "AddOns" → "PHPMailer"
2. Konfiguriere SMTP-Einstellungen
3. Teste die E-Mail-Versendung

Benachrichtigungen werden gesendet bei:
- Neuen Issues (an die zuständige Person, ohne Zuständigkeit an alle Benutzer des Issue Trackers)
- Neuen Kommentaren und Status-Änderungen (an Beteiligte: Ersteller, Zuständige, Kommentierende, Beobachter)
- Zuweisungen (an die zugewiesene Person)
- Erwähnungen und privaten Nachrichten

Jede Person kann einzelne Benachrichtigungen unter „Meine Benachrichtigungen“ abschalten. Für Entwürfe werden keine
E-Mails verschickt.

## Anpassungen

### Kategorien anpassen
1. Gehe zu "Issue Tracker" → "Einstellungen" → "Allgemein"
2. Bearbeite, füge hinzu oder entferne Kategorien
3. Speichern

### E-Mail-Einstellungen
1. Gehe zu "Issue Tracker" → "Einstellungen" → "Allgemein"
2. Aktiviere/Deaktiviere Benachrichtigungen
3. Ändere Absender-Name
4. Speichern

### Tags erstellen
Admins legen Tags mit Name und Farbe unter "Issue Tracker" → "Einstellungen" → "Allgemein" an, bearbeiten oder
löschen sie dort. Im Themenformular und in der Liste können Admins ein neues Tag auch direkt anlegen.

## Troubleshooting

### E-Mails werden nicht versendet
- Prüfe PHPMailer-Konfiguration
- Prüfe ob E-Mail-Benachrichtigungen aktiviert sind (Einstellungen)
- Prüfe das Systemlog ("System" → "Logdateien"); fehlgeschlagene Sendungen werden dort protokolliert

### Keine Berechtigung
- Stelle sicher, dass die Rolle des Benutzers das Recht "issue_tracker[]" enthält – auch zusätzlich zu
  `issue_manager` oder `reviews`
- Admins haben automatisch Zugriff

### Issues werden nicht angezeigt
- Prüfe Filter-Einstellungen
- Stelle sicher, dass Issues existieren
- Prüfe Datenbank-Verbindung

## Deinstallation

Bei der Deinstallation werden alle Datenbank-Tabellen, der Data-Ordner des AddOns (mit allen Anhängen und
Bildschirmausschnitten) und die Media-Manager-Typen entfernt.
**ACHTUNG:** Alle Issues, Kommentare, Anhänge, Nachrichten und Einstellungen werden gelöscht! Vorher bei Bedarf unter
"Einstellungen" → "Backup/Export" exportieren.

1. Gehe zu "AddOns"
2. Klicke bei "Issue Tracker" auf "Deaktivieren"
3. Klicke auf "Deinstallieren"
4. Bestätige die Aktion

## Support

Bei Fragen oder Problemen:
- Fragen im REDAXO Slack
- Fehler und Wünsche: [GitHub Issues](https://github.com/FriendsOfREDAXO/issue_tracker/issues)
- Prüfe die README.md für weitere Informationen
