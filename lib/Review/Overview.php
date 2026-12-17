<?php

declare(strict_types=1);

namespace FriendsOfREDAXO\IssueTracker\Review;

use FriendsOfREDAXO\IssueTracker\Attachment;
use FriendsOfREDAXO\IssueTracker\Issue;

/**
 * Druckübersicht einer Runde: offene Anmerkungen nach Seiten, mit Nummer und Bildschirmausschnitt.
 *
 * @package issue_tracker
 */
final class Overview
{
    /**
     * Anmerkungen nach Seiten gruppieren. Die Nummern sind die der Marker auf der Seite (it-review.js): fortlaufend pro
     * Seite über alle Anmerkungen. Erledigte fehlen hier, ihre Nummer bleibt frei.
     *
     * @param list<array<string, mixed>> $items aus ReviewService::items()
     * @return list<array{title: string, url: string, notes: list<array{id: int, number: int, kind: string, text: string}>}>
     */
    public static function sections(array $items): array
    {
        $numbers = [];
        $sections = [];
        foreach ($items as $item) {
            $path = $item['page']['path'];
            $numbers[$path] = ($numbers[$path] ?? 0) + 1;
            if ($item['done']) {
                continue;
            }
            if (!isset($sections[$path])) {
                // Die Adresse schickt der Browser mit – nur http(s) oder einen Pfad verlinken
                $url = $item['page']['url'];
                $sections[$path] = [
                    'title' => '' !== $item['page']['title'] ? $item['page']['title'] : $path,
                    'url' => Issue::toAbsoluteUrl('' !== $url && Issue::isValidAffectedUrl($url) ? $url : $path),
                    'notes' => [],
                ];
            }
            $sections[$path]['notes'][] = [
                'id' => $item['id'],
                'number' => $numbers[$path],
                'kind' => $item['kind'],
                'text' => $item['text'],
            ];
        }
        return array_values($sections);
    }

    /** Bildschirmausschnitt, den die Review-Leiste zur Anmerkung gespeichert hat */
    public static function screenshot(int $issueId): ?Attachment
    {
        foreach (Attachment::getByIssue($issueId) as $attachment) {
            if (str_starts_with($attachment->getFilename(), 'review_') && $attachment->isImage() && $attachment->fileExists()) {
                return $attachment;
            }
        }
        return null;
    }
}
