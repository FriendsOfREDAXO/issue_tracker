<?php

/**
 * Notification Service für E-Mail-Benachrichtigungen.
 *
 * @package issue_tracker
 */

namespace FriendsOfREDAXO\IssueTracker;

use Exception;
use rex;
use rex_i18n;
use rex_logger;
use rex_mailer;
use rex_markdown;
use rex_sql;
use rex_url;
use rex_user;

use function in_array;
use function sprintf;

class NotificationService
{
    /**
     * Sendet E-Mail-Benachrichtigung für ein neues Issue.
     *
     * Nur der zugewiesene User wird benachrichtigt (nicht alle User).
     */
    public static function notifyNewIssue(Issue $issue): void
    {
        if ($issue->isDraft()) {
            return; // Entwurf: keine Benachrichtigungen
        }

        if (!self::isEmailEnabled()) {
            return;
        }

        // Bei gemeinsamer Zuständigkeit alle berechtigten User benachrichtigen
        $assignedUserId = $issue->getAssignedUserId();
        if (!$assignedUserId) {
            $users = self::getAllIssueTrackerUsers(true);
            $creator = $issue->getCreator();

            foreach ($users as $user) {
                $userId = (int) $user->getId();
                if ($userId === $issue->getCreatedBy()) {
                    continue;
                }

                if (!self::hasNotificationEnabled($userId, 'email_on_new')) {
                    continue;
                }

                self::sendMail(
                    $user->getValue('email'),
                    self::subject($user, 'issue_tracker_email_new_issue_subject', $issue->getTitle()),
                    self::getNewIssueTemplate($issue, $creator, $user),
                );
            }

            return;
        }

        // Sonst nur den konkret zugewiesenen User benachrichtigen
        if ($assignedUserId === $issue->getCreatedBy()) {
            return;
        }

        $assignedUser = rex_user::get($assignedUserId);
        if (!$assignedUser || !$assignedUser->getValue('email')) {
            return;
        }

        // Prüfe ob der zugewiesene User Benachrichtigungen für neue Issues aktiviert hat
        if (!self::hasNotificationEnabled($assignedUserId, 'email_on_new')) {
            return;
        }

        $creator = $issue->getCreator();
        self::sendMail(
            $assignedUser->getValue('email'),
            self::subject($assignedUser, 'issue_tracker_email_new_issue_subject', $issue->getTitle()),
            self::getNewIssueTemplate($issue, $creator, $assignedUser),
        );
    }

    /**
     * Sendet E-Mail-Benachrichtigungen für einen neuen Kommentar.
     *
     * Nur beteiligte User (Ersteller, Zugewiesener, Kommentierer, Watcher) werden benachrichtigt.
     */
    public static function notifyNewComment(Comment $comment, Issue $issue): void
    {
        if ($issue->isDraft()) {
            return; // Entwurf: keine Benachrichtigungen
        }

        if (!self::isEmailEnabled()) {
            return;
        }

        $users = self::getInvolvedUsers($issue, 'email_on_comment', $comment->getCreatedBy());
        $creator = $comment->getCreator();

        foreach ($users as $user) {
            self::sendMail(
                $user->getValue('email'),
                self::subject($user, 'issue_tracker_email_new_comment_subject', $issue->getId(), $issue->getTitle()),
                self::getNewCommentTemplate($comment, $issue, $creator, $user),
            );
        }

        // Review-Gäste der Anmerkung (eigene Mails mit persönlichem Link)
        Review\Mailer::commentAdded($comment, $issue);
    }

    /**
     * Sendet E-Mail-Benachrichtigungen für Status-Änderung.
     *
     * Nur beteiligte User werden benachrichtigt. Der User, der den Status geändert hat, wird ausgeschlossen.
     *
     * @param int|null $changedBy User-ID des Ändernden (wird von Benachrichtigung ausgeschlossen)
     */
    public static function notifyStatusChange(Issue $issue, string $oldStatus, string $newStatus, ?int $changedBy = null): void
    {
        if ($issue->isDraft()) {
            return; // Entwurf: keine Benachrichtigungen
        }

        if (!self::isEmailEnabled()) {
            return;
        }

        $users = self::getInvolvedUsers($issue, 'email_on_status_change', $changedBy);

        foreach ($users as $user) {
            self::sendMail(
                $user->getValue('email'),
                self::subject($user, 'issue_tracker_email_status_change_subject', $issue->getId(), $issue->getTitle()),
                self::getStatusChangeTemplate($issue, $oldStatus, $newStatus, $user, $changedBy),
            );
        }

        Review\Mailer::statusChanged($issue, $newStatus);
    }

