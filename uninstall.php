<?php

/**
 * Deinstallation des Issue Tracker AddOns.
 *
 * Löscht alle Tabellen und Daten des AddOns.
 *
 * @package issue_tracker
 */

// Tabellen in umgekehrter Reihenfolge entfernen (wegen Foreign Keys)
// Zuerst Tabellen mit Foreign Keys auf andere Tabellen

// Hinweise nach dem Login
rex_sql_table::get(rex::getTable('issue_tracker_announcement_reads'))->drop();
rex_sql_table::get(rex::getTable('issue_tracker_issue_reads'))->drop();
rex_sql_table::get(rex::getTable('issue_tracker_announcements'))->drop();

// Review im Frontend
foreach (['review_hits', 'review_anchors', 'review_links', 'review_participants', 'review_rounds'] as $itTable) {
    rex_sql_table::get(rex::getTable('issue_tracker_' . $itTable))->drop();
}
// Inhalts-Cache enthält Abfragen der Review-Leiste (Slice-Marker) – neu erzeugen lassen
rex_delete_cache();

// Beobachter, Erinnerungen, Erwähnungen und Zeiterfassung
foreach (['watchers', 'reminders', 'mentions', 'time_entries'] as $itTable) {
    rex_sql_table::get(rex::getTable('issue_tracker_' . $itTable))->drop();
}

// Projekt-Mitglieder (FK auf projects)
rex_sql_table::get(rex::getTable('issue_tracker_project_users'))->drop();

// Gespeicherte Filter
rex_sql_table::get(rex::getTable('issue_tracker_saved_filters'))->drop();

// History (FK auf issues)
rex_sql_table::get(rex::getTable('issue_tracker_history'))->drop();

// E-Mail Tokens
rex_sql_table::get(rex::getTable('issue_tracker_email_tokens'))->drop();

// Attachments
rex_sql_table::get(rex::getTable('issue_tracker_attachments'))->drop();

// Issue-Tags Zuordnung (FK auf issues und tags)
rex_sql_table::get(rex::getTable('issue_tracker_issue_tags'))->drop();

// Kommentare (FK auf issues)
rex_sql_table::get(rex::getTable('issue_tracker_comments'))->drop();

// Tags
rex_sql_table::get(rex::getTable('issue_tracker_tags'))->drop();

// Benachrichtigungseinstellungen
rex_sql_table::get(rex::getTable('issue_tracker_notifications'))->drop();

// Nachrichten
rex_sql_table::get(rex::getTable('issue_tracker_messages'))->drop();

// Einstellungen
rex_sql_table::get(rex::getTable('issue_tracker_settings'))->drop();

// Issues (hat FK von project_id auf projects, aber nullable)
rex_sql_table::get(rex::getTable('issue_tracker_issues'))->drop();

// Projekte (zuletzt, da issues darauf verweisen könnte)
rex_sql_table::get(rex::getTable('issue_tracker_projects'))->drop();

// Gesamtes Data-Verzeichnis des AddOns entfernen (Attachments etc.)
$dataDir = rex_path::addonData('issue_tracker');
if (is_dir($dataDir)) {
    rex_dir::delete($dataDir);
}

// Media Manager Typen für Issue Tracker entfernen (falls Media Manager verfügbar)
if (rex_addon::get('media_manager')->isAvailable()) {
    $sql = rex_sql::factory();

    // Type "issue_tracker_attachment" löschen
    $sql->setQuery('SELECT id FROM ' . rex::getTable('media_manager_type') . ' WHERE name = ?', ['issue_tracker_attachment']);
    if ($sql->getRows() > 0) {
        $typeId = (int) $sql->getValue('id');

        // Cache löschen
        rex_media_manager::deleteCacheByType($typeId);

        // Effekte löschen
        $sql->setTable(rex::getTable('media_manager_type_effect'));
        $sql->setWhere(['type_id' => $typeId]);
        $sql->delete();

        // Type löschen
        $sql->setTable(rex::getTable('media_manager_type'));
        $sql->setWhere(['id' => $typeId]);
        $sql->delete();
    }

    // Type "issue_tracker_thumbnail" löschen
    $sql->setQuery('SELECT id FROM ' . rex::getTable('media_manager_type') . ' WHERE name = ?', ['issue_tracker_thumbnail']);
    if ($sql->getRows() > 0) {
        $typeId = (int) $sql->getValue('id');

        // Cache löschen
        rex_media_manager::deleteCacheByType($typeId);

        // Effekte löschen
        $sql->setTable(rex::getTable('media_manager_type_effect'));
        $sql->setWhere(['type_id' => $typeId]);
        $sql->delete();

        // Type löschen
        $sql->setTable(rex::getTable('media_manager_type'));
        $sql->setWhere(['id' => $typeId]);
        $sql->delete();
    }
}
