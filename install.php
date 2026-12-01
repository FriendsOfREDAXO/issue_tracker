<?php

use FriendsOfREDAXO\IssueTracker\EmailTemplateService;

/**
 * Installation des Issue Tracker AddOns
 * Erstellt die benötigten Datenbanktabellen.
 *
 * @package issue_tracker
 */

// Upload-Verzeichnis erstellen (ohne .htaccess - wird über Media Manager ausgegeben)
$uploadDir = rex_path::addonData('issue_tracker', 'attachments');
if (!is_dir($uploadDir)) {
    rex_dir::create($uploadDir);
}

// Datenbank-Tabellen erstellen/aktualisieren
include __DIR__ . '/table_setup.php';

// Standard-Einstellungen: nur fehlende anlegen. Eine Reinstallation darf eigene Werte nie zurücksetzen.
$defaultSettings = [
    'categories' => json_encode(['Redaktion', 'Technik', 'AddOn', 'Support', 'Medien', 'Struktur']),
    'statuses' => json_encode([
        'open' => 'Offen',
        'in_progress' => 'In Arbeit',
        'planned' => 'Geplant',
        'info' => 'Info',
        'rejected' => 'Abgelehnt',
        'closed' => 'Erledigt',
    ]),
    'priorities' => json_encode([
        'low' => 'Niedrig',
        'normal' => 'Normal',
        'high' => 'Hoch',
        'urgent' => 'Dringend',
    ]),
    'email_enabled' => '1',
    'email_from_name' => 'REDAXO Issue Tracker',
    'email_from_address' => '',
    'reminder_cooldown_hours' => '24',
] + EmailTemplateService::getDefaultHtmlTemplates();

$existingSettings = array_column(rex_sql::factory()->getArray('SELECT setting_key FROM ' . rex::getTable('issue_tracker_settings')), 'setting_key');
foreach ($defaultSettings as $key => $value) {
    if (!in_array($key, $existingSettings, true)) {
        rex_sql::factory()
            ->setTable(rex::getTable('issue_tracker_settings'))
            ->setValue('setting_key', $key)
            ->setValue('setting_value', $value)
            ->insert();
    }
}

// Standard-Tags anlegen (Bug, Feature, Docs, Good Idea)
$defaultTagsList = [
    ['name' => 'Bug',       'color' => '#dc3545'],
    ['name' => 'Feature',   'color' => '#28a745'],
    ['name' => 'Docs',      'color' => '#17a2b8'],
    ['name' => 'Good Idea', 'color' => '#fd7e14'],
    ['name' => 'Info',      'color' => '#2a6aa8'],
];
foreach ($defaultTagsList as $tagData) {
    $tagCheck = rex_sql::factory();
    $tagCheck->setQuery('SELECT id FROM ' . rex::getTable('issue_tracker_tags') . ' WHERE name = ?', [$tagData['name']]);
    if ($tagCheck->getRows() === 0) {
        rex_sql::factory()
            ->setTable(rex::getTable('issue_tracker_tags'))
            ->setValue('name', $tagData['name'])
            ->setValue('color', $tagData['color'])
            ->setValue('created_at', date('Y-m-d H:i:s'))
            ->insert();
    }
}

// Media Manager Typen für Issue Tracker Attachments erstellen (falls Media Manager verfügbar)
if (rex_addon::get('media_manager')->isAvailable()) {
    // Prüfe ob Type bereits existiert
    $sql = rex_sql::factory();
    $sql->setQuery('SELECT id FROM ' . rex::getTable('media_manager_type') . ' WHERE name = ?', ['issue_tracker_attachment']);

    if (0 === $sql->getRows()) {
        // Media Manager Type erstellen
        $sql = rex_sql::factory();
        $sql->setTable(rex::getTable('media_manager_type'));
        $sql->setValue('name', 'issue_tracker_attachment');
        $sql->setValue('description', 'Issue Tracker Attachments - Original');
        $sql->setValue('status', 0); // 0 = normaler Type
        $sql->addGlobalCreateFields();
        $sql->addGlobalUpdateFields();
        $sql->insert();

        $typeId = $sql->getLastId();

        // Effect für Issue Tracker Attachments hinzufügen
        $sql = rex_sql::factory();
        $sql->setTable(rex::getTable('media_manager_type_effect'));
        $sql->setValue('type_id', $typeId);
        $sql->setValue('effect', 'issue_attachment');
        $sql->setValue('priority', 1);
        $sql->setValue('parameters', '{}');
        $sql->addGlobalCreateFields();
        $sql->addGlobalUpdateFields();
        $sql->insert();
    }

    // Thumbnail-Type für Issue Tracker Bilder
    $sql = rex_sql::factory();
    $sql->setQuery('SELECT id FROM ' . rex::getTable('media_manager_type') . ' WHERE name = ?', ['issue_tracker_thumbnail']);

    if (0 === $sql->getRows()) {
        // Media Manager Type erstellen
        $sql = rex_sql::factory();
        $sql->setTable(rex::getTable('media_manager_type'));
        $sql->setValue('name', 'issue_tracker_thumbnail');
        $sql->setValue('description', 'Issue Tracker Attachments - Thumbnail 200x200');
        $sql->setValue('status', 0);
        $sql->addGlobalCreateFields();
        $sql->addGlobalUpdateFields();
        $sql->insert();

        $typeId = $sql->getLastId();

        // Effect 1: Issue Attachment laden
        $sql = rex_sql::factory();
        $sql->setTable(rex::getTable('media_manager_type_effect'));
        $sql->setValue('type_id', $typeId);
        $sql->setValue('effect', 'issue_attachment');
        $sql->setValue('priority', 1);
        $sql->setValue('parameters', '{}');
        $sql->addGlobalCreateFields();
        $sql->addGlobalUpdateFields();
        $sql->insert();

        // Effect 2: Resize auf 200x200
        $sql = rex_sql::factory();
        $sql->setTable(rex::getTable('media_manager_type_effect'));
        $sql->setValue('type_id', $typeId);
        $sql->setValue('effect', 'resize');
        $sql->setValue('priority', 2);
        $sql->setValue('parameters', json_encode([
            'rex_effect_resize' => [
                'rex_effect_resize_width' => '200',
                'rex_effect_resize_height' => '200',
                'rex_effect_resize_style' => 'maximum',
                'rex_effect_resize_allow_enlarge' => 'not_enlarge',
            ],
        ]));
        $sql->addGlobalCreateFields();
        $sql->addGlobalUpdateFields();
        $sql->insert();
    }
}

// Review im Frontend: Kategorie „Review“ und neu erzeugte Inhalte (Slice-Marker für die Leiste)
$itCategories = rex_sql::factory()->getArray('SELECT setting_value FROM ' . rex::getTable('issue_tracker_settings') . ' WHERE setting_key = "categories"');
$itCategoryList = json_decode((string) ($itCategories[0]['setting_value'] ?? '[]'), true) ?: [];
if (!in_array('Review', $itCategoryList, true)) {
    $itCategoryList[] = 'Review';
    rex_sql::factory()->setTable(rex::getTable('issue_tracker_settings'))
        ->setValue('setting_key', 'categories')
        ->setValue('setting_value', json_encode($itCategoryList))
        ->insertOrUpdate();
}
rex_delete_cache();
