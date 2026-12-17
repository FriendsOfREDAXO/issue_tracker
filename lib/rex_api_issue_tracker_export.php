<?php

namespace FriendsOfREDAXO\IssueTracker;

use rex;
use rex_api_function;
use rex_response;
use rex_sql;
use rex_user;

/**
 * API für Issue-Export (CSV, PDF, etc.)
 * 
 * @package issue_tracker
 */
class rex_api_issue_tracker_export extends rex_api_function
{
    protected $published = false;

    public function execute(): never
    {
        // Gleiches Recht wie für die Themenliste
        $user = rex::getUser();
        if (null === $user || (!$user->isAdmin() && !$user->hasPerm('issue_tracker[]'))) {
            $this->sendError('Keine Berechtigung');
        }

        $exportFormat = rex_request('format', 'string', 'csv');
        
        if ($exportFormat === 'csv') {
            $this->exportCsv();
        }
        $this->sendError('Unbekanntes Export-Format');
    }

    private function exportCsv(): never
    {
        rex_response::cleanOutputBuffers();
        
        // Header für CSV Download
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="issues_' . date('Y-m-d_H-i-s') . '.csv"');
        
        // UTF-8 BOM für Excel
        echo "\xEF\xBB\xBF";
        
        // CSV Header
        $headers = [
            '#',
            'Titel',
            'Status',
            'Priorität',
            'Kategorie',
            'Tags',
            'Zugewiesen',
            'Ersteller',
            'Fälligkeitsdatum',
            'Domain',
            'Betroffene Seite',
        ];
        
        echo implode(',', array_map([$this, 'escapeCsv'], $headers)) . "\n";
        
        // Issues aus Session-Filtern laden
        $issues = $this->getFilteredIssues();
        
        foreach ($issues as $issue) {
            $assigned = '';
            if ($issue->getAssignedUserId()) {
                $assignedUser = rex_user::get($issue->getAssignedUserId());
                $assigned = $assignedUser ? UiHelper::userName($assignedUser) : '';
            }
            
            $creator = '';
            if ($issue->getCreatedBy()) {
                $creatorUser = rex_user::get($issue->getCreatedBy());
                $creator = $creatorUser ? UiHelper::userName($creatorUser) : '';
            }
            
            // Tags zusammensammeln
            $tags = [];
            foreach ($issue->getTags() as $tag) {
                $tags[] = $tag->getName();
            }
            $tagsString = implode('; ', $tags);
            
            // yrewrite Domain aus dem Issue auslesen
            $domainStr = '';
            $domainIds = $issue->getDomainIds();
            if (!empty($domainIds) && \rex_addon::exists('yrewrite') && \rex_addon::get('yrewrite')->isAvailable()) {
                $domainNames = [];
                foreach (\rex_yrewrite::getDomains() as $domainName => $domain) {
                    $domainId = method_exists($domain, 'getId') ? (int) $domain->getId() : null;
                    if ($domainId !== null && in_array($domainId, $domainIds, true)) {
                        $domainNames[] = \rex_escape($domainName);
                    }
                }
                $domainStr = implode('; ', $domainNames);
            }
            
            $row = [
                $issue->getId(),
                $issue->getTitle(),
                $issue->getStatus(),
                $issue->getPriority(),
                $issue->getCategory(),
                $tagsString,
                $assigned,
                $creator,
                $issue->getDueDate() ? $issue->getDueDate()->format('d.m.Y') : '',
                $domainStr,
                $issue->getAffectedPageSummary(),
            ];
            
            echo implode(',', array_map(fn ($value): string => $this->escapeCsv((string) $value), $row)) . "\n";
        }
        
        exit;
    }

    private function getFilteredIssues(): array
    {
        $sql = rex_sql::factory();
        $currentUser = rex::getUser();
        $userId = $currentUser->getId();
        
        // Filter aus Request
        $filterStatus = rex_request('filter_status', 'string', '');
        $filterCategory = rex_request('filter_category', 'string', '');
        $filterTag = rex_request('filter_tag', 'int', 0);
        $filterAssigned = rex_request('filter_assigned', 'int', 0);
        $filterProject = rex_request('filter_project', 'int', 0);
        $filterCreatedBy = rex_request('filter_created_by', 'int', 0);
        $search = rex_request('search', 'string', '');
        $sortColumn = rex_request('sort', 'string', 'created_at');
        $sortOrder = rex_request('order', 'string', 'desc');
        
        // Erlaubte Sortier-Spalten
        $allowedSortColumns = ['id', 'title', 'category', 'status', 'priority', 'assigned_user_id', 'due_date', 'created_at'];
        if (!in_array($sortColumn, $allowedSortColumns)) {
            $sortColumn = 'created_at';
        }
        $sortOrder = strtoupper($sortOrder) === 'ASC' ? 'ASC' : 'DESC';
        
        // Query aufbauen
        $where = [];
        $joins = '';
        
        // Status Filter
        if ($filterStatus === 'info') {
            $where[] = \FriendsOfREDAXO\IssueTracker\Issue::knowledgeCondition();
        } elseif ($filterStatus && $filterStatus !== '_all_') {
            $where[] = 'status = ' . $sql->escape($filterStatus);
        }
        
        // Kategorie Filter
        if ($filterCategory) {
            $where[] = 'category = ' . $sql->escape($filterCategory);
        }
        
        // Tag Filter
        if ($filterTag > 0) {
            $joins .= ' LEFT JOIN ' . rex::getTable('issue_tracker_issue_tags') . ' itt ON i.id = itt.issue_id';
            $where[] = 'itt.tag_id = ' . (int)$filterTag;
        }
        
        // Ersteller Filter
        if ($filterCreatedBy > 0) {
            $where[] = 'created_by = ' . (int)$filterCreatedBy;
        }
        
        if ($filterAssigned > 0) {
            $where[] = 'assigned_user_id = ' . (int) $filterAssigned;
        }
        if ($filterProject > 0) {
            $where[] = 'project_id = ' . (int) $filterProject;
        }

        // Text-Suche
        if ($search) {
            $search = $sql->escape('%' . $search . '%');
            $where[] = '(title LIKE ' . $search . ' OR description LIKE ' . $search . ')';
        }
        
        // Sichtbarkeits-Filter (private Issues)
        // wie PermissionService::canView(): private Themen nur für Admins/Manager, Ersteller und Zugewiesene
        $where[] = PermissionService::accessCondition('i');
        // Entwürfe nur für den Ersteller
        $where[] = Issue::draftCondition('i', (int) $userId);
        
        $whereClause = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';
        
        $query = '
            SELECT DISTINCT i.* 
            FROM ' . rex::getTable('issue_tracker_issues') . ' i
            ' . $joins . '
            ' . $whereClause . '
            ORDER BY ' . $sortColumn . ' ' . $sortOrder . '
        ';
        
        $sql->setQuery($query);
        
        $issues = [];
        foreach ($sql as $row) {
            $issues[] = Issue::get((int)$row->getValue('id'));
        }
        
        return $issues;
    }

    private function escapeCsv(string $value): string
    {
        // Formeln entschärfen (Excel/LibreOffice würden =, +, -, @ am Anfang ausführen)
        if ('' !== $value && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            $value = "'" . $value;
        }
        if (strpos($value, ',') !== false || strpos($value, '"') !== false || strpos($value, "\n") !== false) {
            return '"' . str_replace('"', '""', $value) . '"';
        }
        return $value;
    }

    private function sendError(string $message): never
    {
        rex_response::cleanOutputBuffers();
        rex_response::sendJson(['error' => $message]);
        exit;
    }
}
