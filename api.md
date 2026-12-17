# Issue Tracker API Dokumentation

Diese Dokumentation beschreibt die Statistik-Schnittstelle des Issue Trackers für die externe Integration, z.B. in Monitoring-Dashboards oder PWAs, und am Ende einige PHP-Methoden für eigene Erweiterungen.

## Authentifizierung

Alle API-Anfragen müssen mit einem API-Token authentifiziert werden. Der Token kann auf zwei Arten übermittelt werden:

### 1. Authorization Header (empfohlen)

```
Authorization: Bearer YOUR_API_TOKEN
```

### 2. Query Parameter

```
?api_token=YOUR_API_TOKEN
```

## Token generieren

1. Navigiere zu **Issue Tracker** → **Einstellungen** → **Allgemein** (nur Admins)
2. Öffne unter **Erweitert** den Abschnitt **Anbindung an andere Systeme**
3. Klicke bei **Zugangsschlüssel (API-Token)** auf **Token generieren**
4. Kopiere den Token über das Kopier-Symbol

Der Token bleibt dort für Admins sichtbar; darunter steht die Adresse des Endpoints. Optional legt **Name dieser Website**
fest, was die API unter `installation.name` liefert.

> **Wichtig**: Bei Neugenerierung wird der alte Token sofort ungültig.

---

## Endpoints

### GET /index.php?rex-api-call=issue_tracker_stats

Liefert Statistiken über Issues und Nachrichten der Installation.

#### Request

```bash
curl -H "Authorization: Bearer YOUR_TOKEN" \
     "https://example.com/index.php?rex-api-call=issue_tracker_stats"
```

Die Einstellungsseite zeigt die Adresse auf Basis der Server-Adresse aus den REDAXO-Einstellungen.

#### Response (200 OK)

```json
{
    "success": true,
    "timestamp": "2026-01-09T14:30:00+01:00",
    "installation": {
        "name": "Beispiel-Website",
        "url": "https://example.com/",
        "version": "3.12.0"
    },
    "stats": {
        "issues": {
            "total": 42,
            "open": 18,
            "by_status": {
                "open": 8,
                "in_progress": 4,
                "planned": 2,
                "info": 1,
                "rejected": 3,
                "closed": 24
            },
            "overdue": 2,
            "created_today": 1
        },
        "messages": {
            "unread": 3
        },
        "recent_issues": [
            {
                "id": 42,
                "title": "Kontaktformular funktioniert nicht",
                "status": "open",
                "priority": "high",
                "created_at": "2026-01-09 10:15:00"
            },
            {
                "id": 41,
                "title": "Newsletter-Anmeldung überprüfen",
                "status": "in_progress",
                "priority": "normal",
                "created_at": "2026-01-08 16:30:00"
            }
        ]
    }
}
```

#### Fehler-Responses

Bei Fehlern antwortet die API mit dem passenden HTTP-Status und JSON.

**401 Unauthorized** - Token fehlt
```json
{
    "success": false,
    "error": "API-Token fehlt. Sende Token als Authorization-Header oder api_token Parameter."
}
```

**403 Forbidden** - Token ungültig oder noch kein Token generiert
```json
{
    "success": false,
    "error": "Ungültiger API-Token."
}
```

---

## Response-Felder

### installation

| Feld | Typ | Beschreibung |
|------|-----|--------------|
| `name` | string | Einstellung „Name dieser Website“, sonst der Server-Name aus den REDAXO-Einstellungen bzw. der Host |
| `url` | string | Server-URL der REDAXO-Installation (`rex::getServer()`) |
| `version` | string | Version des Issue Tracker AddOns |

### stats.issues

| Feld | Typ | Beschreibung |
|------|-----|--------------|
| `total` | integer | Gesamtanzahl aller Issues |
| `open` | integer | Alle Issues außer Status `closed` (zählt also auch `rejected` und `info` mit) |
| `by_status` | object | Anzahl Issues pro Status-Schlüssel; nur Status, die vorkommen |
| `overdue` | integer | Fälligkeit überschritten, Status weder `closed` noch `rejected` |
| `created_today` | integer | Heute erstellte Issues |

Entwürfe zählen nirgends mit. Private Issues zählen mit, auch in `recent_issues`.

### stats.messages

| Feld | Typ | Beschreibung |
|------|-----|--------------|
| `unread` | integer | Ungelesene private Nachrichten aller Benutzer (ohne vom Empfänger gelöschte) |

### recent_issues

Array der 5 zuletzt angelegten Issues (nach `created_at`) mit:

| Feld | Typ | Beschreibung |
|------|-----|--------------|
| `id` | integer | Issue-ID |
| `title` | string | Titel des Issues |
| `status` | string | Status-Schlüssel (open, in_progress, planned, info, rejected, closed) |
| `priority` | string | Priorität (low, normal, high, urgent) |
| `created_at` | string | Erstellungsdatum (Y-m-d H:i:s) |

---

## CORS

Die API unterstützt CORS und erlaubt Anfragen von allen Origins:

```
Access-Control-Allow-Origin: *
Access-Control-Allow-Methods: GET, OPTIONS
Access-Control-Allow-Headers: Authorization, Content-Type
```

