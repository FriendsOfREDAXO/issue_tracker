<?php

/**
 * Issue Model.
 *
 * @package issue_tracker
 */

namespace FriendsOfREDAXO\IssueTracker;

use DateTime;
use Exception;
use rex;
use rex_sql;
use rex_user;

use function is_array;

class Issue
{
    private int $id = 0;
    private string $title = '';
    private string $description = '';
    private string $category = '';
    private string $status = 'open';
    private string $priority = 'normal';
    private ?int $assignedUserId = null;
    private ?string $assignedAddon = null;
    private ?string $version = null;
    private ?DateTime $dueDate = null;
    private bool $isPrivate = false;
    private bool $notified = false;
    private bool $isDraft = false;
    private int $createdBy = 0;
    private ?DateTime $createdAt = null;
    private ?DateTime $updatedAt = null;
    private ?DateTime $closedAt = null;
    /** @var array<int> */
    private array $domainIds = [];
    /** @var array<string> */
    private array $yformTables = [];
    private ?int $projectId = null;
    private ?int $duplicateOf = null;
    private int $sortOrder = 0;
    private ?int $articleId = null;
    private ?int $clangId = null;
    private ?string $affectedUrl = null;
    private ?string $sourceUrl = null;
    private ?string $sourceTitle = null;
    private int $guestId = 0;

    /**
     * Lädt ein Issue aus der Datenbank.
     */
    public static function get(int $id): ?self
    {
        $sql = rex_sql::factory();
        $sql->setQuery('SELECT * FROM ' . rex::getTable('issue_tracker_issues') . ' WHERE id = ?', [$id]);

        if (0 === $sql->getRows()) {
            return null;
        }

        return self::fromSql($sql);
    }

    /**
     * Gibt alle Issues zurück.
     */
    public static function getAll(?string $status = null, ?string $category = null): array
    {
        $sql = rex_sql::factory();
        $where = [];
        $params = [];

        if (null !== $status) {
            $where[] = 'status = ?';
            $params[] = $status;
        }

        if (null !== $category) {
            $where[] = 'category = ?';
            $params[] = $category;
        }

        $where[] = self::draftCondition('');
        $whereClause = ' WHERE ' . implode(' AND ', $where);
        $sql->setQuery(
            'SELECT * FROM ' . rex::getTable('issue_tracker_issues') . $whereClause . ' ORDER BY created_at DESC',
            $params,
        );

        $issues = [];
        foreach ($sql as $row) {
            $issues[] = self::fromSql($row);
        }

        return $issues;
    }

