<?php

/**
 * Issue erstellen/bearbeiten
 * 
 * @package issue_tracker
 */

use FriendsOfREDAXO\IssueTracker\Issue;
use FriendsOfREDAXO\IssueTracker\Comment;
use FriendsOfREDAXO\IssueTracker\Tag;
use FriendsOfREDAXO\IssueTracker\Attachment;
use FriendsOfREDAXO\IssueTracker\NotificationService;
use FriendsOfREDAXO\IssueTracker\Project;

$package = rex_addon::get('issue_tracker');

$issueId = rex_request('issue_id', 'int', 0);
$func = rex_request('func', 'string', 'add');

$currentUser = rex::getUser();
if (!$currentUser) {
    echo rex_view::error($package->i18n('issue_tracker_no_permission'));
    return;
}

// Attachment löschen
// Attachment löschen nur per POST mit CSRF-Token im Formular
if (rex_post('delete_attachment', 'int', 0) > 0 && \FriendsOfREDAXO\IssueTracker\UiHelper::csrfCheck()) {
    $attachmentId = rex_post('delete_attachment', 'int', 0);
    $attachment = Attachment::get($attachmentId);
    $attachmentIssue = $attachment && $attachment->getIssueId() ? Issue::get((int) $attachment->getIssueId()) : null;

    // Nur wer das Thema bearbeiten darf, darf seine Anhänge löschen
    if ($attachment && $attachmentIssue && \FriendsOfREDAXO\IssueTracker\PermissionService::canEdit($attachmentIssue) && $attachment->delete()) {
        echo rex_view::success($package->i18n('issue_tracker_attachment_deleted'));
    }
}

// Einstellungen laden
$settingsSql = rex_sql::factory();
$settingsSql->setQuery('SELECT setting_value FROM ' . rex::getTable('issue_tracker_settings') . ' WHERE setting_key = "categories"');
$categoriesValue = $settingsSql->getRows() > 0 ? $settingsSql->getValue('setting_value') : null;
$categories = is_string($categoriesValue) ? (json_decode($categoriesValue, true) ?: []) : [];

$settingsSql->setQuery('SELECT setting_value FROM ' . rex::getTable('issue_tracker_settings') . ' WHERE setting_key = "statuses"');
$statusesValue = $settingsSql->getRows() > 0 ? $settingsSql->getValue('setting_value') : null;
$statuses = is_string($statusesValue) ? (json_decode($statusesValue, true) ?: []) : [];

$settingsSql->setQuery('SELECT setting_value FROM ' . rex::getTable('issue_tracker_settings') . ' WHERE setting_key = "priorities"');
$prioritiesValue = $settingsSql->getRows() > 0 ? $settingsSql->getValue('setting_value') : null;
$priorities = is_string($prioritiesValue) ? (json_decode($prioritiesValue, true) ?: []) : [];

// Issue laden oder neu erstellen
$issue = null;
$isNew = true;

if ($issueId > 0) {
    $issue = Issue::get($issueId);
    if ($issue) {
        $isNew = false;
        
        // Berechtigungsprüfung: Admin, Issue-Manager oder Ersteller darf bearbeiten; Entwürfe nur Ersteller und Admins
        if (!\FriendsOfREDAXO\IssueTracker\PermissionService::canView($issue)
            || (!$currentUser->isAdmin() && !$currentUser->hasPerm('issue_tracker[issue_manager]') && $issue->getCreatedBy() !== $currentUser->getId())
            || ($issue->isDraft() && !\FriendsOfREDAXO\IssueTracker\PermissionService::canEdit($issue))) {
            echo rex_view::error($package->i18n('issue_tracker_no_permission'));
            return;
        }
    }
}

