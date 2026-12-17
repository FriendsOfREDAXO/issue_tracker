<?php

/**
 * ContentRenderer – rendert Markdown-Inhalte mit erweiterten Features:
 * - Interaktive Checklisten (- [ ] / - [x])
 * - Issue-Referenzen (#42 → Link)
 * - /spent Zeiterfassung (Hilfs-Methoden)
 *
 * @package issue_tracker
 */

namespace FriendsOfREDAXO\IssueTracker;

class ContentRenderer
{
    /**
     * Rendert Markdown-Text mit interaktiven Checklisten und #Issue-Links.
     *
     * @param string $text       Roh-Markdown
     * @param int    $issueId    ID des aktuellen Issues (für Checklist-Toggle-URL)
     * @param int|null $commentId ID des Kommentars (null = Beschreibung)
     * @param bool     $interactive Checklisten umschaltbar (false = nur anzeigen, z. B. ohne Bearbeitungsrecht)
     * @param bool     $plain       Text ohne HTML darstellen (Texte von Review-Gästen)
     */
    public static function render(string $text, int $issueId, ?int $commentId = null, bool $interactive = true, bool $plain = false): string
    {
        // /spent-Befehl aus der Anzeige entfernen
        $displayText = self::stripSpentCommand($text);

        $html = \rex_markdown::factory()->parse($plain ? str_replace('<', '&lt;', $displayText) : $displayText);

        // keine Inline-Styles (Überlagerungen im Backend) und keine Bilder von fremden Servern (verraten, wer wann liest)
        $html = (string) preg_replace('#(<[a-z][a-z0-9]*\b[^>]*?)\s+style\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)#i', '$1', $html);
        $html = self::externalImagesAsLinks($html);

        // 1. #Issue-Referenzen verlinken (außerhalb von <code>/<pre>/<a>)
        $html = self::linkIssueRefs($html);

        // 2. Deaktivierte Checkboxen aus ParsedownExtra interaktiv machen
        $html = self::makeCheckboxesInteractive($html, $issueId, $commentId, $interactive);

        return $html;
    }

    /**
     * Private Nachricht: Markdown ohne HTML, einfache Zeilenumbrüche bleiben erhalten.
     * Nur Internetadressen, E-Mail und Backend-Seiten werden verlinkt, Bilder nur als Verweis ausgegeben
     * (sonst könnte ein fremder Server das Lesen der Nachricht mitbekommen).
     *
     * @param string $backend Adresse des Backends für E-Mails, dort brauchen Backend-Links die volle Adresse
     */
    public static function renderMessage(string $text, string $backend = ''): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", trim($text));
        // „#14 …“ am Zeilenanfang ist ein Verweis auf ein Thema, keine Überschrift
        $text = (string) preg_replace('/^(\s{0,3})#(?=\d)/m', '$1\\\\#', $text);
        $html = \rex_markdown::factory()->parse(str_replace('<', '&lt;', $text));

        // in Code kodiert Markdown selbst noch einmal
        $html = (string) preg_replace_callback('#<code[^>]*>.*?</code>#s', static fn (array $m): string => str_replace('&amp;lt;', '&lt;', $m[0]), $html);
        $html = (string) preg_replace_callback('#<img\b[^>]*>#i', static function (array $m): string {
            $src = preg_match('#\bsrc="(https?://[^"]+)"#i', $m[0], $s) ? $s[1] : '';
            $alt = preg_match('#\balt="([^"]*)"#i', $m[0], $a) ? $a[1] : '';
            if ('' === $src) {
                return $alt;
            }

            return '<a href="' . $src . '">' . ('' !== $alt ? $alt : $src) . '</a>';
        }, $html);
        $html = (string) preg_replace_callback('#<a href="([^"]*)"#', static function (array $m) use ($backend): string {
            if (str_starts_with($m[1], 'index.php?page=')) {
                return '<a href="' . $backend . $m[1] . '"';
            }
            if (preg_match('#^https?://#i', $m[1])) {
                return '<a href="' . $m[1] . '" target="_blank" rel="noopener noreferrer"';
            }

            return str_starts_with(strtolower($m[1]), 'mailto:') ? $m[0] : '<a';
        }, $html);