    /**
     * Erstellt ein Issue aus SQL-Daten.
     */
    private static function fromSql(rex_sql $sql): self
    {
        $issue = new self();
        $issue->id = (int) $sql->getValue('id');
        $issue->title = (string) $sql->getValue('title');
        $issue->description = (string) $sql->getValue('description');
        $issue->category = (string) $sql->getValue('category');
        $issue->status = (string) $sql->getValue('status');
        $issue->priority = (string) $sql->getValue('priority');
        $issue->assignedUserId = $sql->hasValue('assigned_user_id') && $sql->getValue('assigned_user_id') ? (int) $sql->getValue('assigned_user_id') : null;
        $issue->assignedAddon = $sql->hasValue('assigned_addon') && $sql->getValue('assigned_addon') ? (string) $sql->getValue('assigned_addon') : null;
        $issue->version = $sql->hasValue('version') && $sql->getValue('version') ? (string) $sql->getValue('version') : null;
        $issue->isPrivate = (bool) $sql->getValue('is_private');
        $issue->notified = (bool) $sql->getValue('notified');
        $issue->isDraft = $sql->hasValue('is_draft') && (bool) $sql->getValue('is_draft');
        $issue->createdBy = (int) $sql->getValue('created_by');
        $issue->guestId = $sql->hasValue('guest_id') ? (int) $sql->getValue('guest_id') : 0;
        $issue->createdAt = new DateTime((string) $sql->getValue('created_at'));
        $issue->updatedAt = new DateTime((string) $sql->getValue('updated_at'));

        if ($sql->hasValue('due_date') && $sql->getValue('due_date')) {
            $issue->dueDate = new DateTime((string) $sql->getValue('due_date'));
        }

        if ($sql->hasValue('closed_at') && $sql->getValue('closed_at')) {
            $issue->closedAt = new DateTime((string) $sql->getValue('closed_at'));
        }

        // Domain IDs aus JSON laden
        if ($sql->hasValue('domain_ids') && $sql->getValue('domain_ids')) {
            $decoded = json_decode((string) $sql->getValue('domain_ids'), true);
            $issue->domainIds = is_array($decoded) ? array_map('intval', $decoded) : [];
        }

        // YForm Tables aus JSON laden
        if ($sql->hasValue('yform_tables') && $sql->getValue('yform_tables')) {
            $decoded = json_decode((string) $sql->getValue('yform_tables'), true);
            $issue->yformTables = is_array($decoded) ? $decoded : [];
        }

        // Project ID laden
        if ($sql->hasValue('project_id') && $sql->getValue('project_id')) {
            $issue->projectId = (int) $sql->getValue('project_id');
        }

        // Duplicate Of laden
        if ($sql->hasValue('duplicate_of') && $sql->getValue('duplicate_of')) {
            $issue->duplicateOf = (int) $sql->getValue('duplicate_of');
        }

        // Sort Order laden
        if ($sql->hasValue('sort_order')) {
            $issue->sortOrder = (int) $sql->getValue('sort_order');
        }

        // Betroffene Seite (Artikel + Sprache oder freie Adresse)
        if ($sql->hasValue('article_id') && $sql->getValue('article_id')) {
            $issue->articleId = (int) $sql->getValue('article_id');
            $issue->clangId = $sql->hasValue('clang_id') && $sql->getValue('clang_id') ? (int) $sql->getValue('clang_id') : null;
        }
        if ($sql->hasValue('affected_url') && $sql->getValue('affected_url')) {
            $issue->affectedUrl = (string) $sql->getValue('affected_url');
        }
        // Backend-Seite, von der aus das Thema gemeldet wurde
        if ($sql->hasValue('source_url') && $sql->getValue('source_url')) {
            $issue->sourceUrl = (string) $sql->getValue('source_url');
            $issue->sourceTitle = $sql->hasValue('source_title') && $sql->getValue('source_title') ? (string) $sql->getValue('source_title') : null;
        }

        return $issue;
    }

    /**
     * Speichert das Issue.
     */
    public function save(): bool
    {
        $sql = rex_sql::factory();
        $sql->setTable(rex::getTable('issue_tracker_issues'));

        $sql->setValue('title', $this->title);
        $sql->setValue('description', $this->description);
        $sql->setValue('category', $this->category);
        $sql->setValue('status', $this->status);
        $sql->setValue('priority', $this->priority);
        $sql->setValue('assigned_user_id', $this->assignedUserId);
        $sql->setValue('assigned_addon', $this->assignedAddon);
        $sql->setValue('version', $this->version);
        $sql->setValue('due_date', $this->dueDate ? $this->dueDate->format('Y-m-d H:i:s') : null);
        $sql->setValue('is_private', $this->isPrivate ? 1 : 0);
        $sql->setValue('notified', $this->notified ? 1 : 0);
        $sql->setValue('is_draft', $this->isDraft ? 1 : 0);
        $sql->setValue('domain_ids', !empty($this->domainIds) ? json_encode($this->domainIds) : null);
        $sql->setValue('yform_tables', !empty($this->yformTables) ? json_encode($this->yformTables) : null);
        $sql->setValue('project_id', $this->projectId);
        $sql->setValue('duplicate_of', $this->duplicateOf);
        $sql->setValue('sort_order', $this->sortOrder);
        $sql->setValue('article_id', $this->articleId);
        $sql->setValue('clang_id', $this->articleId ? $this->clangId : null);
        $sql->setValue('affected_url', $this->affectedUrl);
        $sql->setValue('source_url', $this->sourceUrl);
        $sql->setValue('source_title', $this->sourceUrl ? $this->sourceTitle : null);
        $sql->setValue('closed_at', $this->closedAt ? $this->closedAt->format('Y-m-d H:i:s') : null);
        $sql->setValue('updated_at', date('Y-m-d H:i:s'));

        if ($this->id > 0) {
            $sql->setWhere(['id' => $this->id]);
            $sql->update();
        } else {
            $sql->setValue('created_by', $this->createdBy);
            $sql->setValue('guest_id', $this->guestId);
            $sql->setValue('created_at', date('Y-m-d H:i:s'));
            $sql->insert();
            $this->id = (int) $sql->getLastId();
        }

        return true;
    }