if (!$issue) {
    $issue = new Issue();
    $issue->setCreatedBy($currentUser->getId());
    $isNew = true;
    
    // Vorbelegung aus dem Postfach-Modus: Wissenseintrag (Status „Info“, nur Admin/Issue-Manager) und Kategorie
    $statusFromRequest = rex_request('status', 'string', '');
    if ($statusFromRequest !== '' && isset($statuses[$statusFromRequest]) && \FriendsOfREDAXO\IssueTracker\PermissionService::isAdminOrManager()) {
        $issue->setStatus($statusFromRequest);
    }
    $categoryFromRequest = rex_request('category', 'string', '');
    if ($categoryFromRequest !== '' && in_array($categoryFromRequest, $categories, true)) {
        $issue->setCategory($categoryFromRequest);
    }

    // Projekt-ID aus Request übernehmen wenn vorhanden
    $projectIdFromRequest = rex_request('project_id', 'int', 0);
    if ($projectIdFromRequest > 0) {
        $project = Project::get($projectIdFromRequest);
        if ($project && $project->canWrite($currentUser->getId())) {
            $issue->setProjectId($projectIdFromRequest);
        }
    }

    // Gemeldet von einer Backend-Seite (Knopf „Neues Thema“ in der Kopfzeile): nur Backend-Adressen dieser Installation.
    // Beim Bearbeiten eines Artikels wird dieser als betroffene Seite vorgeschlagen.
    if (rex_post('save', 'int', 0) !== 1) {
        $issue->setSource(rex_get('it_src', 'string', ''), rex_get('it_src_title', 'string', ''));
        $sourceArticle = $issue->getSourceUrl() ? \FriendsOfREDAXO\IssueTracker\AppShell::articleFromBackendUrl($issue->getSourceUrl()) : null;
        if ($sourceArticle && !$issue->getArticleId()) {
            $issue->setAffectedArticle($sourceArticle[0], $sourceArticle[1]);
        }
    }
}

