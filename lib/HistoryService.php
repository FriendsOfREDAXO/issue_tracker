<?php

/**
 * History Service - Verwaltet Aktivitätsverlauf
 *
 * @package issue_tracker
 */

namespace FriendsOfREDAXO\IssueTracker;

use rex;
use rex_sql;
use rex_user;
use DateTime;

class HistoryService
{
    /**
     * Fügt einen History-Eintrag hinzu
     */
    public static function add(int $issueId, int $userId, string $action, ?string $field = null, $oldValue = null, $newValue = null): void
    {
        $sql = rex_sql::factory();
        $sql->setTable(rex::getTable('issue_tracker_history'));
        $sql->setValue('issue_id', $issueId);
        $sql->setValue('user_id', $userId);
        $sql->setValue('action', $action);
        $sql->setValue('field', $field);
        $sql->setValue('old_value', $oldValue !== null ? (string) $oldValue : null);
        $sql->setValue('new_value', $newValue !== null ? (string) $newValue : null);
        $sql->setValue('created_at', date('Y-m-d H:i:s'));
        $sql->insert();
    }

    /**
     * Gibt die History für ein Issue zurück
     */
    public static function getByIssue(int $issueId): array
    {
        $sql = rex_sql::factory();
        $sql->setQuery(
            'SELECT * FROM ' . rex::getTable('issue_tracker_history') . 
            ' WHERE issue_id = ? ORDER BY created_at DESC, id DESC',
            [$issueId]
        );

        $history = [];
        foreach ($sql as $row) {
            $history[] = [
                'id' => (int) $row->getValue('id'),
                'issue_id' => (int) $row->getValue('issue_id'),
                'user_id' => (int) $row->getValue('user_id'),
                'user' => rex_user::get((int) $row->getValue('user_id')),
                'action' => $row->getValue('action'),
                'field' => $row->getValue('field'),
                'old_value' => $row->getValue('old_value'),
                'new_value' => $row->getValue('new_value'),
                'created_at' => new DateTime($row->getValue('created_at')),
            ];
        }

        return $history;
    }

    /**
     * Trackt Änderungen an einem Issue
     */
    public static function trackChanges(Issue $oldIssue, Issue $newIssue, int $userId): void
    {
        $fields = [
            'title' => 'Titel',
            'description' => 'Beschreibung',
            'category' => 'Kategorie',
            'status' => 'Status',
            'priority' => 'Priorität',
            'assigned_user_id' => 'Zuweisung',
            'due_date' => 'Fälligkeit',
        ];

        foreach ($fields as $field => $label) {
            $oldValue = null;
            $newValue = null;

            switch ($field) {
                case 'title':
                    $oldValue = $oldIssue->getTitle();
                    $newValue = $newIssue->getTitle();
                    break;
                case 'description':
                    $oldValue = $oldIssue->getDescription();
                    $newValue = $newIssue->getDescription();
                    break;
                case 'category':
                    $oldValue = $oldIssue->getCategory();
                    $newValue = $newIssue->getCategory();
                    break;
                case 'status':
                    $oldValue = $oldIssue->getStatus();
                    $newValue = $newIssue->getStatus();
                    break;
                case 'priority':
                    $oldValue = $oldIssue->getPriority();
                    $newValue = $newIssue->getPriority();
                    break;
                case 'assigned_user_id':
                    $oldValue = $oldIssue->getAssignedUserId();
                    $newValue = $newIssue->getAssignedUserId();
                    // Usernamen anstelle von IDs
                    if ($oldValue) {
                        $user = rex_user::get($oldValue);
                        $oldValue = $user ? UiHelper::userName($user) : 'User #' . $oldValue;
                    }
                    if ($newValue) {
                        $user = rex_user::get($newValue);
                        $newValue = $user ? UiHelper::userName($user) : 'User #' . $newValue;
                    }
                    break;
                case 'due_date':
                    $oldValue = $oldIssue->getDueDate() ? $oldIssue->getDueDate()->format('d.m.Y') : null;
                    $newValue = $newIssue->getDueDate() ? $newIssue->getDueDate()->format('d.m.Y') : null;
                    break;
            }

            if ($oldValue != $newValue) {
                self::add(
                    $newIssue->getId(),
                    $userId,
                    'update',
                    $label,
                    $oldValue,
                    $newValue
                );
            }
        }
    }