    /**
     * SQL-Bedingung: Entwürfe sieht in Listen, Zählern und Auswertungen nur, wer sie angelegt hat.
     * Ohne Benutzer (Cronjob, Export ohne Anmeldung) werden Entwürfe ganz ausgeblendet.
     */
    public static function draftCondition(string $alias = 'i', ?int $userId = null): string
    {
        $col = '' === $alias ? '' : $alias . '.';
        $userId ??= PermissionService::getUserId();

        return $userId > 0 ? '(' . $col . 'is_draft = 0 OR ' . $col . 'created_by = ' . $userId . ')' : $col . 'is_draft = 0';
    }

    /**
     * SQL-Bedingung „neu für den Benutzer“: Thema oder Kommentar eines anderen Benutzers nach dem letzten Öffnen
     * (und nach Einführung der Funktion, Einstellung unread_since). Eigene Beiträge machen ein Thema nicht neu.
     */
    public static function unreadCondition(string $alias = 'i', ?int $userId = null): string
    {
        $userId ??= PermissionService::getUserId();
        if ($userId <= 0) {
            return '0 = 1';
        }
        $col = '' === $alias ? '' : $alias . '.';
        $since = rex_sql::factory()->escape((string) (\rex_config::get('issue_tracker', 'unread_since', '') ?: date('Y-m-d H:i:s')));
        $seen = 'GREATEST(' . $since . ', COALESCE((SELECT ur.read_at FROM ' . rex::getTable('issue_tracker_issue_reads') . ' ur WHERE ur.issue_id = ' . $col . 'id AND ur.user_id = ' . $userId . "), '1970-01-01'))";

        return '((' . $col . 'created_by <> ' . $userId . ' AND ' . $col . 'created_at > ' . $seen . ')'
            . ' OR EXISTS (SELECT 1 FROM ' . rex::getTable('issue_tracker_comments') . ' uc WHERE uc.issue_id = ' . $col . 'id AND uc.created_by <> ' . $userId . ' AND uc.created_at > ' . $seen . '))';
    }

    /** Thema für den Benutzer als gelesen markieren (beim Öffnen) */
    public static function markRead(int $issueId, int $userId): void
    {
        if ($issueId <= 0 || $userId <= 0) {
            return;
        }
        rex_sql::factory()->setQuery(
            'INSERT INTO ' . rex::getTable('issue_tracker_issue_reads') . ' (issue_id, user_id, read_at) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE read_at = VALUES(read_at)',
            [$issueId, $userId, date('Y-m-d H:i:s')]
        );
    }

    /** IDs der für den Benutzer neuen Themen unter den übergebenen */
    public static function unreadIds(array $issueIds, ?int $userId = null): array
    {
        $ids = array_values(array_filter(array_map('intval', $issueIds)));
        if ([] === $ids) {
            return [];
        }
        $rows = rex_sql::factory()->getArray('SELECT i.id FROM ' . rex::getTable('issue_tracker_issues') . ' i WHERE i.id IN (' . implode(',', $ids) . ') AND ' . self::unreadCondition('i', $userId));

        return array_map(static fn (array $r): int => (int) $r['id'], $rows);
    }

    /** SQL-Bedingung für das Wissen: Status „Info“ oder Tag „Info“ – mit Tag auch geschlossene Themen */
    public static function knowledgeCondition(string $alias = 'i'): string
    {
        $col = $alias . '.';

        return '(' . $col . "status = 'info' OR EXISTS (SELECT 1 FROM " . rex::getTable('issue_tracker_issue_tags') . ' kit JOIN ' . rex::getTable('issue_tracker_tags') . ' kt ON kt.id = kit.tag_id WHERE kit.issue_id = ' . $col . "id AND LOWER(kt.name) = 'info'))";
    }

    /** Gehört das Thema zum Wissen? (Status „Info“ oder Tag „Info“) */
    public function isKnowledge(): bool
    {
        if ('info' === $this->status) {
            return true;
        }
        foreach (Tag::getByIssue($this->id) as $tag) {
            if ('info' === mb_strtolower($tag->getName())) {
                return true;
            }
        }

        return false;
    }

