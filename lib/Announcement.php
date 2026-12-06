<?php

declare(strict_types=1);

namespace FriendsOfREDAXO\IssueTracker;

use DateTimeImmutable;
use rex;
use rex_addon;
use rex_csrf_token;
use rex_markdown;
use rex_sql;
use rex_url;
use rex_user;

use function count;

/**
 * Hinweis nach dem Login: ein Thema, auf das alle Backend-Benutzer genau einmal aufmerksam gemacht werden.
 *
 * Eingeschaltet wird er von Admins und Issue-Managern am Thema. Benutzer ohne Zugriff auf den Issue Tracker
 * (oder auf das private Thema) sehen Titel und Text, aber keinen Link.
 */
final class Announcement
{
    public int $id = 0;
    public int $issueId = 0;
    public string $title = '';
    public string $text = '';
    public bool $active = false;
    public string $validUntil = '';
    /** @var list<int> Rollen, die den Hinweis sehen (leer: alle Benutzer) */
    public array $roles = [];

    public static function table(): string
    {
        return rex::getTable('issue_tracker_announcements');
    }

    public static function readsTable(): string
    {
        return rex::getTable('issue_tracker_announcement_reads');
    }

    public static function getByIssue(int $issueId): ?self
    {
        return self::fromRow(rex_sql::factory()->getArray('SELECT * FROM ' . self::table() . ' WHERE issue_id = ?', [$issueId])[0] ?? null);
    }

    public static function get(int $id): ?self
    {
        return self::fromRow(rex_sql::factory()->getArray('SELECT * FROM ' . self::table() . ' WHERE id = ?', [$id])[0] ?? null);
    }

    /** Ältester aktiver Hinweis, den der Benutzer noch nicht gesehen hat */
    public static function nextFor(rex_user $user): ?self
    {
        $rows = rex_sql::factory()->getArray(
            'SELECT a.* FROM ' . self::table() . ' a JOIN ' . rex::getTable('issue_tracker_issues') . ' i ON i.id = a.issue_id '
            . 'LEFT JOIN ' . self::readsTable() . ' r ON r.announcement_id = a.id AND r.user_id = ? '
            . 'WHERE a.active = 1 AND i.is_draft = 0 AND r.user_id IS NULL AND (a.valid_until IS NULL OR a.valid_until >= ?) ORDER BY a.id',
            [$user->getId(), date('Y-m-d')],
        );
        foreach ($rows as $row) {
            $announcement = self::fromRow($row);
            if (null !== $announcement && $announcement->isFor($user)) {
                return $announcement;
            }
        }

        return null;
    }

    /** Gilt der Hinweis für diesen Benutzer? Ohne Rollen für alle, sonst für Benutzer mit einer der Rollen. */
    public function isFor(rex_user $user): bool
    {
        if ([] === $this->roles) {
            return true;
        }
        $userRoles = array_map('intval', array_filter(explode(',', (string) $user->getValue('role'))));

        return [] !== array_intersect($this->roles, $userRoles);
    }

    public function save(int $userId): void
    {
        $sql = rex_sql::factory()->setTable(self::table())
            ->setValue('issue_id', $this->issueId)
            ->setValue('title', mb_substr($this->title, 0, 190))
            ->setValue('text', $this->text)
            ->setValue('active', (int) $this->active)
            ->setValue('valid_until', self::date($this->validUntil))
            ->setValue('roles', implode(',', array_unique(array_map('intval', $this->roles))))
            ->setValue('updated_by', $userId)
            ->setDateTimeValue('updated_at', time());
        if ($this->id > 0) {
            $sql->setWhere(['id' => $this->id])->update();

            return;
        }
        $sql->setDateTimeValue('created_at', time())->insert();
        $this->id = (int) $sql->getLastId();
    }

    /** Alle sehen den Hinweis noch einmal */
    public function resetReads(): void
    {
        rex_sql::factory()->setQuery('DELETE FROM ' . self::readsTable() . ' WHERE announcement_id = ?', [$this->id]);
    }

    public function markSeen(int $userId): void
    {
        rex_sql::factory()->setQuery('INSERT IGNORE INTO ' . self::readsTable() . ' (announcement_id, user_id, read_at) VALUES (?, ?, ?)', [$this->id, $userId, date('Y-m-d H:i:s')]);
    }

