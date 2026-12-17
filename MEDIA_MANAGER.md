# Media Manager Integration

## Automatische Installation von Media Manager Typen

Der Issue Tracker erstellt bei der Installation automatisch zwei Media Manager Typen, wenn der Media Manager verfügbar ist:

### 1. `issue_tracker_attachment`
**Beschreibung:** Issue Tracker Attachments - Original

Dieser Typ lädt die Original-Dateien aus dem Issue Tracker Attachment-Verzeichnis.

**Effekte:**
- `issue_attachment` - Lädt Dateien aus dem Issue Tracker Datenverzeichnis

**Verwendung:**
```php
$url = rex_media_manager::getUrl('issue_tracker_attachment', $filename);
// oder am Objekt: $attachment->getUrl()
```

### 2. `issue_tracker_thumbnail`
**Beschreibung:** Issue Tracker Attachments - Thumbnail 200x200

Dieser Typ erstellt Thumbnails von Bild-Attachments.

**Effekte:**
1. `issue_attachment` - Lädt Dateien aus dem Issue Tracker Datenverzeichnis
2. `resize` - Skaliert Bilder auf maximal 200×200px (ohne Vergrößerung)

**Verwendung:**
```php
$url = rex_media_manager::getUrl('issue_tracker_thumbnail', $filename);
// oder am Objekt: $attachment->getThumbnailUrl() (null, wenn die Datei kein Bild ist oder fehlt)
```

## Update-Verhalten

Die `update.php` prüft bei jedem AddOn-Update, ob die Media Manager Typen vorhanden sind, und legt fehlende neu an. Vorhandene Typen werden nicht verändert.

## Deinstallation

Bei der Deinstallation des Issue Tracker werden die Media Manager Typen automatisch entfernt (zusammen mit dem Data-Ordner des AddOns und damit allen Anhängen):
- Cache der Typen wird geleert
- Effekte werden gelöscht
- Typen werden aus der Datenbank entfernt

## Voraussetzungen

- Der Media Manager muss installiert und verfügbar sein
- Der Custom Effect `rex_effect_issue_attachment` muss registriert sein (siehe `lib/effect_issue_attachment.php`)

## Technische Details

### Registrierung des Custom Effects

Der Custom Effect `rex_effect_issue_attachment` wird in der `boot.php` registriert. Dort hängt außerdem eine Prüfung am
Extension Point `MEDIA_MANAGER_BEFORE_SEND`, die für beide Typen vor jeder Auslieferung läuft:

```php
if (rex_addon::get('media_manager')->isAvailable()) {
    rex_media_manager::addEffect('rex_effect_issue_attachment');

    rex_extension::register('MEDIA_MANAGER_BEFORE_SEND', static function (): void {
        // nur issue_tracker_attachment und issue_tracker_thumbnail
        // Attachment::canDeliver($filename) prüft die Rechte, sonst 403 Forbidden
    });
}
```

### Effect-Klasse

Die Klasse `rex_effect_issue_attachment` befindet sich in `lib/effect_issue_attachment.php` und lädt Dateien aus dem Issue Tracker Datenverzeichnis:

```php
$filepath = rex_path::addonData('issue_tracker', 'attachments/' . $filename);
```

### Sicherheit

- Dateien werden nicht aus dem öffentlichen Verzeichnis geladen, sondern aus `rex_path::addonData()`
- Die Ausgabe erfolgt über den Media Manager, der das Caching übernimmt
- Ausgeliefert wird nur an angemeldete Backend-Benutzer mit dem Recht `issue_tracker[]` (oder Admins); gehört die Datei zu
  einem Issue, müssen sie dieses Issue sehen dürfen (`Attachment::canDeliver()`). Sonst antwortet der Server mit 403.
- Die Prüfung läuft am Extension Point `MEDIA_MANAGER_BEFORE_SEND` und greift damit auch für Dateien aus dem Cache des
  Media Managers

## Fehlerbehebung

### Media Manager Typen fehlen

Wenn die Media Manager Typen fehlen, werden sie durch eine Re-Installation des AddOns oder beim nächsten Update wieder angelegt.

### Cache-Probleme

Bei Problemen mit der Darstellung der Attachments kann der Media Manager Cache geleert werden:
```php
// deleteCacheByType() erwartet die ID des Typs, deleteCache() den Namen
rex_media_manager::deleteCache(null, 'issue_tracker_attachment');
rex_media_manager::deleteCache(null, 'issue_tracker_thumbnail');
```

Oder manuell im Media Manager Backend unter "Typen" → "Cache löschen".