    /**
     * Löscht das Issue.
     */
    public function delete(): bool
    {
        if (0 === $this->id) {
            return false;
        }

        Announcement::deleteByIssue($this->id);
        // Anhänge (auch die der Kommentare) mit Dateien und Review-Anker mit löschen – sonst blieben Dateien liegen
        foreach (rex_sql::factory()->getArray('SELECT id FROM ' . rex::getTable('issue_tracker_attachments') . ' WHERE issue_id = ?', [$this->id]) as $row) {
            Attachment::get((int) $row['id'])?->delete();
        }
        rex_sql::factory()->setQuery('DELETE FROM ' . rex::getTable('issue_tracker_review_anchors') . ' WHERE issue_id = ?', [$this->id]);
        $sql = rex_sql::factory();
        $sql->setQuery('DELETE FROM ' . rex::getTable('issue_tracker_issues') . ' WHERE id = ?', [$this->id]);

        return true;
    }

    /**
     * Schließt das Issue.
     */
    public function close(): void
    {
        $this->status = 'closed';
        $this->closedAt = new DateTime();

        $sql = rex_sql::factory();
        $sql->setTable(rex::getTable('issue_tracker_issues'));
        $sql->setWhere(['id' => $this->id]);
        $sql->setValue('closed_at', $this->closedAt->format('Y-m-d H:i:s'));
        $sql->update();
    }

    /**
     * Gibt den Ersteller zurück.
     */
    /** ID des Review-Gasts, der den Eintrag verfasst hat (0 = Backend-Benutzer, siehe created_by) */
    public function getGuestId(): int
    {
        return $this->guestId;
    }

    public function setGuestId(int $guestId): void
    {
        $this->guestId = $guestId;
    }

    /** Name des Verfassers: Backend-Benutzer oder Review-Gast („Name (Gast)“) */
    public function getAuthorName(string $fallback = ''): string
    {
        if ($this->guestId > 0) {
            return Review\Participant::displayName($this->guestId, $fallback);
        }
        return UiHelper::userName($this->getCreator(), $fallback);
    }

    public function getCreator(): ?rex_user
    {
        return rex_user::get($this->createdBy);
    }

    /**
     * Gibt den zugewiesenen User zurück.
     */
    public function getAssignedUser(): ?rex_user
    {
        if (null === $this->assignedUserId) {
            return null;
        }
        return rex_user::get($this->assignedUserId);
    }

    /**
     * Gibt die Kommentare zurück.
     */
    public function getComments(): array
    {
        return Comment::getByIssue($this->id);
    }

    /**
     * Gibt die Tags zurück.
     */
    public function getTags(): array
    {
        return Tag::getByIssue($this->id);
    }

    /**
     * Fügt einen Tag hinzu.
     */
    public function addTag(int $tagId): void
    {
        $sql = rex_sql::factory();
        $sql->setTable(rex::getTable('issue_tracker_issue_tags'));
        $sql->setValue('issue_id', $this->id);
        $sql->setValue('tag_id', $tagId);

        try {
            $sql->insert();
        } catch (Exception $e) {
            // Tag bereits vorhanden, ignorieren
        }
    }

    /**
     * Entfernt einen Tag.
     */
    public function removeTag(int $tagId): void
    {
        $sql = rex_sql::factory();
        $sql->setQuery(
            'DELETE FROM ' . rex::getTable('issue_tracker_issue_tags') . ' WHERE issue_id = ? AND tag_id = ?',
            [$this->id, $tagId],
        );
    }