    /** @return array{int, int} [gesehen, aktive Benutzer] */
    public function progress(): array
    {
        $users = [];
        foreach (rex_sql::factory()->getArray('SELECT id FROM ' . rex::getTable('user') . ' WHERE status = 1') as $row) {
            $user = rex_user::get((int) $row['id']);
            if (null !== $user && $this->isFor($user)) {
                $users[] = (int) $row['id'];
            }
        }
        $seen = array_column(rex_sql::factory()->getArray('SELECT user_id FROM ' . self::readsTable() . ' WHERE announcement_id = ?', [$this->id]), 'user_id');

        return [count(array_intersect(array_map('intval', $users), array_map('intval', $seen))), count($users)];
    }

    public static function deleteByIssue(int $issueId): void
    {
        rex_sql::factory()->setQuery('DELETE r FROM ' . self::readsTable() . ' r JOIN ' . self::table() . ' a ON a.id = r.announcement_id WHERE a.issue_id = ?', [$issueId]);
        rex_sql::factory()->setQuery('DELETE FROM ' . self::table() . ' WHERE issue_id = ?', [$issueId]);
    }

    /** Fenster für die aktuelle Backend-Seite; geöffnet wird es von it-announcement.js */
    public function dialog(): string
    {
        $issue = Issue::get($this->issueId);
        $addon = rex_addon::get('issue_tracker');
        $canOpen = null !== $issue && AppShell::userCanOpen() && PermissionService::canView($issue);
        $url = rex_url::backendPage('issue_tracker/issues/view', ['issue_id' => $this->issueId], false);
        $api = rex_url::backendController(['rex-api-call' => 'issue_tracker_announcement'] + rex_csrf_token::factory('issue_tracker_announcement')->getUrlParams() + ['id' => $this->id], false);
        $title = '' !== $this->title ? $this->title : (string) $issue?->getTitle();
        $text = '' !== trim($this->text) ? '<div class="it-ann-text">' . self::html($this->text) . '</div>' : '';

        return '<dialog class="it-ann" id="it-announcement" aria-labelledby="it-ann-title" data-it-announcement="' . rex_escape($api) . '">'
            . '<div class="it-ann-head"><i class="rex-icon fa-bullhorn" aria-hidden="true"></i><h2 class="it-ann-title" id="it-ann-title">' . rex_escape($title) . '</h2></div>'
            . $text
            . '<div class="it-ann-actions">'
            . ($canOpen ? '<a class="btn btn-save" data-it-ann-open href="' . rex_escape($url) . '">' . $addon->i18n('issue_tracker_announcement_open') . '</a> ' : '')
            . '<button type="button" class="btn btn-default" data-it-ann-close>' . $addon->i18n($canOpen ? 'issue_tracker_announcement_later' : 'issue_tracker_announcement_ok') . '</button>'
            . '</div>'
            . ($canOpen ? '<p class="it-ann-note">' . $addon->i18n('issue_tracker_announcement_note') . '</p>' : '')
            . '</dialog>';
    }

    /** Markdown ohne HTML: Der Text erscheint bei allen Benutzern, auch bei Admins */
    private static function html(string $text): string
    {
        $html = rex_markdown::factory()->parse(str_replace(['&', '<'], ['&amp;', '&lt;'], trim($text)));

        // nur Internetadressen, E-Mail und Backend-Seiten verlinken
        return (string) preg_replace_callback('#<a href="([^"]*)"#', static fn (array $m): string => preg_match('#^(https?://|mailto:|index\.php\?page=)#i', $m[1]) ? $m[0] : '<a', $html);
    }

    private static function date(string $value): ?string
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return false !== $date && $date->format('Y-m-d') === $value ? $value : null;
    }

    /** @param array<string, mixed>|null $row */
    private static function fromRow(?array $row): ?self
    {
        if (null === $row) {
            return null;
        }
        $a = new self();
        $a->id = (int) $row['id'];
        $a->issueId = (int) $row['issue_id'];
        $a->title = (string) $row['title'];
        $a->text = (string) $row['text'];
        $a->active = 1 === (int) $row['active'];
        $a->validUntil = (string) $row['valid_until'];
        $a->roles = array_values(array_filter(array_map('intval', explode(',', (string) ($row['roles'] ?? '')))));

        return $a;
    }
}