        return '' === $backend ? self::linkIssueRefs($html) : $html;
    }

    /** Klartext aus Markdown für Vorschauen */
    public static function plainText(string $text): string
    {
        $text = (string) preg_replace('/```.*?```/s', ' ', $text);
        $text = (string) preg_replace('/!?\[([^\]]*)\]\([^)]*\)/', '$1', $text);
        $text = (string) preg_replace('/^\s{0,3}(#{1,6}\s|>|[-*+]\s+\[[ xX]\]|[-*+]\s|\d+\.\s)\s*/m', '', $text);
        $text = str_replace(['**', '__', '`', '~~'], '', $text);
        $text = (string) preg_replace('/(?<![\w*])\*([^*\n]+)\*(?![\w*])/u', '$1', $text);

        return trim((string) preg_replace('/\s+/u', ' ', strip_tags($text)));
    }

    /** Bilder von anderen Servern nur als Link ausgeben; eigene (Pfad, index.php?…, gleiche Domain) bleiben */
    private static function externalImagesAsLinks(string $html): string
    {
        $ownHost = strtolower((string) parse_url((string) \rex::getServer(), PHP_URL_HOST));
        return (string) preg_replace_callback('#<img\b[^>]*>#i', static function (array $m) use ($ownHost): string {
            $src = preg_match('#\bsrc\s*=\s*"([^"]*)"#i', $m[0], $s) ? html_entity_decode($s[1], ENT_QUOTES) : '';
            $alt = preg_match('#\balt\s*=\s*"([^"]*)"#i', $m[0], $a) ? $a[1] : '';
            $host = strtolower((string) parse_url($src, PHP_URL_HOST));
            $external = '' !== $host || str_starts_with($src, '//') || (bool) preg_match('#^[a-z][a-z0-9+.-]*:#i', $src);
            if (!$external || ('' !== $ownHost && $host === $ownHost && preg_match('#^https?://#i', $src))) {
                return $m[0];
            }
            if (!preg_match('#^https?://#i', $src)) {
                return '' !== $alt ? $alt : '';
            }
            return '<a href="' . \rex_escape($src) . '" target="_blank" rel="noopener noreferrer">' . ('' !== $alt ? $alt : \rex_escape($src)) . '</a>';
        }, $html);
    }

    /**
     * Ersetzt #42 außerhalb von Code-Blöcken und Links mit Backend-Links (nur im Text, nie in Attributen).
     */
    private static function linkIssueRefs(string $html): string
    {
        // Trenne HTML-String in geschützte (code/pre/a, jedes Tag) und freie Segmente (Text)
        $parts = preg_split(
            '#(<(?:code|pre|a)\b[^>]*>.*?</(?:code|pre|a)>|<[^>]*>)#si',
            $html,
            -1,
            PREG_SPLIT_DELIM_CAPTURE
        );

        $result = '';
        foreach ($parts as $i => $part) {
            if ($i % 2 === 0) {
                // Freies Segment: #42 ersetzen – nur wenn von Nicht-Wortzeichen umgeben
                // (verhindert Treffer in foo#1 oder #1bar, aber matcht "fixes #42." oder "siehe #7")
                $result .= preg_replace_callback(
                    '/(?<![\w&])#(\d+)(?!\w)/',
                    static function (array $m): string {
                        $refId = (int) $m[1];
                        // false = rohe URL (mit &), rex_escape kodiert dann korrekt zu &amp; im href-Attribut
                        $url = \rex_url::backendPage('issue_tracker/issues/view', ['issue_id' => $refId], false);
                        return '<a href="' . \rex_escape($url) . '" class="it-issue-ref" title="Issue #' . $refId . '">#' . $refId . '</a>';
                    },
                    $part
                );
            } else {
                // Geschütztes Segment: unverändert
                $result .= $part;
            }
        }

        return $result;
    }

    /**
     * Ersetzt Checklist-Items aus ParsedownExtra (rendert `- [ ]` als `<li>[ ] ...</li>`)
     * mit interaktiven Formularen zum Umschalten.
     */
    private static function makeCheckboxesInteractive(string $html, int $issueId, ?int $commentId, bool $interactive = true): string
    {
        $source = $commentId !== null ? 'comment_' . $commentId : 'description';
        // rex_url::backendPage() gibt bereits HTML-kodierte URL zurück (mit &amp;) – kein rex_escape() nötig
        $url = \rex_url::backendPage('issue_tracker/issues/view', ['issue_id' => $issueId], false);
        $checklistIndex = 0;

        // ParsedownExtra rendert `- [ ] Task` als `<li>[ ] Task</li>` und `- [x] Done` als `<li>[x] Done</li>`
        return preg_replace_callback(
            '/<li>\s*\[([x ]?)\](.*?)<\/li>/si',
            static function (array $m) use ($url, $source, $interactive, &$checklistIndex): string {
                $checked = strtolower(trim($m[1])) === 'x';
                $labelHtml = trim($m[2]);
                $index = $checklistIndex++;

                // Ohne Recht zum Umschalten: nur anzeigen (der Server würde die Änderung ohnehin verwerfen)
                if (!$interactive) {
                    return '<li class="it-task-item"><input type="checkbox" disabled' . ($checked ? ' checked' : '')
                        . ' style="margin:0 4px 0 0;vertical-align:middle;"> ' . $labelHtml . '</li>';
                }

                return sprintf(
                    '<li class="it-task-item">'
                    . '<form method="post" action="%s" style="display:inline;margin:0 4px 0 0;">'
                    . '<input type="hidden" name="toggle_checklist" value="1">'
                    . '<input type="hidden" name="cl_source" value="%s">'
                    . '<input type="hidden" name="cl_index" value="%d">'
                    . '<input type="checkbox" %s data-it-autosubmit style="cursor:pointer;vertical-align:middle;"> %s'
                    . '</form>'
                    . '</li>',
                    \rex_escape($url),
                    \rex_escape($source),
                    $index,
                    $checked ? 'checked' : '',
                    $labelHtml
                );
            },
            $html
        ) ?? $html;
    }

    /**
     * Toggled ein Checklisten-Item per Index im Roh-Markdown.
     *
     * @param string $text  Roh-Markdown
     * @param int    $index 0-basierter Index des Items
     */
    public static function toggleChecklistItem(string $text, int $index): string
    {
        $count = -1;

        return preg_replace_callback(
            '/^(- \[)([x ])(\])/m',
            static function (array $m) use ($index, &$count): string {
                ++$count;
                if ($count === $index) {
                    $newState = $m[2] === 'x' ? ' ' : 'x';
                    return $m[1] . $newState . $m[3];
                }
                return $m[0];
            },
            $text
        ) ?? $text;
    }

    /**
     * Gibt Checklisten-Fortschritt zurück: ['total' => N, 'checked' => N]
     *
     * @return array{total: int, checked: int}
     */
    public static function getChecklistProgress(string $text): array
    {
        preg_match_all('/^- \[.\]/m', $text, $all);
        preg_match_all('/^- \[x\]/mi', $text, $checked);
        return [
            'total'   => count($all[0]),
            'checked' => count($checked[0]),
        ];
    }

    /**
     * Extrahiert die Zeitangabe aus einem /spent-Befehl in Minuten.
     * Unterstützt: /spent 2h, /spent 30m, /spent 1h 30m, /spent 1h30m, /spent 90min
     */
    public static function extractSpentMinutes(string $text): int
    {
        if (!preg_match('/\/spent\s+(.+?)(?:\n|$)/i', $text, $m)) {
            return 0;
        }

        $spentStr = trim($m[1]);
        $hours = 0;
        $mins = 0;

        if (preg_match('/(\d+)\s*(?:h|hr|hrs|std|hour|hours)/i', $spentStr, $hm)) {
            $hours = (int) $hm[1];
        }
        if (preg_match('/(\d+)\s*(?:m|min|mins|minute|minutes|minuten?)/i', $spentStr, $mm)) {
            $mins = (int) $mm[1];
        }

        // Fallback: reine Zahl ohne Einheit → Minuten
        if ($hours === 0 && $mins === 0 && preg_match('/^(\d+)$/', $spentStr, $nm)) {
            $mins = (int) $nm[1];
        }

        return $hours * 60 + $mins;
    }

    /**
     * Entfernt den /spent-Befehl aus dem Text (für Anzeige).
     */
    public static function stripSpentCommand(string $text): string
    {
        return trim(preg_replace('/^\/spent\s+[^\n]*\n?/m', '', $text));
    }

    /**
     * Formatiert Minuten leserlich als "1h 30m", "45m" oder "2h".
     */
    public static function formatMinutes(int $minutes): string
    {
        if ($minutes <= 0) {
            return '0m';
        }
        $hours = intdiv($minutes, 60);
        $mins  = $minutes % 60;
        if ($hours > 0 && $mins > 0) {
            return $hours . 'h ' . $mins . 'm';
        }
        if ($hours > 0) {
            return $hours . 'h';
        }
        return $mins . 'm';
    }
}
