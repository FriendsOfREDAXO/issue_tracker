<?php

declare(strict_types=1);

namespace FriendsOfREDAXO\IssueTracker\Review;

use FriendsOfREDAXO\IssueTracker\Attachment;
use FriendsOfREDAXO\IssueTracker\Issue;
use rex;
use rex_addon;
use rex_yrewrite;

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
            // Groß-/Kleinschreibung egal wie beim Vergleich in der Datenbank (ReviewService::items() für eine Seite)
            $key = mb_strtolower($path);
            $numbers[$key] = ($numbers[$key] ?? 0) + 1;
            if ($item['done']) {
                continue;
            }
            if (!isset($sections[$key])) {
                $url = $item['page']['url'];
                $sections[$key] = [
                    'title' => '' !== $item['page']['title'] ? $item['page']['title'] : $path,
                    'url' => Issue::toAbsoluteUrl(self::isOwnUrl($url) ? $url : $path),
                    'notes' => [],
                ];
            }
            $sections[$key]['notes'][] = [
                'id' => $item['id'],
                'number' => $numbers[$key],
                'kind' => $item['kind'],
                'text' => $item['text'],
            ];
        }
        return array_values($sections);
    }

    /** Gehört die Adresse zu dieser Website (Pfad oder eigene Domain)? */
    private static function isOwnUrl(string $url): bool
    {
        if ('' === $url || !Issue::isValidAffectedUrl($url)) {
            return false;
        }
        if (str_starts_with($url, '/')) {
            return true;
        }
        $own = [rex::getServer(), 'http://' . ($_SERVER['HTTP_HOST'] ?? '')];
        if (rex_addon::get('yrewrite')->isAvailable()) {
            foreach (rex_yrewrite::getDomains() as $domain) {
                $own[] = $domain->getUrl();
            }
        }
        $host = static fn (string $u): string => strtolower((string) parse_url($u, PHP_URL_HOST));
        return in_array($host($url), array_filter(array_map($host, $own)), true);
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