    // Getter und Setter
    public function getId(): int
    {
        return $this->id;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function setTitle(string $title): void
    {
        $this->title = $title;
    }

    public function getDescription(): string
    {
        return $this->description;
    }

    public function setDescription(string $description): void
    {
        $this->description = $description;
    }

    public function getCategory(): string
    {
        return $this->category;
    }

    public function setCategory(string $category): void
    {
        $this->category = $category;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function setStatus(string $status): void
    {
        $oldStatus = $this->status;
        $this->status = $status;

        // Wenn Status auf "closed" gesetzt wird, closedAt setzen
        if ('closed' === $status && 'closed' !== $oldStatus) {
            $this->closedAt = new DateTime();
        }
        // Wenn Status von "closed" auf etwas anderes wechselt, closedAt löschen
        elseif ('closed' !== $status && 'closed' === $oldStatus) {
            $this->closedAt = null;
        }
    }

    public function getPriority(): string
    {
        return $this->priority;
    }

    public function setPriority(string $priority): void
    {
        $this->priority = $priority;
    }

    public function getAssignedUserId(): ?int
    {
        return $this->assignedUserId;
    }

    public function setAssignedUserId(?int $userId): void
    {
        $this->assignedUserId = $userId;
    }

    public function getAssignedAddon(): ?string
    {
        return $this->assignedAddon;
    }

    public function setAssignedAddon(?string $addon): void
    {
        $this->assignedAddon = $addon;
    }

    public function getVersion(): ?string
    {
        return $this->version;
    }

    public function setVersion(?string $version): void
    {
        $this->version = $version;
    }

    public function getIsPrivate(): bool
    {
        return $this->isPrivate;
    }

    public function setIsPrivate(bool $isPrivate): void
    {
        $this->isPrivate = $isPrivate;
    }

    /** Entwurf: nur für Ersteller und Admins sichtbar, keine Benachrichtigungen bis zur Veröffentlichung */
    public function isDraft(): bool
    {
        return $this->isDraft;
    }

    public function setDraft(bool $isDraft): void
    {
        $this->isDraft = $isDraft;
    }

    /**
     * Entwurf veröffentlichen: ab jetzt für alle sichtbar, Anlegedatum = Zeitpunkt der Veröffentlichung.
     * Benachrichtigungen verschickt der Aufrufer (NotificationService::notifyNewIssue), wenn gewünscht.
     */
    public function publish(?int $userId = null): bool
    {
        if (!$this->isDraft || 0 === $this->id) {
            return false;
        }
        $this->isDraft = false;
        $this->createdAt = new DateTime();
        $now = $this->createdAt->format('Y-m-d H:i:s');
        rex_sql::factory()->setQuery(
            'UPDATE ' . rex::getTable('issue_tracker_issues') . ' SET is_draft = 0, created_at = ?, updated_at = ? WHERE id = ?',
            [$now, $now, $this->id],
        );
        HistoryService::add($this->id, $userId ?? PermissionService::getUserId(), 'published');

        return true;
    }

    public function isNotified(): bool
    {
        return $this->notified;
    }

    public function setNotified(bool $notified): void
    {
        $this->notified = $notified;
    }

    public function getCreatedBy(): int
    {
        return $this->createdBy;
    }

    public function setCreatedBy(int $userId): void
    {
        $this->createdBy = $userId;
    }

    public function getCreatedAt(): ?DateTime
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?DateTime
    {
        return $this->updatedAt;
    }

    public function getClosedAt(): ?DateTime
    {
        return $this->closedAt;
    }

    public function getDueDate(): ?DateTime
    {
        return $this->dueDate;
    }

    public function setDueDate(?DateTime $dueDate): void
    {
        $this->dueDate = $dueDate;
    }

    public function isOverdue(): bool
    {
        if (!$this->dueDate || 'closed' === $this->status) {
            return false;
        }
        return $this->dueDate < new DateTime();
    }

    public function getDomainIds(): array
    {
        return $this->domainIds;
    }

    /**
     * @param array<int> $domainIds
     */
    public function setDomainIds(array $domainIds): void
    {
        $this->domainIds = array_map('intval', $domainIds);
    }

    /**
     * @return array<string>
     */
    public function getYformTables(): array
    {
        return $this->yformTables;
    }

    /**
     * @param array<string> $yformTables
     */
    public function setYformTables(array $yformTables): void
    {
        $this->yformTables = $yformTables;
    }

    public function getProjectId(): ?int
    {
        return $this->projectId;
    }

    public function setProjectId(?int $projectId): void
    {
        $this->projectId = $projectId;
    }

    public function getDuplicateOf(): ?int
    {
        return $this->duplicateOf;
    }

    public function setDuplicateOf(?int $duplicateOf): void
    {
        $this->duplicateOf = $duplicateOf;
    }

    public function getSortOrder(): int
    {
        return $this->sortOrder;
    }

    public function setSortOrder(int $sortOrder): void
    {
        $this->sortOrder = $sortOrder;
    }

    /**
     * Betroffene Seite: Artikel-ID aus der Struktur (oder null).
     */
    public function getArticleId(): ?int
    {
        return $this->articleId;
    }

    public function getClangId(): ?int
    {
        return $this->clangId;
    }

    /**
     * Setzt den betroffenen Artikel (null entfernt ihn samt Sprache).
     */
    public function setAffectedArticle(?int $articleId, ?int $clangId = null): void
    {
        $this->articleId = $articleId && $articleId > 0 ? $articleId : null;
        $this->clangId = $this->articleId ? ($clangId && $clangId > 0 ? $clangId : null) : null;
    }

    /**
     * Freie Adresse der betroffenen Seite (z. B. außerhalb von REDAXO).
     */
    public function getAffectedUrl(): ?string
    {
        return $this->affectedUrl;
    }

    public function setAffectedUrl(?string $url): void
    {
        $url = null === $url ? '' : trim($url);
        $this->affectedUrl = '' === $url ? null : mb_substr($url, 0, 500);
    }

    /**
     * Backend-Seite dieser Installation, von der aus das Thema gemeldet wurde (relativ, „index.php?page=…“).
     */
    public function getSourceUrl(): ?string
    {
        return $this->sourceUrl;
    }

    public function getSourceTitle(): ?string
    {
        return $this->sourceTitle;
    }

    /**
     * Setzt die meldende Backend-Seite; nur gültige Backend-Adressen dieser Installation werden übernommen.
     */
    public function setSource(?string $url, ?string $title = null): void
    {
        $url = null === $url ? null : AppShell::normalizeBackendUrl($url);
        $this->sourceUrl = $url;
        $title = null === $title ? '' : trim((string) preg_replace('/\s+/u', ' ', strip_tags($title)));
        // Browser-Titel „Seite · Website · REDAXO CMS“: nur den Seitennamen behalten
        $title = trim(explode(' · ', $title)[0]);
        $this->sourceTitle = null !== $url && '' !== $title ? mb_substr($title, 0, 255) : null;
    }

    /**
     * Gibt den betroffenen Artikel zurück (null, wenn keiner gesetzt ist oder er nicht mehr existiert).
     */
    public function getAffectedArticle(): ?\rex_article
    {
        if (null === $this->articleId || !class_exists(\rex_article::class)) {
            return null;
        }
        $clangId = $this->clangId && \rex_clang::exists($this->clangId) ? $this->clangId : \rex_clang::getStartId();
        return \rex_article::get($this->articleId, $clangId);
    }

    /**
     * Macht eine (relative) Frontend-Adresse absolut (für E-Mails und Exporte).
     */
    public static function toAbsoluteUrl(string $url): string
    {
        if (preg_match('#^https?://#i', $url)) {
            return $url;
        }
        $server = (string) \rex::getServer();
        if (str_starts_with($url, '/')) {
            // Pfad ab Domain-Wurzel: nur Schema + Host (+ Port) der Server-Adresse verwenden
            $parts = parse_url($server);
            if (isset($parts['scheme'], $parts['host'])) {
                return $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '') . $url;
            }
            return rtrim($server, '/') . $url;
        }
        return rtrim($server, '/') . '/' . preg_replace('#^(\.\./|\./)+#', '', $url);
    }

    /**
     * Betroffene Seite als einzeiliger Text (Titel [ID] + absolute Adresse), z. B. für PDF/CSV.
     * Leer, wenn nichts gesetzt ist.
     */
    public function getAffectedPageSummary(): string
    {
        $parts = [];
        if (null !== $this->articleId) {
            $article = $this->getAffectedArticle();
            if ($article) {
                $parts[] = trim((string) $article->getName()) . ' [' . $this->articleId . '] '
                    . self::toAbsoluteUrl((string) rex_getUrl($this->articleId, (int) $article->getClangId()));
            } else {
                $parts[] = \rex_i18n::rawMsg('issue_tracker_affected_missing', $this->articleId);
            }
        }
        if (null !== $this->affectedUrl) {
            $parts[] = self::isValidAffectedUrl($this->affectedUrl) ? self::toAbsoluteUrl($this->affectedUrl) : $this->affectedUrl;
        }
        return implode(' · ', $parts);
    }

    /**
     * Prüft eine frei eingegebene Adresse: http(s)-URL oder Pfad ab „/“.
     */
    public static function isValidAffectedUrl(string $url): bool
    {
        $url = trim($url);
        if ('' === $url) {
            return true;
        }
        if (mb_strlen($url) > 500 || preg_match('/\s/', $url)) {
            return false;
        }
        if (str_starts_with($url, '/') && !str_starts_with($url, '//')) {
            return true;
        }
        return false !== filter_var($url, FILTER_VALIDATE_URL) && (bool) preg_match('#^https?://#i', $url);
    }

    /**
     * Gibt das Issue zurück, von dem dieses Issue ein Duplikat ist.
     */
    public function getDuplicateIssue(): ?self
    {
        if (null === $this->duplicateOf) {
            return null;
        }
        return self::get($this->duplicateOf);
    }

    /**
     * Gibt alle Issues zurück, die Duplikate von diesem Issue sind.
     */
    public function getDuplicates(): array
    {
        $sql = rex_sql::factory();
        $sql->setQuery(
            'SELECT * FROM ' . rex::getTable('issue_tracker_issues') . ' WHERE duplicate_of = ? AND ' . self::draftCondition('') . ' ORDER BY created_at DESC',
            [$this->id],
        );

        $issues = [];
        foreach ($sql as $row) {
            $issues[] = self::fromSql($row);
        }

        return $issues;
    }

    /**
     * Markiert dieses Issue als Duplikat von einem anderen Issue und schließt es.
     *
     * @param int $duplicateOfId ID des Original-Issues
     * @param int|null $userId ID des Benutzers, der die Änderung durchführt
     * @return bool True bei Erfolg, False wenn das Original-Issue nicht existiert
     */
    public function markAsDuplicate(int $duplicateOfId, ?int $userId = null): bool
    {
        // Prüfen ob Original-Issue existiert
        $originalIssue = self::get($duplicateOfId);
        if (null === $originalIssue) {
            return false;
        }

        // Verhindere zirkuläre Referenzen
        if ($duplicateOfId === $this->id) {
            return false;
        }

        // Wenn das Original selbst ein Duplikat ist, verwende dessen Original
        if (null !== $originalIssue->getDuplicateOf()) {
            $duplicateOfId = $originalIssue->getDuplicateOf();
        }

        $oldStatus = $this->status;
        $oldDuplicateOf = $this->duplicateOf;

        // Als Duplikat markieren und schließen
        $this->duplicateOf = $duplicateOfId;
        $this->status = 'closed';
        $this->closedAt = new DateTime();

        if ($this->save()) {
            // History-Eintrag für Status-Änderung
            if (null !== $userId) {
                HistoryService::add(
                    $this->id,
                    $userId,
                    'status_changed',
                    'status',
                    $oldStatus,
                    'closed',
                );

                // History-Eintrag für Duplikat-Markierung
                HistoryService::add(
                    $this->id,
                    $userId,
                    'marked_as_duplicate',
                    'duplicate_of',
                    null !== $oldDuplicateOf ? (string) $oldDuplicateOf : '',
                    (string) $duplicateOfId,
                );
            }

            return true;
        }

        return false;
    }

    /**
     * Entfernt die Duplikat-Markierung von diesem Issue.
     *
     * @param int|null $userId ID des Benutzers, der die Änderung durchführt
     * @return bool True bei Erfolg
     */
    public function unmarkAsDuplicate(?int $userId = null): bool
    {
        $oldDuplicateOf = $this->duplicateOf;

        $this->duplicateOf = null;

        if ($this->save()) {
            // History-Eintrag
            if (null !== $userId && null !== $oldDuplicateOf) {
                HistoryService::add(
                    $this->id,
                    $userId,
                    'unmarked_as_duplicate',
                    'duplicate_of',
                    (string) $oldDuplicateOf,
                    '',
                );
            }

            return true;
        }

        return false;
    }

    /**
     * Gibt das zugehörige Projekt zurück.
     */
    public function getProject(): ?Project
    {
        if (null === $this->projectId) {
            return null;
        }
        return Project::get($this->projectId);
    }

    /**
     * Gibt alle Issues eines Projekts zurück.
     */
    public static function getByProject(int $projectId): array
    {
        $sql = rex_sql::factory();
        $sql->setQuery(
            'SELECT * FROM ' . rex::getTable('issue_tracker_issues') . ' WHERE project_id = ? AND ' . self::draftCondition('') . ' ORDER BY created_at DESC',
            [$projectId],
        );

        $issues = [];
        foreach ($sql as $row) {
            $issues[] = self::fromSql($row);
        }

        return $issues;
    }
}