---

## Beispiele

### JavaScript (Fetch API)

```javascript
async function getIssueTrackerStats(url, token) {
    const response = await fetch(`${url}/index.php?rex-api-call=issue_tracker_stats`, {
        headers: {
            'Authorization': `Bearer ${token}`
        }
    });
    
    if (!response.ok) {
        throw new Error('API request failed');
    }
    
    return response.json();
}

// Verwendung
const stats = await getIssueTrackerStats('https://example.com', 'your-token');
console.log(`Offene Issues: ${stats.stats.issues.open}`);
```

### PHP

```php
$url = 'https://example.com/index.php?rex-api-call=issue_tracker_stats';
$token = 'your-api-token';

$context = stream_context_create([
    'http' => [
        'header' => "Authorization: Bearer $token\r\n"
    ]
]);

$response = file_get_contents($url, false, $context);
$data = json_decode($response, true);

echo "Offene Issues: " . $data['stats']['issues']['open'];
```

### Python

```python
import requests

url = 'https://example.com/index.php'
token = 'your-api-token'

response = requests.get(
    url,
    params={'rex-api-call': 'issue_tracker_stats'},
    headers={'Authorization': f'Bearer {token}'}
)

data = response.json()
print(f"Offene Issues: {data['stats']['issues']['open']}")
```

---

## Rate Limiting

Aktuell gibt es kein Rate Limiting. Für Polling-Anwendungen empfehlen wir ein Intervall von mindestens 30 Sekunden.

---

## Sicherheit

- Tokens werden mit 256-Bit Zufallsdaten generiert (64 Hex-Zeichen)
- Der Token liegt im Klartext in `rex_issue_tracker_settings` und ist für Admins in den Einstellungen sichtbar; der
  Vergleich erfolgt zeitkonstant (`hash_equals`)
- Token generieren dürfen nur Admins (POST mit CSRF-Schutz)
- Verwende HTTPS für alle API-Anfragen; als Query-Parameter landet der Token leicht in Server-Logs, daher besser den
  Authorization-Header nutzen
- Tokens können jederzeit neu generiert werden (alter Token wird ungültig)
- Teile Tokens niemals öffentlich

---

## PHP-Methoden für eigene Erweiterungen

Namespace `FriendsOfREDAXO\IssueTracker`. Die SQL-Bedingungen liefern einen Ausdruck für eigene `WHERE`-Klauseln; `$alias`
ist der Tabellen-Alias der Issues-Tabelle, `$userId` ist ohne Angabe der angemeldete Benutzer.

### Entwürfe (`Issue`)

```php
$issue->setDraft(bool $isDraft): void
$issue->isDraft(): bool
$issue->publish(?int $userId = null): bool   // setzt das Anlegedatum neu, Eintrag im Verlauf; verschickt keine Mails
Issue::draftCondition(string $alias = 'i', ?int $userId = null): string
```

Nach `publish()` verschickt `NotificationService::notifyNewIssue($issue)` bei Bedarf die üblichen E-Mails.

### „Neu“-Kennzeichnung (`Issue`)

```php
Issue::unreadCondition(string $alias = 'i', ?int $userId = null): string
Issue::unreadIds(array $issueIds, ?int $userId = null): array   // IDs der für den Benutzer neuen Themen
Issue::markRead(int $issueId, int $userId): void
```

### Eigenes Postfach (`Project`)

```php
$project->setOwnInbox(bool $ownInbox): void
$project->getOwnInbox(): bool
Project::ownInboxCondition(string $alias = 'i'): string   // blendet Themen aus Projekten mit eigenem Postfach aus
```

### Benachrichtigungen (`NotificationService`)

```php
NotificationService::notifyNewIssue(Issue $issue): void
NotificationService::notifyNewComment(Comment $comment, Issue $issue): void
NotificationService::notifyStatusChange(Issue $issue, string $oldStatus, string $newStatus, ?int $changedBy = null): void
NotificationService::notifyAssignment(Issue $issue, rex_user $assignedUser): void
NotificationService::notifyCommentWithStatus(Comment $comment, Issue $issue, string $oldStatus): void
NotificationService::notifyCommentWithClose(Comment $comment, Issue $issue, string $oldStatus): void // ruft notifyCommentWithStatus() auf
```

### Rechte (`PermissionService`)

```php
PermissionService::canUseReviews(): bool          // Admin, issue_tracker[issue_manager] oder issue_tracker[reviews]
PermissionService::canManageAllReviews(): bool    // Admin oder issue_tracker[issue_manager]
PermissionService::hasDomainAccess(int $domainId): bool
PermissionService::hasMountAccess(rex_user $user, int $mountId): bool
```

`hasMountAccess()` prüft das Strukturrecht: Der Benutzer muss die Kategorie bearbeiten dürfen, in der die Domain liegt;
ohne Mount-ID (ganze Struktur) braucht er Zugriff auf alle Kategorien. `hasDomainAccess()` ermittelt die Mount-ID der
YRewrite-Domain und prüft ebenso. Admins haben immer Zugriff.