    /**
     * Gespeicherten Wert als Klartext (Werte liegen teils bereits HTML-kodiert vor, sonst doppelt kodiert: „&amp;amp;“)
     */
    private static function plainText(string $value): string
    {
        return trim(html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    /**
     * Anzeige-Wert für Status/Priorität (z. B. „Erledigt“ statt „closed“), sonst der gespeicherte Wert
     */
    private static function valueLabel(?string $type, string $value): string
    {
        if ('' === $value) {
            return '—';
        }
        if (null !== $type && \rex_i18n::hasMsg('issue_tracker_' . $type . '_' . $value)) {
            return \rex_i18n::msg('issue_tracker_' . $type . '_' . $value);
        }
        return $value;
    }

    /**
     * Gibt einen formatierten History-Text zurück
     */
    public static function formatEntry(array $entry): string
    {
        $package = \rex_addon::get('issue_tracker');
        
        switch ($entry['action']) {
            case 'create':
                return $package->i18n('issue_tracker_history_created');
            
            case 'update':
            case 'updated': // Statuswechsel per Schnellauswahl bzw. Schließen per Kommentar
                if (!empty($entry['field'])) {
                    // Status und Priorität: Feld und Werte übersetzen (gespeichert als „Status“/„status“, Werte als Schlüssel)
                    $type = match (mb_strtolower((string) $entry['field'])) {
                        'status' => 'status',
                        'priorität', 'priority' => 'priority',
                        default => null,
                    };
                    // lange Texte (Beschreibung): nur Hinweis, Vorher/Nachher zum Aufklappen
                    if (in_array(mb_strtolower((string) $entry['field']), ['beschreibung', 'description'], true)) {
                        return \rex_escape($package->i18n('issue_tracker_history_description_changed'))
                            . '<details class="it-history-details"><summary>' . \rex_escape($package->i18n('issue_tracker_history_show_changes')) . '</summary>'
                            . '<p><strong>' . \rex_escape($package->i18n('issue_tracker_history_before')) . ':</strong><br>' . nl2br(\rex_escape(self::plainText((string) $entry['old_value']))) . '</p>'
                            . '<p><strong>' . \rex_escape($package->i18n('issue_tracker_history_after')) . ':</strong><br>' . nl2br(\rex_escape(self::plainText((string) $entry['new_value']))) . '</p>'
                            . '</details>';
                    }
                    $label = null !== $type ? $package->i18n('issue_tracker_' . $type) : (string) $entry['field'];
                    $old = self::valueLabel($type, self::plainText((string) $entry['old_value']));
                    $new = self::valueLabel($type, self::plainText((string) $entry['new_value']));
                    return sprintf(
                        '%s: <span class="text-muted">%s</span> → <strong>%s</strong>',
                        \rex_escape($label),
                        \rex_escape($old),
                        \rex_escape($new)
                    );
                }
                return $package->i18n('issue_tracker_history_updated');
            
            case 'comment':
            case 'commented':
                return $package->i18n('issue_tracker_history_commented');
            
            case 'close':
                return $package->i18n('issue_tracker_history_closed');
            
            case 'time_logged':
                $time = $entry['new_value'] ?: '?';
                return '<i class="rex-icon fa-clock-o"></i> ' . $package->i18n('issue_tracker_time_logged') . ': <strong>' . \rex_escape($time) . '</strong>';
            
            case 'referenced':
                $refId = $entry['new_value'] ?: '?';
                $url = \rex_url::backendPage('issue_tracker/issues/view', ['issue_id' => ltrim($refId, '#')]);
                return '<i class="rex-icon fa-link"></i> ' . $package->i18n('issue_tracker_referenced_in')
                    . ' <a href="' . \rex_escape($url) . '">' . \rex_escape($refId) . '</a>';
            
            case 'published':
                return $package->i18n('issue_tracker_history_published');

            case 'resent':
                return $package->i18n('issue_tracker_history_resent') . ' (' . (int) $entry['new_value'] . ')';
            default:
                return $entry['action'];
        }
    }
}