    /**
     * Sendet E-Mail-Benachrichtigungen für Zuweisung.
     */
    public static function notifyAssignment(Issue $issue, rex_user $assignedUser): void
    {
        if ($issue->isDraft()) {
            return; // Entwurf: keine Benachrichtigungen
        }

        if (!self::isEmailEnabled()) {
            return;
        }

        $sql = rex_sql::factory();
        $sql->setQuery('
            SELECT * FROM ' . rex::getTable('issue_tracker_notifications') . '
            WHERE user_id = ? AND email_on_assignment = 1
        ', [$assignedUser->getId()]);

        if ($sql->getRows() > 0) {
            self::sendMail(
                $assignedUser->getValue('email'),
                self::subject($assignedUser, 'issue_tracker_email_assignment_subject', $issue->getId(), $issue->getTitle()),
                self::getAssignmentTemplate($issue, $assignedUser),
            );
        }
    }

    /**
     * Sendet eine kombinierte E-Mail für Kommentar + Schließen eines Issues (GitHub-Stil).
     *
     * Statt zwei separater E-Mails (Kommentar + Status-Änderung) wird nur eine E-Mail gesendet.
     */
    public static function notifyCommentWithClose(Comment $comment, Issue $issue, string $oldStatus): void
    {
        self::notifyCommentWithStatus($comment, $issue, $oldStatus);
    }

    /**
     * Eine E-Mail für Antwort + Statuswechsel (statt zwei getrennter Mails).
     * Beim Schließen lautet der Text „kommentiert und geschlossen“, sonst „kommentiert und den Status geändert“.
     */
    public static function notifyCommentWithStatus(Comment $comment, Issue $issue, string $oldStatus): void
    {
        if ($issue->isDraft()) {
            return; // Entwurf: keine Benachrichtigungen
        }

        if (!self::isEmailEnabled()) {
            return;
        }

        // Alle beteiligten User mit comment-Berechtigung holen (Status-Änderung ist im gleichen Schritt)
        $usersFromComment = self::getInvolvedUsers($issue, 'email_on_comment', $comment->getCreatedBy());
        $usersFromStatus = self::getInvolvedUsers($issue, 'email_on_status_change', $comment->getCreatedBy());

        // Vereinigung beider Listen (ohne Doppelungen)
        $userMap = [];
        foreach ($usersFromComment as $u) {
            $userMap[$u->getId()] = $u;
        }
        foreach ($usersFromStatus as $u) {
            $userMap[$u->getId()] = $u;
        }

        $creator = $comment->getCreator();
        $token = self::createEmailToken($issue->getId());
        $url = rex::getServer() . 'index.php?rex-api-call=issue_tracker_link&token=' . $token;

        foreach ($userMap as $user) {
            $closed = 'closed' === $issue->getStatus();
            $body = MailSite::plain(self::text(
                $user,
                $closed ? 'closed' : 'status_comment',
                UiHelper::userName($user),
                $creator ? UiHelper::userName($creator) : self::text($user, 'unknown'),
                $issue->getId(),
                $issue->getTitle(),
                $comment->getComment(),
                self::statusLabel($user, $oldStatus, false),
                self::statusLabel($user, $issue->getStatus(), false),
                self::buildAffectedPageText($issue, $user),
                $url,
            ));

            self::sendMail(
                $user->getValue('email'),
                self::subject($user, $closed ? 'issue_tracker_email_closed_comment_subject' : 'issue_tracker_email_status_comment_subject', $issue->getId(), $issue->getTitle()),
                $body,
            );
        }
    }

    /**
     * Sendet eine E-Mail-Benachrichtigung wenn ein User per @mention erwähnt wird.
     */
    public static function notifyMentioned(Issue $issue, rex_user $mentionedUser, rex_user $mentioner, ?int $commentId = null): void
    {
        if ($issue->isDraft()) {
            return; // Entwurf: keine Benachrichtigungen
        }

        if (!self::isEmailEnabled()) {
            return;
        }

        if (!$mentionedUser->getValue('email') || (int) $mentionedUser->getValue('status') !== 1) {
            return;
        }

        // Nicht sich selbst benachrichtigen
        if ($mentionedUser->getId() === $mentioner->getId()) {
            return;
        }

        if (!self::hasNotificationEnabled($mentionedUser->getId(), 'email_on_mention')) {
            return;
        }

        $token = self::createEmailToken($issue->getId());
        $url = rex::getServer() . 'index.php?rex-api-call=issue_tracker_link&token=' . $token;

        $context = self::text($mentionedUser, $commentId !== null ? 'mention_comment' : 'mention_description');

        $body = MailSite::plain(self::text(
            $mentionedUser,
            'mention',
            UiHelper::userName($mentionedUser),
            UiHelper::userName($mentioner),
            $context,
            $issue->getId(),
            $issue->getTitle(),
            self::buildAffectedPageText($issue, $mentionedUser),
            $url,
        ));

        self::sendMail(
            $mentionedUser->getValue('email'),
            self::subject($mentionedUser, 'issue_tracker_email_mention_subject', UiHelper::userName($mentioner), $issue->getId()),
            $body,
        );
    }

    /**
     * Sendet E-Mail-Benachrichtigung wenn Issue als Duplikat markiert wurde.
     */
    public static function sendDuplicateMarked(Issue $duplicate, Issue $original): void
    {
        if ($duplicate->isDraft() || $original->isDraft()) {
            return; // Entwurf: keine Benachrichtigungen
        }

        if (!self::isEmailEnabled()) {
            return;
        }

        // Benachrichtige Ersteller des Duplikats
        $duplicateCreator = $duplicate->getCreator();
        if ($duplicateCreator && $duplicateCreator->getValue('email')) {
            $subject = self::subject($duplicateCreator, 'issue_tracker_email_duplicate_marked_subject', $duplicate->getId());
            $message = MailSite::plain(self::text(
                $duplicateCreator,
                'duplicate_marked',
                UiHelper::userName($duplicateCreator),
                $duplicate->getId(),
                $duplicate->getTitle(),
                $original->getId(),
                $original->getTitle(),
                MailSite::backendUrl('issue_tracker/issues/view', ['issue_id' => $original->getId()]),
            ));

            self::sendMail($duplicateCreator->getValue('email'), $subject, $message);
        }

        // Benachrichtige Ersteller des Originals
        $originalCreator = $original->getCreator();
        if ($originalCreator && $originalCreator->getValue('email') && $originalCreator->getId() !== $duplicateCreator?->getId()) {
            $subject = self::subject($originalCreator, 'issue_tracker_email_duplicate_found_subject', $original->getId());
            $message = MailSite::plain(self::text(
                $originalCreator,
                'duplicate_found',
                UiHelper::userName($originalCreator),
                $duplicate->getId(),
                $duplicate->getTitle(),
                $original->getId(),
                $original->getTitle(),
                MailSite::backendUrl('issue_tracker/issues/view', ['issue_id' => $original->getId()]),
            ));

            self::sendMail($originalCreator->getValue('email'), $subject, $message);
        }
    }

    /**
     * Sendet Broadcast-Nachricht an User.
     *
     * @param string $subject Betreff der Nachricht
     * @param string $message Nachrichtentext
     * @param string $method Versandart: 'message' (Nachrichtensystem), 'email' (nur E-Mail), 'both' (beides)
     * @param string $recipients Empfänger: 'issue_tracker' (nur berechtigte User) oder 'all' (alle REDAXO User)
     * @return int Anzahl der gesendeten Nachrichten
     */
    public static function sendBroadcast(string $subject, string $message, string $method = 'message', string $recipients = 'issue_tracker'): int
    {
        // Bei E-Mail-Versand nur User mit E-Mail holen
        $requireEmail = ('email' === $method || 'both' === $method);

        // User holen je nach Empfängergruppe
        if ('all' === $recipients) {
            $users = self::getAllRedaxoUsers($requireEmail);
            // Bei "alle User" nur E-Mail erlauben (Sicherheit)
            $method = 'email';
        } else {
            $users = self::getAllIssueTrackerUsers($requireEmail);
        }

        $count = 0;
        $currentUserId = rex::getUser()->getId();

        foreach ($users as $user) {
            // Absender nicht benachrichtigen
            if ($user->getId() === $currentUserId) {
                continue;
            }

            $sent = false;

            // Nachricht über das interne Nachrichtensystem senden
            if ('message' === $method || 'both' === $method) {
                $msg = new Message();
                $msg->setSenderId($currentUserId);
                $msg->setRecipientId($user->getId());
                $msg->setSubject($subject);
                $msg->setMessage($message);
                if ($msg->save()) {
                    $sent = true;
                }
            }

            // E-Mail senden
            if ('email' === $method || 'both' === $method) {
                $email = $user->getValue('email');
                if ($email && self::sendMail($email, $subject, preg_match('#<(p|br|div|h[1-6]|ul|ol|table|a)\b#i', $message) ? $message : MailSite::plain($message))) {
                    $sent = true;
                }
            }

            if ($sent) {
                ++$count;
            }
        }

        return $count;
    }

    /**
     * Prüft ob E-Mail-Benachrichtigungen aktiviert sind.
     */
    private static function isEmailEnabled(): bool
    {
        $sql = rex_sql::factory();
        $sql->setQuery('
            SELECT setting_value FROM ' . rex::getTable('issue_tracker_settings') . '
            WHERE setting_key = "email_enabled"
        ');

        return $sql->getRows() > 0 && '1' === $sql->getValue('setting_value');
    }

    /**
     * Gibt alle an einem Issue beteiligten User zurück, die eine bestimmte Benachrichtigung aktiviert haben.
     *
     * Beteiligte User = Ersteller + Zugewiesener + alle Kommentierer + Watcher.
     *
     * @param Issue $issue Das Issue
     * @param string $notificationType Art der Benachrichtigung (z.B. 'email_on_comment')
     * @param int|null $excludeUserId User-ID die ausgeschlossen werden soll (z.B. der Agierende)
     * @return rex_user[]
     */
    private static function getInvolvedUsers(Issue $issue, string $notificationType, ?int $excludeUserId = null): array
    {
        $involvedUserIds = [];

        // 1. Ersteller
        if ($issue->getCreatedBy()) {
            $involvedUserIds[] = $issue->getCreatedBy();
        }

        // 2. Zugewiesener User
        if ($issue->getAssignedUserId()) {
            $involvedUserIds[] = $issue->getAssignedUserId();
        }

        // 3. Alle Kommentierer
        $sql = rex_sql::factory();
        $sql->setQuery(
            'SELECT DISTINCT created_by FROM ' . rex::getTable('issue_tracker_comments') . ' WHERE issue_id = ?',
            [$issue->getId()],
        );
        foreach ($sql as $row) {
            $involvedUserIds[] = (int) $row->getValue('created_by');
        }

        // 4. Alle Watcher
        $sql = rex_sql::factory();
        $sql->setQuery(
            'SELECT user_id FROM ' . rex::getTable('issue_tracker_watchers') . ' WHERE issue_id = ?',
            [$issue->getId()],
        );
        foreach ($sql as $row) {
            $involvedUserIds[] = (int) $row->getValue('user_id');
        }

        // Deduplizieren
        $involvedUserIds = array_unique($involvedUserIds);

        // Agierenden User ausschließen
        if ($excludeUserId !== null) {
            $involvedUserIds = array_filter($involvedUserIds, static fn (int $id): bool => $id !== $excludeUserId);
        }

        // Nach Benachrichtigungspräferenz filtern
        $users = [];
        foreach ($involvedUserIds as $userId) {
            $user = rex_user::get($userId);
            if (!$user || !$user->getValue('email') || (int) $user->getValue('status') !== 1) {
                continue;
            }

            if (!self::hasNotificationEnabled($userId, $notificationType)) {
                continue;
            }

            $users[] = $user;
        }

        return $users;
    }

    /**
     * Prüft ob ein User eine bestimmte Benachrichtigung aktiviert hat.
     *
     * Wenn kein Eintrag in der Notifications-Tabelle existiert, wird standardmäßig true (aktiviert) angenommen.
     */
    private static function hasNotificationEnabled(int $userId, string $notificationType): bool
    {
        $allowedTypes = ['email_on_new', 'email_on_comment', 'email_on_status_change', 'email_on_assignment', 'email_on_message', 'email_on_mention'];
        if (!in_array($notificationType, $allowedTypes, true)) {
            return false;
        }

        $sql = rex_sql::factory();
        $sql->setQuery(
            'SELECT ' . $notificationType . ' AS enabled FROM ' . rex::getTable('issue_tracker_notifications') . ' WHERE user_id = ?',
            [$userId],
        );

        // Kein Eintrag = Standard: aktiviert
        if ($sql->getRows() === 0) {
            return true;
        }

        return (int) $sql->getValue('enabled') === 1;
    }

    // =========================================================================
    // Watcher-Methoden
    // =========================================================================

    /**
     * Fügt einen User als Watcher zu einem Issue hinzu.
     *
     * @return bool true wenn erfolgreich hinzugefügt, false wenn bereits vorhanden
     */
    public static function addWatcher(int $issueId, int $userId, ?int $addedBy = null): bool
    {
        if (self::isWatching($issueId, $userId)) {
            return false;
        }

        $sql = rex_sql::factory();
        $sql->setTable(rex::getTable('issue_tracker_watchers'));
        $sql->setValue('issue_id', $issueId);
        $sql->setValue('user_id', $userId);
        $sql->setValue('added_by', $addedBy);
        $sql->setValue('created_at', date('Y-m-d H:i:s'));
        $sql->insert();

        return true;
    }

    /**
     * Entfernt einen User als Watcher von einem Issue.
     */
    public static function removeWatcher(int $issueId, int $userId): bool
    {
        $sql = rex_sql::factory();
        $sql->setQuery(
            'DELETE FROM ' . rex::getTable('issue_tracker_watchers') . ' WHERE issue_id = ? AND user_id = ?',
            [$issueId, $userId],
        );

        return true;
    }

    /**
     * Prüft ob ein User ein Issue beobachtet.
     */
    public static function isWatching(int $issueId, int $userId): bool
    {
        $sql = rex_sql::factory();
        $sql->setQuery(
            'SELECT id FROM ' . rex::getTable('issue_tracker_watchers') . ' WHERE issue_id = ? AND user_id = ?',
            [$issueId, $userId],
        );

        return $sql->getRows() > 0;
    }

    /**
     * Gibt alle Watcher-User-IDs für ein Issue zurück.
     *
     * @return int[]
     */
    public static function getWatchers(int $issueId): array
    {
        $sql = rex_sql::factory();
        $sql->setQuery(
            'SELECT user_id FROM ' . rex::getTable('issue_tracker_watchers') . ' WHERE issue_id = ?',
            [$issueId],
        );

        $watchers = [];
        foreach ($sql as $row) {
            $watchers[] = (int) $row->getValue('user_id');
        }

        return $watchers;
    }

    /**
     * Gibt die Anzahl der Watcher für ein Issue zurück.
     */
    public static function getWatcherCount(int $issueId): int
    {
        $sql = rex_sql::factory();
        $sql->setQuery(
            'SELECT COUNT(*) AS cnt FROM ' . rex::getTable('issue_tracker_watchers') . ' WHERE issue_id = ?',
            [$issueId],
        );

        return (int) $sql->getValue('cnt');
    }

    /**
     * Gibt alle Issues zurück, die ein User beobachtet.
     *
     * @return Issue[]
     */
    public static function getWatchedIssues(int $userId): array
    {
        $sql = rex_sql::factory();
        $sql->setQuery(
            'SELECT w.issue_id FROM ' . rex::getTable('issue_tracker_watchers') . ' w
             JOIN ' . rex::getTable('issue_tracker_issues') . ' i ON w.issue_id = i.id
             WHERE w.user_id = ? AND ' . Issue::draftCondition('i', $userId) . '
             ORDER BY i.status != "closed", i.updated_at DESC',
            [$userId],
        );

        $issues = [];
        foreach ($sql as $row) {
            $issue = Issue::get((int) $row->getValue('issue_id'));
            if ($issue) {
                $issues[] = $issue;
            }
        }

        return $issues;
    }

    /**
     * Sendet Benachrichtigungen an neu hinzugefügte Watcher (Einladung).
     *
     * Jeder hinzugefügte User bekommt genau eine Benachrichtigung.
     *
     * @param Issue $issue Das betroffene Issue
     * @param int[] $userIds Die hinzugefügten User-IDs
     * @param int $addedBy User-ID des Einladenden
     */
    public static function notifyWatchersAdded(Issue $issue, array $userIds, int $addedBy): void
    {
        if ($issue->isDraft()) {
            return; // Entwurf: keine Benachrichtigungen
        }

        if (!self::isEmailEnabled()) {
            return;
        }

        $addedByUser = rex_user::get($addedBy);
        $addedByName = $addedByUser ? UiHelper::userName($addedByUser) : 'Unbekannt';

        foreach ($userIds as $userId) {
            $user = rex_user::get($userId);
            if (!$user || !$user->getValue('email') || $userId === $addedBy) {
                continue;
            }

            if (!self::hasNotificationEnabled($userId, 'email_on_new')) {
                continue;
            }

            $issueUrl = MailSite::backendUrl('issue_tracker/issues/view', ['issue_id' => $issue->getId()]);

            $body = MailSite::plain(self::text(
                $user,
                'watcher',
                UiHelper::userName($user),
                $addedByName,
                $issue->getId(),
                $issue->getTitle(),
                $issueUrl,
            ));

            self::sendMail(
                $user->getValue('email'),
                self::subject($user, 'issue_tracker_email_watcher_subject', $issue->getId(), $issue->getTitle()),
                $body,
            );
        }
    }

    /**
     * Gibt alle User zurück, die eine bestimmte Benachrichtigung aktiviert haben.
     *
     * Berechtigungen werden über rex_user::hasPerm() geprüft, da die role-Spalte
     * nur Rollen-IDs enthält, nicht die Permission-Strings selbst.
     *
     * @deprecated Wird durch getInvolvedUsers() ersetzt. Nur noch für Broadcast verwendet.
     */
    private static function getUsersForNotification(string $notificationType): array
    {
        $allowedTypes = ['email_on_new', 'email_on_comment', 'email_on_status_change', 'email_on_assignment', 'email_on_message', 'email_on_mention'];
        if (!in_array($notificationType, $allowedTypes, true)) {
            return [];
        }

        $sql = rex_sql::factory();
        $sql->setQuery('
            SELECT u.id, n.' . $notificationType . ' AS notification_enabled, n.id AS notification_id
            FROM ' . rex::getTable('user') . ' u
            LEFT JOIN ' . rex::getTable('issue_tracker_notifications') . ' n ON u.id = n.user_id
            WHERE u.status = 1
        ');

        $users = [];
        foreach ($sql as $row) {
            $user = rex_user::get((int) $row->getValue('id'));
            if (!$user || !$user->getValue('email')) {
                continue;
            }

            // Berechtigung prüfen: Admin oder issue_tracker Berechtigung
            if (!$user->isAdmin() && !$user->hasPerm('issue_tracker[]') && !$user->hasPerm('issue_tracker[issuer]') && !$user->hasPerm('issue_tracker[issue_manager]')) {
                continue;
            }

            // Benachrichtigung aktiv? (NULL = kein Eintrag = Standard: aktiviert)
            $notificationId = $row->getValue('notification_id');
            $notificationEnabled = $row->getValue('notification_enabled');
            if ($notificationId !== null && (int) $notificationEnabled !== 1) {
                continue;
            }

            $users[] = $user;
        }

        return $users;
    }

    /**
     * Gibt alle berechtigten Issue-Tracker User zurück.
     *
     * @param bool $requireEmail Wenn true, werden nur User mit E-Mail zurückgegeben
     */
    private static function getAllIssueTrackerUsers(bool $requireEmail = false): array
    {
        // Alle aktiven User laden
        $sql = rex_sql::factory();
        $sql->setQuery('SELECT id FROM ' . rex::getTable('user') . ' WHERE status = 1');

        $users = [];
        foreach ($sql as $row) {
            $user = rex_user::get((int) $row->getValue('id'));
            if ($user) {
                // Prüfen ob User Issue-Tracker Berechtigung hat
                if (!$user->isAdmin() && !$user->hasPerm('issue_tracker[]') && !$user->hasPerm('issue_tracker[issuer]') && !$user->hasPerm('issue_tracker[issue_manager]')) {
                    continue;
                }

                // Wenn E-Mail erforderlich, nur User mit E-Mail hinzufügen
                if ($requireEmail && !$user->getValue('email')) {
                    continue;
                }
                $users[] = $user;
            }
        }

        return $users;
    }

    /**
     * Gibt alle aktiven REDAXO User zurück (unabhängig von Berechtigungen).
     *
     * @param bool $requireEmail Wenn true, werden nur User mit E-Mail zurückgegeben
     */
    private static function getAllRedaxoUsers(bool $requireEmail = true): array
    {
        $sql = rex_sql::factory();
        $sql->setQuery('SELECT id FROM ' . rex::getTable('user') . ' WHERE status = 1');

        $users = [];
        foreach ($sql as $row) {
            $user = rex_user::get((int) $row->getValue('id'));
            if ($user) {
                // Wenn E-Mail erforderlich, nur User mit E-Mail hinzufügen
                if ($requireEmail && !$user->getValue('email')) {
                    continue;
                }
                $users[] = $user;
            }
        }

        return $users;
    }

    /**
     * Erstellt einen Token für Deep Links zu Issues in E-Mails.
     */
    private static function createEmailToken(int $issueId): string
    {
        $token = bin2hex(random_bytes(32));

        $sql = rex_sql::factory();
        $sql->setTable(rex::getTable('issue_tracker_email_tokens'));
        $sql->setValue('token', $token);
        $sql->setValue('issue_id', $issueId);
        $sql->setValue('used', 0);
        $sql->setValue('created_at', date('Y-m-d H:i:s'));
        $sql->setValue('expires_at', date('Y-m-d H:i:s', strtotime('+30 days')));
        $sql->insert();

        return $token;
    }

    /**
     * Erstellt einen Token für Deep Links zu Nachrichten in E-Mails.
     */
    public static function createMessageEmailToken(int $messageId): string
    {
        $token = bin2hex(random_bytes(32));

        $sql = rex_sql::factory();
        $sql->setTable(rex::getTable('issue_tracker_email_tokens'));
        $sql->setValue('token', $token);
        $sql->setValue('message_id', $messageId);
        $sql->setValue('used', 0);
        $sql->setValue('created_at', date('Y-m-d H:i:s'));
        $sql->setValue('expires_at', date('Y-m-d H:i:s', strtotime('+30 days')));
        $sql->insert();

        return $token;
    }

    /**
     * Sendet eine E-Mail.
     */
    public static function sendMail(string $to, string $subject, string $body): bool
    {
        try {
            $mail = new rex_mailer();

            $fromName = MailSite::fromName();
            $fromName = '' !== $fromName ? $fromName : $mail->FromName;

            $sql = rex_sql::factory();
            // Absender-E-Mail aus Addon-Einstellungen laden, Fallback auf PHPMailer-Config
            $sql->setQuery('
                SELECT setting_value FROM ' . rex::getTable('issue_tracker_settings') . '
                WHERE setting_key = "email_from_address"
            ');
            $fromAddress = $sql->getRows() > 0 && $sql->getValue('setting_value') !== '' ? $sql->getValue('setting_value') : $mail->From;

            $mail->setFrom($fromAddress, $fromName);
            $mail->addAddress($to);
            $mail->Subject = MailSite::subject($subject);
            $mail->isHTML(true);

            // Website-Kopf: in das HTML-Gerüst einsetzen oder eigenen Vorlagen voranstellen
            $body = MailSite::wrap($body, $subject);

            $mail->Body = $body;
            $mail->AltBody = MailSite::text($body);

            $result = $mail->send();

            if (!$result) {
                rex_logger::factory()->log('info', 'Issue Tracker: E-Mail konnte nicht an ' . $to . ' gesendet werden: ' . $mail->ErrorInfo);
            }

            return $result;
        } catch (Exception $e) {
            rex_logger::logException($e);
            return false;
        }
    }

    /**
     * Template für neue Issues.
     */
    private static function getNewIssueTemplate(Issue $issue, ?rex_user $creator, rex_user $recipient): string
    {
        $creatorName = $issue->getAuthorName('Unbekannt');
        $token = self::createEmailToken($issue->getId());
        $url = rex::getServer() . 'index.php?rex-api-call=issue_tracker_link&token=' . $token;

        $template = self::getTemplate('new_issue', $recipient);

        return self::replaceTemplatePlaceholders($template, [
            'recipient_name' => UiHelper::userName($recipient),
            'issue_id' => $issue->getId(),
            'issue_title' => $issue->getTitle(),
            'issue_category' => $issue->getCategory(),
            'issue_priority' => $issue->getPriority(),
            'issue_description' => $issue->getDescription(),
            'creator_name' => $creatorName,
            'issue_url' => $url,
            'affected_page' => self::buildAffectedPageHtml($issue, $recipient),
        ]);
    }

    /**
     * Template für neue Kommentare.
     */
    private static function getNewCommentTemplate(Comment $comment, Issue $issue, ?rex_user $creator, rex_user $recipient): string
    {
        $creatorName = $comment->getAuthorName('Unbekannt');
        $token = self::createEmailToken($issue->getId());
        $url = rex::getServer() . 'index.php?rex-api-call=issue_tracker_link&token=' . $token;

        $template = self::getTemplate('new_comment', $recipient);

        return self::replaceTemplatePlaceholders($template, [
            'recipient_name' => UiHelper::userName($recipient),
            'issue_id' => $issue->getId(),
            'issue_title' => $issue->getTitle(),
            'creator_name' => $creatorName,
            'comment_text' => $comment->getComment(),
            'issue_url' => $url,
            'affected_page' => self::buildAffectedPageHtml($issue, $recipient),
        ]);
    }

    /**
     * Template für Status-Änderungen.
     */
    private static function getStatusChangeTemplate(Issue $issue, string $oldStatus, string $newStatus, rex_user $recipient, ?int $changedBy = null): string
    {
        $token = self::createEmailToken($issue->getId());
        $url = rex::getServer() . 'index.php?rex-api-call=issue_tracker_link&token=' . $token;

        $template = self::getTemplate('status_change', $recipient);

        return self::replaceTemplatePlaceholders($template, [
            'recipient_name' => UiHelper::userName($recipient),
            'issue_id' => $issue->getId(),
            'issue_title' => $issue->getTitle(),
            'old_status' => self::statusLabel($recipient, $oldStatus),
            'new_status' => self::statusLabel($recipient, $newStatus),
            'changed_by' => self::userName($recipient, $changedBy),
            'issue_url' => $url,
            'affected_page' => self::buildAffectedPageHtml($issue, $recipient),
        ]);
    }

    /**
     * Status-Bezeichnung in der Sprache des Empfängers (z. B. „Erledigt“ statt „closed“).
     */
    private static function statusLabel(rex_user $recipient, string $status, bool $html = true): string
    {
        $locale = 'en' === self::getRecipientLang($recipient) ? 'en_gb' : 'de_de';
        $label = rex_i18n::hasMsg('issue_tracker_status_' . $status)
            ? rex_i18n::rawMsgInLocale('issue_tracker_status_' . $status, $locale)
            : $status;

        return $html ? rex_escape($label) : $label;
    }

    /**
     * Name des Benutzers, der eine Änderung ausgelöst hat (Name, sonst Login; ohne Benutzer: „Unbekannt“), HTML-escaped.
     */
    private static function userName(rex_user $recipient, ?int $userId): string
    {
        return rex_escape(UiHelper::userName(null !== $userId ? rex_user::get($userId) : null, self::text($recipient, 'unknown')));
    }

    /**
     * Template für Zuweisungen.
     */
    private static function getAssignmentTemplate(Issue $issue, rex_user $assignedUser): string
    {
        $token = self::createEmailToken($issue->getId());
        $url = rex::getServer() . 'index.php?rex-api-call=issue_tracker_link&token=' . $token;

        $template = self::getTemplate('assignment', $assignedUser);

        return self::replaceTemplatePlaceholders($template, [
            'recipient_name' => UiHelper::userName($assignedUser),
            'issue_id' => $issue->getId(),
            'issue_title' => $issue->getTitle(),
            'issue_category' => $issue->getCategory(),
            'issue_priority' => $issue->getPriority(),
            'issue_description' => $issue->getDescription(),
            'issue_url' => $url,
            'affected_page' => self::buildAffectedPageHtml($issue, $assignedUser),
        ]);
    }

    /**
     * Lädt ein E-Mail-Template aus der Datenbank.
     */
    private static function getTemplate(string $templateName, rex_user $user): string
    {
        // User-Sprache ermitteln
        $lang = 'de'; // Default
        if ($user->getValue('language')) {
            $userLang = $user->getValue('language');
            if (in_array($userLang, ['de_de', 'de'])) {
                $lang = 'de';
            } elseif (in_array($userLang, ['en_gb', 'en'])) {
                $lang = 'en';
            }
        }

        $sql = rex_sql::factory();
        $sql->setQuery('
            SELECT setting_value FROM ' . rex::getTable('issue_tracker_settings') . '
            WHERE setting_key = ?
        ', ['email_template_' . $templateName . '_' . $lang]);

        if ($sql->getRows() > 0) {
            return $sql->getValue('setting_value');
        }

        // Fallback auf deutsche Version
        $sql->setQuery('
            SELECT setting_value FROM ' . rex::getTable('issue_tracker_settings') . '
            WHERE setting_key = ?
        ', ['email_template_' . $templateName . '_de']);

        if ($sql->getRows() > 0) {
            return $sql->getValue('setting_value');
        }

        // Hard-coded Fallback
        return str_replace('REDAXO Issue Tracker', rex_escape(MailSite::trackerTitle()), self::getDefaultTemplate($templateName, $lang));
    }

    /**
     * Ersetzt Platzhalter im Template.
     * Rich-Text-Felder (Beschreibung, Kommentare) werden automatisch mit einfachem Markdown formatiert.
     */
    private static function replaceTemplatePlaceholders(string $template, array $data): string
    {
        $data = EmailTemplateService::formatRichTextFields($data);
        foreach ($data as $key => $value) {
            $template = str_replace('{{' . $key . '}}', $value, $template);
        }
        return $template;
    }

    /**
     * Ermittelt die Sprache des Empfängers für E-Mail-Texte (de oder en).
     */
    private static function getRecipientLang(rex_user $user): string
    {
        $userLang = (string) $user->getValue('language');
        if ('' === $userLang) {
            $userLang = (string) rex::getProperty('lang', 'de_de');
        }
        return str_starts_with($userLang, 'en') ? 'en' : 'de';
    }

    /**
     * Betreff in der Sprache des Empfängers (Sprachdatei, Platzhalter {0}, {1} …).
     */
    private static function subject(rex_user $user, string $key, string|int ...$args): string
    {
        return rex_i18n::msgInLocale($key, 'en' === self::getRecipientLang($user) ? 'en_gb' : 'de_de', ...array_map('strval', $args));
    }

    /**
     * Mehrzeiliger Klartext in der Sprache des Empfängers (sprintf-Formate aus MAIL_TEXTS).
     */
    private static function text(rex_user $user, string $key, string|int ...$args): string
    {
        return sprintf(self::MAIL_TEXTS[self::getRecipientLang($user)][$key], ...$args);
    }

    /** Klartext-Mails ohne Vorlage: de/en */
    private const MAIL_TEXTS = [
        'de' => [
            'closed' => "Hallo %s,\n\n%s hat Issue #%d \"%s\" kommentiert und gleichzeitig geschlossen.\n\nKommentar:\n%s\n\nStatus: %s → %s\n\n%sZum Issue:\n%s",
            'status_comment' => "Hallo %s,\n\n%s hat Issue #%d \"%s\" kommentiert und den Status geändert.\n\nKommentar:\n%s\n\nStatus: %s → %s\n\n%sZum Issue:\n%s",
            'mention_comment' => 'einem Kommentar',
            'mention_description' => 'der Beschreibung',
            'mention' => "Hallo %s,\n\n%s hat Sie in %s zu Issue #%d \"%s\" erwähnt.\n\n%sZum Issue:\n%s",
            'watcher' => "Hallo %s,\n\n%s hat Sie als Beobachter zu Issue #%d \"%s\" hinzugefügt.\n\nSie werden ab jetzt über Kommentare und Statusänderungen zu diesem Issue informiert.\n\nZum Issue:\n%s",
            'duplicate_marked' => "Hallo %s,\n\nIhr Issue #%d \"%s\" wurde als Duplikat von #%d \"%s\" markiert und automatisch geschlossen.\n\nWeitere Informationen finden Sie im Original-Issue:\n%s",
            'duplicate_found' => "Hallo %s,\n\nIssue #%d \"%s\" wurde als Duplikat Ihres Issues #%d \"%s\" markiert.\n\nZum Issue:\n%s",
            'unknown' => 'Unbekannt',
        ],
        'en' => [
            'closed' => "Hello %s,\n\n%s commented on issue #%d \"%s\" and closed it.\n\nComment:\n%s\n\nStatus: %s → %s\n\n%sGo to the issue:\n%s",
            'status_comment' => "Hello %s,\n\n%s commented on issue #%d \"%s\" and changed its status.\n\nComment:\n%s\n\nStatus: %s → %s\n\n%sGo to the issue:\n%s",
            'mention_comment' => 'a comment',
            'mention_description' => 'the description',
            'mention' => "Hello %s,\n\n%s mentioned you in %s of issue #%d \"%s\".\n\n%sGo to the issue:\n%s",
            'watcher' => "Hello %s,\n\n%s added you as a watcher of issue #%d \"%s\".\n\nYou will now be informed about comments and status changes of this issue.\n\nGo to the issue:\n%s",
            'duplicate_marked' => "Hello %s,\n\nyour issue #%d \"%s\" was marked as a duplicate of #%d \"%s\" and closed automatically.\n\nMore information in the original issue:\n%s",
            'duplicate_found' => "Hello %s,\n\nissue #%d \"%s\" was marked as a duplicate of your issue #%d \"%s\".\n\nGo to the issue:\n%s",
            'unknown' => 'Unknown',
        ],
    ];

    /**
     * HTML-Zeile „Betroffene Seite“ für den Platzhalter {{affected_page}}.
     *
     * Leer, wenn keine Seite gesetzt ist (Vorlagen brauchen dann keine eigene Beschriftung).
     * Enthält Titel und absolute Frontend-Adresse; Benutzer mit Rechten auf Kategorie und
     * Sprache erhalten zusätzlich einen Link zum Bearbeiten im Backend.
     */
    public static function buildAffectedPageHtml(Issue $issue, rex_user $recipient): string
    {
        $articleId = $issue->getArticleId();
        $affectedUrl = $issue->getAffectedUrl();
        if (!$articleId && !$affectedUrl) {
            return '';
        }

        $locale = 'en' === self::getRecipientLang($recipient) ? 'en_gb' : 'de_de';
        $linkStyle = ' style="color: #0b5cad;"';
        $parts = [];

        if ($articleId) {
            $article = $issue->getAffectedArticle();
            if ($article) {
                $clangId = (int) $article->getClangId();
                $frontendUrl = Issue::toAbsoluteUrl((string) rex_getUrl($articleId, $clangId));
                $part = '<a href="' . rex_escape($frontendUrl) . '"' . $linkStyle . '>' . rex_escape(trim((string) $article->getName())) . '</a>';
                if (\rex_clang::count() > 1 && \rex_clang::get($clangId)) {
                    $part .= ' (' . rex_escape(\rex_clang::get($clangId)->getName()) . ')';
                }
                $part .= ' <span style="color: #555;">' . rex_escape($frontendUrl) . '</span>';

                $canEdit = $recipient->isAdmin() || (
                    $recipient->getComplexPerm('clang')?->hasPerm($clangId)
                    && $recipient->getComplexPerm('structure')?->hasCategoryPerm((int) $article->getCategoryId())
                );
                if ($canEdit) {
                    $backendUrl = rtrim((string) rex::getServer(), '/') . '/' . basename(rtrim(\rex_path::backend(), '/\\'))
                        . '/index.php?' . http_build_query(['page' => 'content/edit', 'article_id' => $articleId, 'clang' => $clangId, 'mode' => 'edit'], '', '&');
                    $part .= ' &middot; <a href="' . rex_escape($backendUrl) . '"' . $linkStyle . '>' . \rex_i18n::msgInLocale('issue_tracker_mail_affected_edit', $locale) . '</a>';
                }
                $parts[] = $part;
            } else {
                $parts[] = \rex_i18n::msgInLocale('issue_tracker_affected_missing', $locale, (int) $articleId);
            }
        }

        if ($affectedUrl) {
            if (Issue::isValidAffectedUrl($affectedUrl)) {
                $abs = Issue::toAbsoluteUrl($affectedUrl);
                $parts[] = '<a href="' . rex_escape($abs) . '"' . $linkStyle . '>' . rex_escape($abs) . '</a>';
            } else {
                $parts[] = rex_escape($affectedUrl);
            }
        }

        return '<br><strong>' . \rex_i18n::msgInLocale('issue_tracker_affected_page', $locale) . ':</strong> ' . implode('<br>', $parts);
    }

    /**
     * Textzeile „Betroffene Seite“ für Text-E-Mails (leer, wenn keine Seite gesetzt ist).
     */
    public static function buildAffectedPageText(Issue $issue, rex_user $recipient): string
    {
        $html = self::buildAffectedPageHtml($issue, $recipient);
        if ('' === $html) {
            return '';
        }
        // Links als „Text <URL>“ ausschreiben
        $text = preg_replace('#<span style="color: \#555;">.*?</span>#', '', $html);
        $text = preg_replace_callback('#<a href="([^"]*)"[^>]*>(.*?)</a>#', static fn (array $m): string => $m[1] === $m[2] ? $m[1] : $m[2] . ' (' . $m[1] . ')', (string) $text);
        $text = preg_replace('/\s*&middot;\s*/', ' - ', str_replace('<br>', "\n", (string) $text));
        return trim(html_entity_decode(strip_tags($text), ENT_QUOTES, 'UTF-8')) . "\n\n";
    }

    /**
     * Gibt Default-Template zurück als Fallback.
     */
    private static function getDefaultTemplate(string $templateName, string $lang): string
    {
        $defaults = [
            'new_issue_de' => '<!DOCTYPE html>
<html>
<head><meta charset="UTF-8"></head>
<body style="font-family: Arial, sans-serif; line-height: 1.6; color: #333; max-width: 600px; margin: 0 auto; padding: 20px;">
    <div style="background: #f5f5f5; padding: 20px; border-radius: 5px; margin-bottom: 20px;">
        <h2 style="margin: 0 0 10px 0; color: #0056b3;">Neues Issue erstellt</h2>
        <p style="margin: 0; color: #666;">Hallo {{recipient_name}},</p>
    </div>
    
    <div style="background: white; padding: 20px; border: 1px solid #ddd; border-radius: 5px; margin-bottom: 20px;">
        <h3 style="margin: 0 0 15px 0; color: #333;">{{issue_title}}</h3>
        
        <table style="width: 100%; border-collapse: collapse; margin-bottom: 15px;">
            <tr>
                <td style="padding: 8px 0; border-bottom: 1px solid #eee; font-weight: bold; width: 120px;">Kategorie:</td>
                <td style="padding: 8px 0; border-bottom: 1px solid #eee;">{{issue_category}}</td>
            </tr>
            <tr>
                <td style="padding: 8px 0; border-bottom: 1px solid #eee; font-weight: bold;">Priorität:</td>
                <td style="padding: 8px 0; border-bottom: 1px solid #eee;">{{issue_priority}}</td>
            </tr>
            <tr>
                <td style="padding: 8px 0; border-bottom: 1px solid #eee; font-weight: bold;">Erstellt von:</td>
                <td style="padding: 8px 0; border-bottom: 1px solid #eee;">{{creator_name}}</td>
            </tr>
        </table>
        
        <div style="background: #f9f9f9; padding: 15px; border-radius: 3px; margin-bottom: 15px;">
            <strong style="display: block; margin-bottom: 5px;">Beschreibung:</strong>
            <p style="margin: 0;">{{issue_description}}</p>
        </div>
        
        <a href="{{issue_url}}" style="display: inline-block; background: #0056b3; color: white; padding: 12px 24px; text-decoration: none; border-radius: 3px; font-weight: bold;">Issue anzeigen</a>
        <p style="margin: 10px 0 0 0; font-size: 12px; color: #666;">(Dieser Link ist nur einmal verwendbar und 30 Tage gültig)</p>
    </div>
    
    <div style="text-align: center; padding: 15px; color: #999; font-size: 12px; border-top: 1px solid #ddd;">
        Diese E-Mail wurde automatisch vom REDAXO Issue Tracker generiert.
    </div>
</body>
</html>',
            'new_issue_en' => '<!DOCTYPE html>
<html>
<head><meta charset="UTF-8"></head>
<body style="font-family: Arial, sans-serif; line-height: 1.6; color: #333; max-width: 600px; margin: 0 auto; padding: 20px;">
    <div style="background: #f5f5f5; padding: 20px; border-radius: 5px; margin-bottom: 20px;">
        <h2 style="margin: 0 0 10px 0; color: #0056b3;">New Issue Created</h2>
        <p style="margin: 0; color: #666;">Hello {{recipient_name}},</p>
    </div>
    
    <div style="background: white; padding: 20px; border: 1px solid #ddd; border-radius: 5px; margin-bottom: 20px;">
        <h3 style="margin: 0 0 15px 0; color: #333;">{{issue_title}}</h3>
        
        <table style="width: 100%; border-collapse: collapse; margin-bottom: 15px;">
            <tr>
                <td style="padding: 8px 0; border-bottom: 1px solid #eee; font-weight: bold; width: 120px;">Category:</td>
                <td style="padding: 8px 0; border-bottom: 1px solid #eee;">{{issue_category}}</td>
            </tr>
            <tr>
                <td style="padding: 8px 0; border-bottom: 1px solid #eee; font-weight: bold;">Priority:</td>
                <td style="padding: 8px 0; border-bottom: 1px solid #eee;">{{issue_priority}}</td>
            </tr>
            <tr>
                <td style="padding: 8px 0; border-bottom: 1px solid #eee; font-weight: bold;">Created by:</td>
                <td style="padding: 8px 0; border-bottom: 1px solid #eee;">{{creator_name}}</td>
            </tr>
        </table>
        
        <div style="background: #f9f9f9; padding: 15px; border-radius: 3px; margin-bottom: 15px;">
            <strong style="display: block; margin-bottom: 5px;">Description:</strong>
            <p style="margin: 0;">{{issue_description}}</p>
        </div>
        
        <a href="{{issue_url}}" style="display: inline-block; background: #0056b3; color: white; padding: 12px 24px; text-decoration: none; border-radius: 3px; font-weight: bold;">View Issue</a>
        <p style="margin: 10px 0 0 0; font-size: 12px; color: #666;">(This link is valid for one-time use and 30 days)</p>
    </div>
    
    <div style="text-align: center; padding: 15px; color: #999; font-size: 12px; border-top: 1px solid #ddd;">
        This email was automatically generated by REDAXO Issue Tracker.
    </div>
</body>
</html>',
            'new_comment_de' => '<!DOCTYPE html>
<html>
<head><meta charset="UTF-8"></head>
<body style="font-family: Arial, sans-serif; line-height: 1.6; color: #333; max-width: 600px; margin: 0 auto; padding: 20px;">
    <div style="background: #f5f5f5; padding: 20px; border-radius: 5px; margin-bottom: 20px;">
        <h2 style="margin: 0 0 10px 0; color: #0056b3;">Neuer Kommentar</h2>
        <p style="margin: 0; color: #666;">Hallo {{recipient_name}},</p>
    </div>
    
    <div style="background: white; padding: 20px; border: 1px solid #ddd; border-radius: 5px; margin-bottom: 20px;">
        <p style="margin: 0 0 15px 0; color: #666;">Es wurde ein neuer Kommentar zu Issue #{{issue_id}} hinzugefügt:</p>
        <h3 style="margin: 0 0 15px 0; color: #333;">{{issue_title}}</h3>
        
        <div style="background: #f0f8ff; padding: 15px; border-left: 4px solid #0056b3; margin-bottom: 15px;">
            <p style="margin: 0 0 5px 0; font-size: 12px; color: #666;">Kommentar von {{creator_name}}:</p>
            <p style="margin: 0;">{{comment_text}}</p>
        </div>
        
        <a href="{{issue_url}}" style="display: inline-block; background: #0056b3; color: white; padding: 12px 24px; text-decoration: none; border-radius: 3px; font-weight: bold;">Issue anzeigen</a>
    </div>
    
    <div style="text-align: center; padding: 15px; color: #999; font-size: 12px; border-top: 1px solid #ddd;">
        Diese E-Mail wurde automatisch vom REDAXO Issue Tracker generiert.
    </div>
</body>
</html>',
            'new_comment_en' => '<!DOCTYPE html>
<html>
<head><meta charset="UTF-8"></head>
<body style="font-family: Arial, sans-serif; line-height: 1.6; color: #333; max-width: 600px; margin: 0 auto; padding: 20px;">
    <div style="background: #f5f5f5; padding: 20px; border-radius: 5px; margin-bottom: 20px;">
        <h2 style="margin: 0 0 10px 0; color: #0056b3;">New Comment</h2>
        <p style="margin: 0; color: #666;">Hello {{recipient_name}},</p>
    </div>
    
    <div style="background: white; padding: 20px; border: 1px solid #ddd; border-radius: 5px; margin-bottom: 20px;">
        <p style="margin: 0 0 15px 0; color: #666;">A new comment was added to issue #{{issue_id}}:</p>
        <h3 style="margin: 0 0 15px 0; color: #333;">{{issue_title}}</h3>
        
        <div style="background: #f0f8ff; padding: 15px; border-left: 4px solid #0056b3; margin-bottom: 15px;">
            <p style="margin: 0 0 5px 0; font-size: 12px; color: #666;">Comment by {{creator_name}}:</p>
            <p style="margin: 0;">{{comment_text}}</p>
        </div>
        
        <a href="{{issue_url}}" style="display: inline-block; background: #0056b3; color: white; padding: 12px 24px; text-decoration: none; border-radius: 3px; font-weight: bold;">View Issue</a>
    </div>
    
    <div style="text-align: center; padding: 15px; color: #999; font-size: 12px; border-top: 1px solid #ddd;">
        This email was automatically generated by REDAXO Issue Tracker.
    </div>
</body>
</html>',
            'status_change_de' => '<!DOCTYPE html>
<html>
<head><meta charset="UTF-8"></head>
<body style="font-family: Arial, sans-serif; line-height: 1.6; color: #333; max-width: 600px; margin: 0 auto; padding: 20px;">
    <div style="background: #f5f5f5; padding: 20px; border-radius: 5px; margin-bottom: 20px;">
        <h2 style="margin: 0 0 10px 0; color: #0056b3;">Status geändert</h2>
        <p style="margin: 0; color: #666;">Hallo {{recipient_name}},</p>
    </div>
    
    <div style="background: white; padding: 20px; border: 1px solid #ddd; border-radius: 5px; margin-bottom: 20px;">
        <p style="margin: 0 0 15px 0; color: #666;">Der Status von Issue #{{issue_id}} wurde geändert:</p>
        <h3 style="margin: 0 0 15px 0; color: #333;">{{issue_title}}</h3>
        
        <div style="display: flex; align-items: center; margin-bottom: 15px;">
            <span style="padding: 8px 16px; background: #f0f0f0; border-radius: 3px; margin-right: 10px;">{{old_status}}</span>
            <span style="color: #666;">→</span>
            <span style="padding: 8px 16px; background: #e7f3ff; border: 1px solid #0056b3; border-radius: 3px; margin-left: 10px; color: #0056b3; font-weight: bold;">{{new_status}}</span>
        </div>
        <p style="margin: 0 0 15px 0; color: #666;">Geändert von: <strong>{{changed_by}}</strong></p>
        
        <a href="{{issue_url}}" style="display: inline-block; background: #0056b3; color: white; padding: 12px 24px; text-decoration: none; border-radius: 3px; font-weight: bold;">Issue anzeigen</a>
        <p style="margin: 10px 0 0 0; font-size: 12px; color: #666;">(Dieser Link ist nur einmal verwendbar und 30 Tage gültig)</p>
    </div>
    
    <div style="text-align: center; padding: 15px; color: #999; font-size: 12px; border-top: 1px solid #ddd;">
        Diese E-Mail wurde automatisch vom REDAXO Issue Tracker generiert.
    </div>
</body>
</html>',
            'status_change_en' => '<!DOCTYPE html>
<html>
<head><meta charset="UTF-8"></head>
<body style="font-family: Arial, sans-serif; line-height: 1.6; color: #333; max-width: 600px; margin: 0 auto; padding: 20px;">
    <div style="background: #f5f5f5; padding: 20px; border-radius: 5px; margin-bottom: 20px;">
        <h2 style="margin: 0 0 10px 0; color: #0056b3;">Status Changed</h2>
        <p style="margin: 0; color: #666;">Hello {{recipient_name}},</p>
    </div>
    
    <div style="background: white; padding: 20px; border: 1px solid #ddd; border-radius: 5px; margin-bottom: 20px;">
        <p style="margin: 0 0 15px 0; color: #666;">The status of issue #{{issue_id}} was changed:</p>
        <h3 style="margin: 0 0 15px 0; color: #333;">{{issue_title}}</h3>
        
        <div style="display: flex; align-items: center; margin-bottom: 15px;">
            <span style="padding: 8px 16px; background: #f0f0f0; border-radius: 3px; margin-right: 10px;">{{old_status}}</span>
            <span style="color: #666;">→</span>
            <span style="padding: 8px 16px; background: #e7f3ff; border: 1px solid #0056b3; border-radius: 3px; margin-left: 10px; color: #0056b3; font-weight: bold;">{{new_status}}</span>
        </div>
        <p style="margin: 0 0 15px 0; color: #666;">Changed by: <strong>{{changed_by}}</strong></p>
        
        <a href="{{issue_url}}" style="display: inline-block; background: #0056b3; color: white; padding: 12px 24px; text-decoration: none; border-radius: 3px; font-weight: bold;">View Issue</a>
        <p style="margin: 10px 0 0 0; font-size: 12px; color: #666;">(This link is valid for one-time use and 30 days)</p>
    </div>
    
    <div style="text-align: center; padding: 15px; color: #999; font-size: 12px; border-top: 1px solid #ddd;">
        This email was automatically generated by REDAXO Issue Tracker.
    </div>
</body>
</html>',
            'assignment_de' => '<!DOCTYPE html>
<html>
<head><meta charset="UTF-8"></head>
<body style="font-family: Arial, sans-serif; line-height: 1.6; color: #333; max-width: 600px; margin: 0 auto; padding: 20px;">
    <div style="background: #f5f5f5; padding: 20px; border-radius: 5px; margin-bottom: 20px;">
        <h2 style="margin: 0 0 10px 0; color: #0056b3;">Issue zugewiesen</h2>
        <p style="margin: 0; color: #666;">Hallo {{recipient_name}},</p>
    </div>
    
    <div style="background: white; padding: 20px; border: 1px solid #ddd; border-radius: 5px; margin-bottom: 20px;">
        <p style="margin: 0 0 15px 0; color: #666;">Ihnen wurde ein Issue zugewiesen:</p>
        <h3 style="margin: 0 0 15px 0; color: #333;">Issue #{{issue_id}}: {{issue_title}}</h3>
        
        <table style="width: 100%; border-collapse: collapse; margin-bottom: 15px;">
            <tr>
                <td style="padding: 8px 0; border-bottom: 1px solid #eee; font-weight: bold; width: 120px;">Kategorie:</td>
                <td style="padding: 8px 0; border-bottom: 1px solid #eee;">{{issue_category}}</td>
            </tr>
            <tr>
                <td style="padding: 8px 0; border-bottom: 1px solid #eee; font-weight: bold;">Priorität:</td>
                <td style="padding: 8px 0; border-bottom: 1px solid #eee;">{{issue_priority}}</td>
            </tr>
        </table>
        
        <div style="background: #f9f9f9; padding: 15px; border-radius: 3px; margin-bottom: 15px;">
            <strong style="display: block; margin-bottom: 5px;">Beschreibung:</strong>
            <p style="margin: 0;">{{issue_description}}</p>
        </div>
        
        <a href="{{issue_url}}" style="display: inline-block; background: #0056b3; color: white; padding: 12px 24px; text-decoration: none; border-radius: 3px; font-weight: bold;">Issue anzeigen</a>
        <p style="margin: 10px 0 0 0; font-size: 12px; color: #666;">(Dieser Link ist nur einmal verwendbar und 30 Tage gültig)</p>
    </div>
    
    <div style="text-align: center; padding: 15px; color: #999; font-size: 12px; border-top: 1px solid #ddd;">
        Diese E-Mail wurde automatisch vom REDAXO Issue Tracker generiert.
    </div>
</body>
</html>',
            'assignment_en' => '<!DOCTYPE html>
<html>
<head><meta charset="UTF-8"></head>
<body style="font-family: Arial, sans-serif; line-height: 1.6; color: #333; max-width: 600px; margin: 0 auto; padding: 20px;">
    <div style="background: #f5f5f5; padding: 20px; border-radius: 5px; margin-bottom: 20px;">
        <h2 style="margin: 0 0 10px 0; color: #0056b3;">Issue Assigned</h2>
        <p style="margin: 0; color: #666;">Hello {{recipient_name}},</p>
    </div>
    
    <div style="background: white; padding: 20px; border: 1px solid #ddd; border-radius: 5px; margin-bottom: 20px;">
        <p style="margin: 0 0 15px 0; color: #666;">An issue was assigned to you:</p>
        <h3 style="margin: 0 0 15px 0; color: #333;">Issue #{{issue_id}}: {{issue_title}}</h3>
        
        <table style="width: 100%; border-collapse: collapse; margin-bottom: 15px;">
            <tr>
                <td style="padding: 8px 0; border-bottom: 1px solid #eee; font-weight: bold; width: 120px;">Category:</td>
                <td style="padding: 8px 0; border-bottom: 1px solid #eee;">{{issue_category}}</td>
            </tr>
            <tr>
                <td style="padding: 8px 0; border-bottom: 1px solid #eee; font-weight: bold;">Priority:</td>
                <td style="padding: 8px 0; border-bottom: 1px solid #eee;">{{issue_priority}}</td>
            </tr>
        </table>
        
        <div style="background: #f9f9f9; padding: 15px; border-radius: 3px; margin-bottom: 15px;">
            <strong style="display: block; margin-bottom: 5px;">Description:</strong>
            <p style="margin: 0;">{{issue_description}}</p>
        </div>
        
        <a href="{{issue_url}}" style="display: inline-block; background: #0056b3; color: white; padding: 12px 24px; text-decoration: none; border-radius: 3px; font-weight: bold;">View Issue</a>
        <p style="margin: 10px 0 0 0; font-size: 12px; color: #666;">(This link is valid for one-time use and 30 days)</p>
    </div>
    
    <div style="text-align: center; padding: 15px; color: #999; font-size: 12px; border-top: 1px solid #ddd;">
        This email was automatically generated by REDAXO Issue Tracker.
    </div>
</body>
</html>',
            'reminder_de' => '<!DOCTYPE html>
<html>
<head><meta charset="UTF-8"></head>
<body style="font-family: Arial, sans-serif; line-height: 1.6; color: #333; max-width: 600px; margin: 0 auto; padding: 20px;">
    <div style="background: #dc3545; padding: 20px; border-radius: 5px 5px 0 0; text-align: center;">
        <h2 style="margin: 0 0 5px 0; color: #fff;">⏰ Erinnerung</h2>
        <p style="margin: 0; color: rgba(255,255,255,0.9); font-size: 13px;">Gesendet von {{sent_by_name}}</p>
    </div>
    <div style="background: white; padding: 20px; border: 2px solid #dc3545; border-top: none; border-radius: 0 0 5px 5px; margin-bottom: 20px;">
        <p style="margin: 0 0 15px 0; color: #666;">Hallo {{recipient_name}},</p>
        <p style="margin: 0 0 15px 0;">Sie werden an folgendes Issue erinnert:</p>
        <h3 style="margin: 0 0 15px 0; color: #333;">Issue #{{issue_id}}: {{issue_title}}</h3>
        <table style="width: 100%; border-collapse: collapse; margin-bottom: 15px;">
            <tr><td style="padding: 8px 0; border-bottom: 1px solid #eee; font-weight: bold; width: 120px;">Status:</td><td style="padding: 8px 0; border-bottom: 1px solid #eee;">{{issue_status}}</td></tr>
            <tr><td style="padding: 8px 0; border-bottom: 1px solid #eee; font-weight: bold;">Kategorie:</td><td style="padding: 8px 0; border-bottom: 1px solid #eee;">{{issue_category}}</td></tr>
            <tr><td style="padding: 8px 0; border-bottom: 1px solid #eee; font-weight: bold;">Priorität:</td><td style="padding: 8px 0; border-bottom: 1px solid #eee;">{{issue_priority}}</td></tr>
        </table>
        <div style="background: #fff5f5; padding: 15px; border-radius: 3px; margin-bottom: 15px; border-left: 4px solid #dc3545;">
            <strong>Beschreibung:</strong><p style="margin: 5px 0 0 0;">{{issue_description}}</p>
        </div>
        <a href="{{issue_url}}" style="display: inline-block; background: #dc3545; color: white; padding: 12px 24px; text-decoration: none; border-radius: 3px; font-weight: bold;">Issue anzeigen</a>
        <p style="margin: 10px 0 0 0; font-size: 12px; color: #666;">(Dieser Link ist nur einmal verwendbar und 30 Tage gültig)</p>
    </div>
    <div style="text-align: center; padding: 15px; color: #999; font-size: 12px; border-top: 1px solid #ddd;">
        Diese E-Mail wurde automatisch vom REDAXO Issue Tracker generiert.
    </div>
</body>
</html>',
            'reminder_en' => '<!DOCTYPE html>
<html>
<head><meta charset="UTF-8"></head>
<body style="font-family: Arial, sans-serif; line-height: 1.6; color: #333; max-width: 600px; margin: 0 auto; padding: 20px;">
    <div style="background: #dc3545; padding: 20px; border-radius: 5px 5px 0 0; text-align: center;">
        <h2 style="margin: 0 0 5px 0; color: #fff;">⏰ Reminder</h2>
        <p style="margin: 0; color: rgba(255,255,255,0.9); font-size: 13px;">Sent by {{sent_by_name}}</p>
    </div>
    <div style="background: white; padding: 20px; border: 2px solid #dc3545; border-top: none; border-radius: 0 0 5px 5px; margin-bottom: 20px;">
        <p style="margin: 0 0 15px 0; color: #666;">Hello {{recipient_name}},</p>
        <p style="margin: 0 0 15px 0;">You are being reminded about an issue assigned to you:</p>
        <h3 style="margin: 0 0 15px 0; color: #333;">Issue #{{issue_id}}: {{issue_title}}</h3>
        <table style="width: 100%; border-collapse: collapse; margin-bottom: 15px;">
            <tr><td style="padding: 8px 0; border-bottom: 1px solid #eee; font-weight: bold; width: 120px;">Status:</td><td style="padding: 8px 0; border-bottom: 1px solid #eee;">{{issue_status}}</td></tr>
            <tr><td style="padding: 8px 0; border-bottom: 1px solid #eee; font-weight: bold;">Category:</td><td style="padding: 8px 0; border-bottom: 1px solid #eee;">{{issue_category}}</td></tr>
            <tr><td style="padding: 8px 0; border-bottom: 1px solid #eee; font-weight: bold;">Priority:</td><td style="padding: 8px 0; border-bottom: 1px solid #eee;">{{issue_priority}}</td></tr>
        </table>
        <div style="background: #fff5f5; padding: 15px; border-radius: 3px; margin-bottom: 15px; border-left: 4px solid #dc3545;">
            <strong>Description:</strong><p style="margin: 5px 0 0 0;">{{issue_description}}</p>
        </div>
        <a href="{{issue_url}}" style="display: inline-block; background: #dc3545; color: white; padding: 12px 24px; text-decoration: none; border-radius: 3px; font-weight: bold;">View Issue</a>
        <p style="margin: 10px 0 0 0; font-size: 12px; color: #666;">(This link is valid for one-time use and 30 days)</p>
    </div>
    <div style="text-align: center; padding: 15px; color: #999; font-size: 12px; border-top: 1px solid #ddd;">
        This email was automatically generated by REDAXO Issue Tracker.
    </div>
</body>
</html>',
        ];

        $key = $templateName . '_' . $lang;
        return $defaults[$key] ?? $defaults[$templateName . '_de'] ?? '';
    }

    /**
     * Sendet eine Erinnerung an den zugewiesenen Benutzer eines Issues.
     *
     * @return bool|string true bei Erfolg, 'cooldown' wenn Cooldown aktiv, false bei Fehler
     */
    public static function sendReminder(Issue $issue, int $sentByUserId): bool|string
    {
        if ($issue->isDraft()) {
            return false; // Entwurf: keine E-Mails
        }

        if (!self::isEmailEnabled()) {
            return false;
        }

        $assignedUserId = $issue->getAssignedUserId();
        if ($assignedUserId === null) {
            return false;
        }

        // Cooldown prüfen
        if (!self::canSendReminder($issue->getId())) {
            return 'cooldown';
        }

        $assignedUser = rex_user::get($assignedUserId);
        if (!$assignedUser || !$assignedUser->getValue('email')) {
            return false;
        }

        $sentByUser = rex_user::get($sentByUserId);
        $sentByName = $sentByUser ? UiHelper::userName($sentByUser) : 'Unbekannt';

        $subject = self::subject($assignedUser, 'issue_tracker_reminder_subject', $issue->getId(), $issue->getTitle());

        $token = self::createEmailToken($issue->getId());
        $url = rex::getServer() . 'index.php?rex-api-call=issue_tracker_link&token=' . $token;

        // Fälligkeitsdatum aufbereiten
        $dueDateHtml = '';
        if ($issue->getDueDate()) {
            $dueDateFormatted = $issue->getDueDate()->format('d.m.Y');
            $dueDateHtml = '<br><strong>' . rex_i18n::msg('issue_tracker_due_date') . ':</strong> ';
            if ($issue->isOverdue()) {
                $dueDateHtml .= '<span class="badge badge-danger">⚠ ' . $dueDateFormatted . '</span>';
            } else {
                $dueDateHtml .= $dueDateFormatted;
            }
        }

        // Status-Label
        $statusLabels = [
            'open' => 'Offen',
            'in_progress' => 'In Bearbeitung',
            'planned' => 'Geplant',
        ];
        $statusLabel = $statusLabels[$issue->getStatus()] ?? $issue->getStatus();

        $template = self::getTemplate('reminder', $assignedUser);
        $body = self::replaceTemplatePlaceholders($template, [
            'recipient_name' => UiHelper::userName($assignedUser),
            'issue_id' => $issue->getId(),
            'issue_title' => $issue->getTitle(),
            'issue_category' => $issue->getCategory(),
            'issue_priority' => $issue->getPriority(),
            'issue_status' => $statusLabel,
            'issue_description' => mb_substr($issue->getDescription(), 0, 500) . (mb_strlen($issue->getDescription()) > 500 ? '...' : ''),
            'sent_by_name' => $sentByName,
            'due_date' => $dueDateHtml,
            'issue_url' => $url,
            'affected_page' => self::buildAffectedPageHtml($issue, $assignedUser),
        ]);

        $result = self::sendMail($assignedUser->getValue('email'), $subject, $body);

        if ($result) {
            // Reminder in DB loggen
            $sql = rex_sql::factory();
            $sql->setTable(rex::getTable('issue_tracker_reminders'));
            $sql->setValue('issue_id', $issue->getId());
            $sql->setValue('sent_by', $sentByUserId);
            $sql->setValue('sent_to', $assignedUserId);
            $sql->setValue('sent_at', date('Y-m-d H:i:s'));
            $sql->insert();

            // History-Eintrag
            HistoryService::add(
                $issue->getId(),
                $sentByUserId,
                'reminder_sent',
                'reminder',
                null,
                UiHelper::userName($assignedUser),
            );
        }

        return $result;
    }

    /**
     * Empfänger für das erneute Senden eines Themas: 'all' (alle Benutzer des Issue Trackers), 'involved' (Beteiligte)
     * oder 'me' (Testmail an den Absender). Nur mit E-Mail-Adresse und nach den Benachrichtigungs-Einstellungen;
     * private Themen nur an Benutzer, die sie sehen dürfen.
     *
     * @return list<rex_user>
     */
    public static function getResendRecipients(Issue $issue, string $audience, int $senderId): array
    {
        if ('me' === $audience) {
            $user = rex_user::get($senderId);

            return $user && $user->getValue('email') ? [$user] : [];
        }
        $users = 'involved' === $audience ? self::getInvolvedUsers($issue, 'email_on_comment', $senderId) : self::getAllIssueTrackerUsers(true);
        $out = [];
        foreach ($users as $user) {
            $id = (int) $user->getId();
            if ($id === $senderId || ('all' === $audience && !self::hasNotificationEnabled($id, 'email_on_new'))) {
                continue;
            }
            if ($issue->getIsPrivate() && !$user->isAdmin() && !$user->hasPerm('issue_tracker[issue_manager]') && !in_array($id, [$issue->getCreatedBy(), $issue->getAssignedUserId()], true)) {
                continue;
            }
            $out[$id] = $user;
        }

        return array_values($out);
    }

    /** Benutzer des Issue Trackers ohne E-Mail-Adresse (werden beim erneuten Senden nicht erreicht) */
    public static function countUsersWithoutEmail(): int
    {
        return count(self::getAllIssueTrackerUsers()) - count(self::getAllIssueTrackerUsers(true));
    }

    /**
     * Thema mit aktuellem Text erneut per E-Mail senden (nur Admins).
     *
     * @return array{int, int}|null [gesendet, fehlgeschlagen]; null = E-Mails abgeschaltet
     */
    public static function resendIssue(Issue $issue, string $audience, int $senderId, string $note = ''): ?array
    {
        if ($issue->isDraft()) {
            return [0, 0]; // Entwurf: keine E-Mails
        }

        if (!self::isEmailEnabled()) {
            return null;
        }
        $sent = $failed = 0;
        foreach (self::getResendRecipients($issue, $audience, $senderId) as $user) {
            $lang = self::getRecipientLang($user);
            $subject = ('en' === $lang ? 'Updated: ' : 'Aktualisiert: ') . $issue->getTitle();
            self::sendMail($user->getValue('email'), $subject, self::getResendBody($issue, $user, $subject, $note, $lang)) ? ++$sent : ++$failed;
        }
        if ($sent > 0 && 'me' !== $audience) {
            HistoryService::add($issue->getId(), $senderId, 'resent', 'resend', null, (string) $sent);
        }

        return [$sent, $failed];
    }

    /** Zeitpunkt des letzten erneuten Sendens (ohne Testmails) */
    public static function getLastResend(int $issueId): ?string
    {
        $row = rex_sql::factory()->getArray('SELECT MAX(created_at) t FROM ' . rex::getTable('issue_tracker_history') . ' WHERE issue_id = ? AND action = "resent"', [$issueId])[0] ?? null;

        return $row ? $row['t'] : null;
    }

    /** Adresse des Backends (mit / am Ende) für Links in E-Mails */
    public static function getBackendUrl(): string
    {
        $host = (string) preg_replace('#^(https?://[^/]+).*$#i', '$1', rex::getServer());

        return $host . rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/redaxo/index.php'))), '/') . '/';
    }

    private static function getResendBody(Issue $issue, rex_user $recipient, string $subject, string $note, string $lang): string
    {
        $url = rex::getServer() . 'index.php?rex-api-call=issue_tracker_link&token=' . self::createEmailToken($issue->getId());
        // Markdown ohne HTML; Links auf Backend-Seiten brauchen in der E-Mail die volle Adresse
        $markdown = static fn (string $text): string => rex_markdown::factory()->parse(str_replace(['&', '<'], ['&amp;', '&lt;'], $text));
        $backend = self::getBackendUrl();
        $html = $markdown(ContentRenderer::stripSpentCommand($issue->getDescription()));
        $html = (string) preg_replace_callback('#<a href="([^"]*)"#', static function (array $m) use ($backend): string {
            if (str_starts_with($m[1], 'index.php?page=')) {
                return '<a href="' . $backend . $m[1] . '"';
            }

            return preg_match('#^(https?://|mailto:)#i', $m[1]) ? $m[0] : '<a';
        }, $html);
        $en = 'en' === $lang;
        $noteHtml = '' !== trim($note) ? '<div style="margin:0 0 18px;padding:12px 16px;border-left:4px solid #2a6aa8;background:#f1f5fa;">' . nl2br(rex_escape(trim($note))) . '</div>' : '';

        return EmailTemplateService::getHtmlWrapper(
            '<p>' . ($en ? 'Hello' : 'Hallo') . ' ' . rex_escape((string) UiHelper::userName($recipient)) . ',</p>' . $noteHtml
            . '<h2 style="margin:0 0 12px;">' . rex_escape($issue->getTitle()) . '</h2>' . $html
            . '<p style="margin:24px 0 6px;"><a href="' . rex_escape($url) . '" style="display:inline-block;padding:12px 22px;border-radius:4px;background:#2a6aa8;color:#ffffff;text-decoration:none;font-weight:bold;">' . ($en ? 'Open issue' : 'Thema öffnen') . '</a></p>'
            . '<p style="font-size:12px;color:#666666;">' . ($en ? 'This link can be used once and is valid for 30 days.' : 'Dieser Link ist einmal verwendbar und 30 Tage gültig.') . '</p>',
            $subject,
        );
    }

    /**
     * Prüft ob eine Erinnerung gesendet werden darf (Cooldown).
     */
    public static function canSendReminder(int $issueId): bool
    {
        $cooldownHours = self::getReminderCooldownHours();

        $sql = rex_sql::factory();
        $sql->setQuery('
            SELECT sent_at FROM ' . rex::getTable('issue_tracker_reminders') . '
            WHERE issue_id = ?
            ORDER BY sent_at DESC
            LIMIT 1
        ', [$issueId]);

        if ($sql->getRows() === 0) {
            return true;
        }

        $lastSent = strtotime($sql->getValue('sent_at'));
        $cooldownEnd = $lastSent + ($cooldownHours * 3600);

        return time() >= $cooldownEnd;
    }

    /**
     * Gibt den Zeitpunkt der letzten Erinnerung zurück.
     */
    public static function getLastReminder(int $issueId): ?string
    {
        $sql = rex_sql::factory();
        $sql->setQuery('
            SELECT sent_at FROM ' . rex::getTable('issue_tracker_reminders') . '
            WHERE issue_id = ?
            ORDER BY sent_at DESC
            LIMIT 1
        ', [$issueId]);

        if ($sql->getRows() === 0) {
            return null;
        }

        return $sql->getValue('sent_at');
    }

    /**
     * Gibt den konfigurierten Reminder-Cooldown in Stunden zurück.
     */
    private static function getReminderCooldownHours(): int
    {
        $sql = rex_sql::factory();
        $sql->setQuery('
            SELECT setting_value FROM ' . rex::getTable('issue_tracker_settings') . '
            WHERE setting_key = "reminder_cooldown_hours"
        ');

        return $sql->getRows() > 0 ? (int) $sql->getValue('setting_value') : 24;
    }


}