// Speichern
if (rex_post('save', 'int', 0) === 1 && \FriendsOfREDAXO\IssueTracker\UiHelper::csrfCheck()) {
    $oldIssue = null;
    if (!$isNew) {
        // Altes Issue für History speichern
        $oldIssue = clone $issue;
    }
    
    $oldStatus = $issue->getStatus();
    // Entwurf: „Als Entwurf speichern“ bei neuen Themen, „Veröffentlichen“ bei Entwürfen
    $saveAsDraft = rex_post('as_draft', 'int', 0) === 1 && ($isNew || $issue->isDraft());
    $publishNow = !$isNew && $issue->isDraft() && !$saveAsDraft && rex_post('publish', 'int', 0) === 1;
    if ($isNew) {
        $issue->setDraft($saveAsDraft);
    }
    
    $issue->setTitle(trim(rex_post('title', 'string', '')));
    $issue->setDescription(rex_post('description', 'string', ''));
    $issue->setCategory(rex_post('category', 'string', ''));

    // Beim Neuanlegen dürfen nur Admin/Issue-Manager einen abweichenden Status setzen;
    // normale Melder starten immer mit "Offen" (Feld ist im Formular für sie ausgeblendet).
    $postedStatus = rex_post('status', 'string', 'open');
    if ($isNew && !\FriendsOfREDAXO\IssueTracker\PermissionService::isAdminOrManager()) {
        $postedStatus = 'open';
    }
    $issue->setStatus($postedStatus);
    $issue->setPriority(rex_post('priority', 'string', 'normal'));
    $assignedUserSelection = trim(rex_post('assigned_user_id', 'string', ''));
    if ('all' === $assignedUserSelection) {
        $issue->setAssignedUserId(null);
    } else {
        $issue->setAssignedUserId((int) rex_post('assigned_user_id', 'int', 0) ?: null);
    }
    $issue->setAssignedAddon(rex_post('assigned_addon', 'string', null));
    $issue->setVersion(rex_post('version', 'string', null));
    // „Privat“ nur mit Recht ändern (der Schalter fehlt sonst im Formular – ohne diese Prüfung würde Speichern das Issue öffentlich machen)
    if (\FriendsOfREDAXO\IssueTracker\PermissionService::canCreatePrivateIssues()) {
        $issue->setIsPrivate(rex_post('is_private', 'int', 0) === 1);
    }

    // Betroffene Seite: Artikel aus der Struktur (nur existierende) oder freie Adresse (http/https oder Pfad)
    $affectedArticleId = rex_post('article_id', 'int', 0);
    $affectedClangId = rex_post('clang_id', 'int', 0);
    if ($affectedArticleId > 0 && class_exists('rex_article')) {
        if (!rex_clang::exists($affectedClangId)) {
            $affectedClangId = rex_clang::getStartId();
        }
        if (!rex_article::get($affectedArticleId, $affectedClangId)) {
            $affectedArticleId = 0;
        }
    }
    $issue->setAffectedArticle($affectedArticleId > 0 ? $affectedArticleId : null, $affectedArticleId > 0 ? $affectedClangId : null);
    $affectedUrl = trim(rex_post('affected_url', 'string', ''));
    $affectedUrlValid = Issue::isValidAffectedUrl($affectedUrl);
    $issue->setAffectedUrl($affectedUrlValid ? $affectedUrl : null);
    if ($isNew) {
        $issue->setSource(rex_post('source_url', 'string', ''), rex_post('source_title', 'string', ''));
    }

    // Pflichtfeld: Zugewiesener User oder gemeinsame Zuständigkeit (Alle); Adresse muss gültig sein
    $titleMissing = '' === $issue->getTitle();
    if ($titleMissing) {
        echo rex_view::error($package->i18n('issue_tracker_title_required'));
    }
    // Entwurf ohne Auswahl: gemeinsame Zuständigkeit („Alle“), wählbar bis zur Veröffentlichung
    if ($saveAsDraft && '' === $assignedUserSelection) {
        $assignedUserSelection = 'all';
        $issue->setAssignedUserId(null);
    }
    if (('all' !== $assignedUserSelection && !$issue->getAssignedUserId()) || !$affectedUrlValid || $titleMissing) {
        // Formular erneut anzeigen (weiter unten) – die Fehlermeldung steht im Formular direkt am Feld und in der Zusammenfassung
    } else {
    
    // Domain IDs (Multiple) und YForm Tabellen (Multiple)
    $domainIds = rex_post('domain_ids', 'array', []);
    $issue->setDomainIds(array_filter($domainIds, fn($v) => $v !== ''));
    $yformTables = rex_post('yform_tables', 'array', []);
    $issue->setYformTables(array_filter($yformTables, fn($v) => $v !== ''));
    
    // Projekt-ID
    // nur Projekte, in denen der Benutzer schreiben darf (oder das bisherige Projekt behalten)
    $projectId = rex_post('project_id', 'string', '');
    $newProjectId = $projectId !== '' ? (int) $projectId : null;
    if (null !== $newProjectId && $newProjectId !== $issue->getProjectId()) {
        $newProject = Project::get($newProjectId);
        if (null === $newProject || !$newProject->canWrite((int) $currentUser->getId())) {
            $newProjectId = $issue->getProjectId();
        }
    }
    $issue->setProjectId($newProjectId);
    
    // Due Date verarbeiten
    $dueDateInput = rex_post('due_date', 'string', '');
    if ($dueDateInput) {
        $issue->setDueDate(new DateTime($dueDateInput));
    } else {
        $issue->setDueDate(null);
    }
    
    if ($issue->save()) {
        // History tracken
        if ($isNew) {
            \FriendsOfREDAXO\IssueTracker\HistoryService::add(
                $issue->getId(),
                $currentUser->getId(),
                'create'
            );
        } else {
            \FriendsOfREDAXO\IssueTracker\HistoryService::trackChanges(
                $oldIssue,
                $issue,
                $currentUser->getId()
            );
        }
        
        // Status "closed" tracken
        if ($oldStatus !== 'closed' && $issue->getStatus() === 'closed') {
            $issue->close();
            \FriendsOfREDAXO\IssueTracker\HistoryService::add(
                $issue->getId(),
                $currentUser->getId(),
                'close'
            );
        }
        
        // Tags aktualisieren
        $selectedTags = rex_post('tags', 'array', []);
        $existingTags = $issue->getTags();
        
        // Alte Tags entfernen
        foreach ($existingTags as $tag) {
            if (!in_array($tag->getId(), $selectedTags, true)) {
                $issue->removeTag($tag->getId());
            }
        }
        
        // Neue Tags hinzufügen
        foreach ($selectedTags as $tagId) {
            $issue->addTag($tagId);
        }
        
        // Attachments hinzufügen (Standard File Upload)
        if (!empty($_FILES['attachments']['name'][0])) {
            $uploadedFiles = [];
            $fileCount = count($_FILES['attachments']['name']);
            $skippedFiles = [];
            
            for ($i = 0; $i < $fileCount; $i++) {
                if ($_FILES['attachments']['error'][$i] === UPLOAD_ERR_OK) {
                    $extension = strtolower(pathinfo($_FILES['attachments']['name'][$i], PATHINFO_EXTENSION));
                    if (!Attachment::isAllowedFile((string) $_FILES['attachments']['name'][$i])) {
                        $skippedFiles[] = (string) $_FILES['attachments']['name'][$i];
                        continue;
                    }
                    // Eindeutigen Dateinamen generieren
                    $extension = strtolower(pathinfo($_FILES['attachments']['name'][$i], PATHINFO_EXTENSION));
                    $uniqueFilename = uniqid('issue_', true) . '.' . $extension;
                    
                    // Upload-Verzeichnis
                    $uploadDir = rex_path::addonData('issue_tracker', 'attachments/');
                    rex_dir::create($uploadDir); // fehlt in einem neuen, geteilten Ordner
                    $targetPath = $uploadDir . $uniqueFilename;
                    
                    // Datei verschieben
                    if (move_uploaded_file($_FILES['attachments']['tmp_name'][$i], $targetPath)) {
                        // SVG bereinigen; ungültige Dateien werden gelöscht
                        if (!Attachment::sanitizeUpload($targetPath)) {
                            $skippedFiles[] = (string) $_FILES['attachments']['name'][$i];
                            continue;
                        }
                        @chmod($targetPath, rex::getFilePerm());
                        
                        $uploadedFiles[] = [
                            'filename' => $uniqueFilename,
                            'original_name' => $_FILES['attachments']['name'][$i],
                            'type' => $_FILES['attachments']['type'][$i],
                            'size' => $_FILES['attachments']['size'][$i],
                        ];
                    }
                }
            }
            
            if (!empty($uploadedFiles)) {
                Attachment::createFromUpload($issue->getId(), $uploadedFiles, $currentUser->getId());
            }
        }
        
        // Entwurf veröffentlichen: Benachrichtigungen wie bei einem neuen Thema (abschaltbar)
        $published = $publishNow && $issue->publish($currentUser->getId());
        $notifyPublished = $published && rex_post('publish_notify', 'int', 0) === 1;

        // Benachrichtigungen (Entwürfe: keine, siehe NotificationService)
        if ($published && !$notifyPublished) {
            // ohne E-Mail veröffentlicht
        } elseif ($isNew || $published) {
            NotificationService::notifyNewIssue($issue);
        } elseif ($oldStatus !== $issue->getStatus()) {
            NotificationService::notifyStatusChange($issue, $oldStatus, $issue->getStatus(), $currentUser->getId());
        }
        
        if ($issue->getAssignedUserId() && ($notifyPublished || ($issue->getAssignedUserId() !== rex_post('old_assigned_user_id', 'int', 0) && !$published))) {
            $assignedUser = rex_user::get($issue->getAssignedUserId());
            if ($assignedUser) {
                NotificationService::notifyAssignment($issue, $assignedUser);
            }
        }
        
        echo rex_view::success($package->i18n($isNew ? 'issue_tracker_issue_created' : 'issue_tracker_issue_updated'));
        
        // Rückmeldung nach der Weiterleitung als Einblendung
        $flashKey = $published ? 'issue_tracker_flash_published' : ($issue->isDraft() ? 'issue_tracker_flash_draft_saved' : ($isNew ? 'issue_tracker_flash_created' : 'issue_tracker_flash_updated'));
        \FriendsOfREDAXO\IssueTracker\UiHelper::flash(rex_i18n::rawMsg($flashKey, $issue->getId()));
        if (!empty($skippedFiles)) {
            \FriendsOfREDAXO\IssueTracker\UiHelper::flashWarning(rex_i18n::rawMsg('issue_tracker_flash_files_skipped', implode(', ', $skippedFiles)));
        }

        // Redirect zur Liste
        header('Location: ' . rex_url::backendPage('issue_tracker/issues/list', ['issue_id' => $issue->getId()], false));
        exit;
    } else {
        echo rex_view::error($package->i18n('issue_tracker_issue_save_error'));
    }
    } // Ende else (Pflichtfeld-Validierung)
}

