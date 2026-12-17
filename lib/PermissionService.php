<?php

declare(strict_types=1);

namespace FriendsOfREDAXO\IssueTracker;

use rex;
use rex_user;

/**
 * Service-Klasse für zentralisierte Berechtigungsprüfungen
 * 
 * Vermeidet wiederholte rex::getUser()->isAdmin() und hasPerm()-Aufrufe
 * durch zentrale, wiederverwendbare Methoden.
 * 
 * @package issue_tracker
 */
class PermissionService
{
    /**
     * Gibt den aktuellen Benutzer zurück
     */
    public static function getUser(): ?rex_user
    {
        return rex::getUser();
    }

    /**
     * Gibt die ID des aktuellen Benutzers zurück
     */
    public static function getUserId(): int
    {
        $user = self::getUser();
        return $user ? (int) $user->getId() : 0;
    }

    /**
     * Prüft ob ein Benutzer eingeloggt ist
     */
    public static function isLoggedIn(): bool
    {
        return self::getUser() !== null;
    }

    /**
     * Prüft ob der aktuelle Benutzer ein Admin ist
     */
    public static function isAdmin(): bool
    {
        $user = self::getUser();
        return $user !== null && $user->isAdmin();
    }

    /**
     * Prüft ob der aktuelle Benutzer ein Issue-Manager ist
     */
    public static function isManager(): bool
    {
        $user = self::getUser();
        return $user !== null && $user->hasPerm('issue_tracker[issue_manager]');
    }

    /**
     * Darf der aktuelle Benutzer Review-Runden anlegen und eigene verwalten?
     * (Admins, Issue-Manager und Benutzer mit dem Recht issue_tracker[reviews])
     */
    public static function canUseReviews(): bool
    {
        $user = self::getUser();
        return $user !== null && ($user->isAdmin() || $user->hasPerm('issue_tracker[issue_manager]') || $user->hasPerm('issue_tracker[reviews]'));
    }

    /**
     * Darf der aktuelle Benutzer alle Review-Runden verwalten (nicht nur die selbst angelegten)?
     */
    public static function canManageAllReviews(): bool
    {
        return self::isAdminOrManager();
    }

    /**
     * Prüft ob der aktuelle Benutzer Admin oder Issue-Manager ist
     */
    public static function isAdminOrManager(): bool
    {
        return self::isAdmin() || self::isManager();
    }

    /**
     * Prüft ob der aktuelle Benutzer Projekte erstellen darf
     * (Nur Admins und Issue-Manager dürfen Projekte erstellen)
     */
    public static function canCreateProject(): bool
    {
        return self::isAdminOrManager();
    }

    /**
     * Prüft ob der aktuelle Benutzer Löschen darf
     * (Admins und Issue-Manager dürfen löschen)
     */
    public static function canDelete(): bool
    {
        return self::isAdminOrManager();
    }

    /**
     * Prüft ob der aktuelle Benutzer ein Issue bearbeiten darf
     * 
     * @param Issue $issue Das zu prüfende Issue
     */
    public static function canEdit(Issue $issue): bool
    {
        if (self::isAdmin()) {
            return true;
        }
        // Entwurf: nur Ersteller (und Admins)
        if ($issue->isDraft()) {
            return $issue->getCreatedBy() === self::getUserId();
        }
        
        $user = self::getUser();
        if ($user === null) {
            return false;
        }
        
        // Ersteller darf immer bearbeiten
        if ($issue->getCreatedBy() === (int) $user->getId()) {
            return true;
        }
        
        // Zugewiesener Benutzer darf bearbeiten
        if ($issue->getAssignedUserId() === (int) $user->getId()) {
            return true;
        }
        
        // Manager dürfen alle Issues bearbeiten
        return self::isManager();
    }

    /**
     * Prüft ob der aktuelle Benutzer ein Issue sehen darf
     *
     * @param Issue $issue Das zu prüfende Issue
     */
    public static function canView(Issue $issue): bool
    {
        return self::canViewFor($issue, self::getUser());
    }

    /**
     * Darf ein bestimmter Benutzer das Issue sehen? Gleiche Regeln wie die Liste (accessCondition), für Ansicht,
     * Anhänge und jeden Mail-Empfänger:
     *  - Issue-Tracker-Recht nötig (Admins immer)
     *  - Entwurf: nur Ersteller (und Admins)
     *  - privates Issue: Admins, Issue-Manager, Ersteller, Zuständige
     *  - Issue in einem privaten Projekt: Admins, Projektmitglieder, Ersteller, Zuständige
     */
    public static function canViewFor(Issue $issue, ?rex_user $user): bool
    {
        if (null === $user) {
            return false;
        }
        if ($user->isAdmin()) {
            return true;
        }
        if (!self::hasTrackerAccess($user)) {
            return false;
        }
        $userId = (int) $user->getId();
        $involved = ($issue->getCreatedBy() > 0 && $issue->getCreatedBy() === $userId) || $issue->getAssignedUserId() === $userId;

        if ($issue->isDraft()) {
            return $issue->getCreatedBy() > 0 && $issue->getCreatedBy() === $userId;
        }
        if ($issue->getIsPrivate() && !$involved && !$user->hasPerm('issue_tracker[issue_manager]')) {
            return false;
        }
        $projectId = (int) $issue->getProjectId();
        if ($projectId > 0 && !$involved) {
            $project = Project::get($projectId);
            if (null !== $project && $project->getIsPrivate() && !$project->isMember($userId)) {
                return false;
            }
        }
        return true;
    }