// Kommentar hinzufügen
if (!$isNew && rex_post('add_comment', 'int', 0) === 1 && \FriendsOfREDAXO\IssueTracker\UiHelper::csrfCheck()) {
    $comment = new Comment();
    $comment->setIssueId($issue->getId());
    $comment->setComment(rex_post('comment', 'string', ''));
    $comment->setIsInternal(rex_post('is_internal', 'bool', false) && \FriendsOfREDAXO\IssueTracker\PermissionService::canCreateInternalComments());
    $comment->setCreatedBy($currentUser->getId());
    
    if ($comment->save()) {
        NotificationService::notifyNewComment($comment, $issue);
        echo rex_view::success($package->i18n('issue_tracker_comment_added'));
    }
}

// Verfügbare Tags
$allTags = Tag::getAll();

// Verfügbare User (alle aktiven Benutzer)
$userSql = rex_sql::factory();
$userSql->setQuery('
    SELECT id, name, login
    FROM ' . rex::getTable('user') . ' 
    WHERE status = 1
    ORDER BY name
');
$users = [];
$mentionUsers = [];
foreach ($userSql as $row) {
    $user = rex_user::get((int) $row->getValue('id'));
    if (!$user) {
        continue;
    }

    $hasIssueAccess = $user->isAdmin()
        || $user->hasPerm('issue_tracker[]')
        || $user->hasPerm('issue_tracker[issuer]')
        || $user->hasPerm('issue_tracker[issue_manager]');

    if (!$hasIssueAccess) {
        continue;
    }

    $userId = (int) $row->getValue('id');
    $login = trim((string) $row->getValue('login'));
    $displayName = trim((string) $row->getValue('name'));

    if ('' === $displayName) {
        $displayName = '' !== $login ? $login : 'User #' . $userId;
    }

    $users[$userId] = $displayName;
    $mentionUsers[] = ['login' => $login, 'name' => $displayName];
}

// Verfügbare Add
$addons = [];
foreach (rex_addon::getAvailableAddons() as $addon) {
    $pageProp = $addon->getProperty('page');
    $title = $addon->getName();
    if (is_array($pageProp) && isset($pageProp['title'])) {
        $title = $pageProp['title'];
    }
    $addons[$addon->getName()] = $title;
}

// Verfügbare Projekte (nur wo User schreiben darf)
$allProjects = Project::getAll($currentUser->getId());
$projects = [];
foreach ($allProjects as $proj) {
    if ($proj->canWrite($currentUser->getId())) {
        $projects[$proj->getId()] = $proj->getName();
    }
}

// Fragment ausgeben
$fragment = new rex_fragment();
$fragment->setVar('issue', $issue);
$fragment->setVar('isNew', $isNew);
$fragment->setVar('categories', $categories);
$fragment->setVar('statuses', $statuses);
$fragment->setVar('priorities', $priorities);
$fragment->setVar('allTags', $allTags);
$fragment->setVar('users', $users);
$fragment->setVar('mentionUsers', $mentionUsers);
$fragment->setVar('addons', $addons);
$fragment->setVar('projects', $projects);
echo $fragment->parse('issue_tracker_form.php');