    /** Hat der Benutzer überhaupt Zugang zum Issue Tracker? */
    public static function hasTrackerAccess(rex_user $user): bool
    {
        return $user->isAdmin()
            || $user->hasPerm('issue_tracker[]')
            || $user->hasPerm('issue_tracker[issuer]')
            || $user->hasPerm('issue_tracker[issue_manager]');
    }

    /**
     * SQL-Bedingung: Issues, die der Benutzer sehen darf (privat und private Projekte; Entwürfe regelt draftCondition).
     * Ohne Benutzer: nichts.
     */
    public static function accessCondition(string $alias = 'i', ?rex_user $user = null): string
    {
        $user ??= self::getUser();
        if (null === $user) {
            return '0 = 1';
        }
        if ($user->isAdmin()) {
            return '1 = 1';
        }
        $a = '' !== $alias ? $alias . '.' : '';
        $uid = (int) $user->getId();
        $involved = $a . 'created_by = ' . $uid . ' OR ' . $a . 'assigned_user_id = ' . $uid;
        $private = $user->hasPerm('issue_tracker[issue_manager]') ? '1 = 1' : '(' . $a . 'is_private = 0 OR ' . $involved . ')';
        $project = '(' . $a . 'project_id IS NULL OR ' . $involved . ' OR ' . $a . 'project_id NOT IN ('
            . 'SELECT p.id FROM ' . rex::getTable('issue_tracker_projects') . ' p WHERE p.is_private = 1 AND p.id NOT IN ('
            . 'SELECT pu.project_id FROM ' . rex::getTable('issue_tracker_project_users') . ' pu WHERE pu.user_id = ' . $uid . ')))';
        return '(' . $private . ' AND ' . $project . ')';
    }

    /**
     * Prüft ob der Benutzer Zugriff auf eine bestimmte Domain hat
     * 
     * @param int $domainId Die Domain-ID (Structure Mountpoint)
     */
    public static function hasDomainAccess(int $domainId): bool
    {
        $user = self::getUser();
        if ($user === null) {
            return false;
        }
        
        // Admins haben immer Zugriff
        if ($user->isAdmin()) {
            return true;
        }
        
        if (!\rex_addon::get('yrewrite')->isAvailable()) {
            return false;
        }
        $domain = \rex_yrewrite::getDomainById($domainId);

        return null !== $domain && self::hasMountAccess($user, (int) $domain->getMountId());
    }

    /**
     * Darf der Benutzer die Kategorie bearbeiten, in der eine Domain liegt (Mount-ID der Domain)?
     * Ohne Mount-ID (ganze Struktur) braucht er Zugriff auf alle Kategorien.
     */
    public static function hasMountAccess(rex_user $user, int $mountId): bool
    {
        if ($user->isAdmin()) {
            return true;
        }
        $perm = $user->getComplexPerm('structure');
        if (!$perm instanceof \rex_structure_perm) {
            return false;
        }

        return $mountId > 0 ? $perm->hasCategoryPerm($mountId) : (bool) $perm->hasAll();
    }

    /**
     * Prüft ob der Benutzer den Aktivitätsverlauf sehen darf
     */
    public static function canViewHistory(): bool
    {
        return self::isAdminOrManager();
    }

    /**
     * Prüft ob der Benutzer Einstellungen ändern darf
     */
    public static function canManageSettings(): bool
    {
        return self::isAdmin();
    }

    /**
     * Prüft ob der Benutzer Tags verwalten darf
     */
    public static function canManageTags(): bool
    {
        return self::isAdmin();
    }

    /**
     * Prüft ob der Benutzer Kommentare moderieren darf
     * (Pinnen, als Lösung markieren, etc.)
     */
    public static function canModerateComments(): bool
    {
        return self::isAdminOrManager();
    }

    /**
     * Prüft ob der Benutzer einen Kommentar bearbeiten darf
     * 
     * @param Comment $comment Der zu prüfende Kommentar
     */
    public static function canEditComment(Comment $comment): bool
    {
        if (self::isAdminOrManager()) {
            return true;
        }
        
        $user = self::getUser();
        if ($user === null) {
            return false;
        }
        
        // Nur eigene Kommentare bearbeiten
        return $comment->getCreatedBy() === (int) $user->getId();
    }

    /**
     * Prüft ob der Benutzer einen Kommentar löschen darf
     * 
     * @param Comment $comment Der zu prüfende Kommentar
     */
    public static function canDeleteComment(Comment $comment): bool
    {
        // Gleiche Logik wie bearbeiten
        return self::canEditComment($comment);
    }

    /**
     * Prüft ob der Benutzer interne Kommentare sehen darf
     */
    public static function canViewInternalComments(): bool
    {
        return self::canViewInternalCommentsFor(self::getUser());
    }

    /** Darf ein bestimmter Benutzer interne Kommentare sehen (Anzeige, Mails, Anhänge)? */
    public static function canViewInternalCommentsFor(?rex_user $user): bool
    {
        return null !== $user && ($user->isAdmin() || $user->hasPerm('issue_tracker[issue_manager]'));
    }

    /**
     * Prüft ob der Benutzer private Issues erstellen darf
     */
    public static function canCreatePrivateIssues(): bool
    {
        return self::isAdmin();
    }

    /**
     * Prüft ob der Benutzer interne Kommentare erstellen darf
     */
    public static function canCreateInternalComments(): bool
    {
        return self::isAdmin();
    }
}
