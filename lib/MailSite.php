<?php

/**
 * Kennzeichnung der Website in E-Mails: Titel und Domain für Kopf, Betreff und Absender.
 *
 * @package issue_tracker
 */

namespace FriendsOfREDAXO\IssueTracker;

use rex;
use rex_sql;

final class MailSite
{
    /** Vorbelegung des Absendernamens – wird durch die Website ersetzt, eigene Namen bleiben */
    private const DEFAULT_FROM_NAME = 'REDAXO Issue Tracker';

    /** Domain der Website ohne „www.“, z. B. „example.org“ */
    public static function domain(): string
    {
        $server = trim(rex::getServer());
        $host = parse_url(str_contains($server, '//') ? $server : 'https://' . $server, PHP_URL_HOST);

        return (string) preg_replace('/^www\./i', '', is_string($host) ? $host : '');
    }

    /** Titel der Website: Einstellung „Name dieser Website“, sonst der Name aus den REDAXO-Einstellungen */
    public static function title(): string
    {
        $title = self::setting('installation_name');
        if ('' === $title) {
            $title = trim((string) rex::getServerName());
        }

        return '' !== $title ? $title : self::domain();
    }

    /** Name des Bereichs (eigener Menütitel) */
    public static function trackerTitle(): string
    {
        $title = self::setting('menu_title');

        return '' !== $title ? $title : 'Issue Tracker';
    }

    /** Titel und Domain in einer Zeile, ohne Dopplung */
    public static function label(): string
    {
        $title = self::title();
        $domain = self::domain();
        if ('' === $domain || 0 === strcasecmp($title, $domain) || 0 === strcasecmp($title, 'www.' . $domain)) {
            return $title;
        }

        return $title . ' · ' . $domain;
    }

    /** Betreff mit vorangestellter Domain (ersatzweise Titel) */
    public static function subject(string $subject): string
    {
        $site = self::domain();
        $prefix = '[' . ('' !== $site ? $site : self::title()) . ']';

        return '[]' === $prefix || str_starts_with($subject, $prefix) ? $subject : $prefix . ' ' . $subject;
    }

    /** Absendername; leer = Absender aus den PHPMailer-Einstellungen verwenden */
    public static function fromName(): string
    {
        $name = self::setting('email_from_name');
        if (self::DEFAULT_FROM_NAME !== $name) {
            return $name;
        }
        $title = self::title();

        return '' !== $title ? $title . ' – ' . self::trackerTitle() : $name;
    }

    /** Kopfzeile mit Titel und Domain. Feste Farben inline, damit sie auch in Programmen ohne CSS-Unterstützung lesbar ist. */
    public static function header(): string
    {
        $title = self::title();
        $domain = self::domain();
        $second = [];
        if ('' !== $domain && 0 !== strcasecmp($title, $domain) && 0 !== strcasecmp($title, 'www.' . $domain)) {
            $second[] = '<a href="' . rex_escape(rex::getServer()) . '" style="color:#ffffff;text-decoration:underline;">' . rex_escape($domain) . '</a>';
        }
        $second[] = rex_escape(self::trackerTitle());

        return '<div class="email-header" style="background-color:#24405f;color:#ffffff;padding:24px 30px;text-align:left;">'
            . '<p style="margin:0;font-size:22px;line-height:1.3;font-weight:bold;color:#ffffff;">' . rex_escape($title) . '</p>'
            . '<p style="margin:6px 0 0;font-size:14px;line-height:1.4;color:#ffffff;">' . implode(' &middot; ', $second) . '</p>'
            . '</div>';
    }

    /** Reintext als HTML: Zeilenumbrüche bleiben, Adressen werden zu Links */
    public static function plain(string $text): string
    {
        $html = (string) preg_replace('#https?://[^\s<>"]+#', '<a href="$0">$0</a>', rex_escape(str_replace(["\r\n", "\r"], "\n", $text)));

        return '<p>' . str_replace("\n", '<br>', str_replace("\n\n", '</p><p>', $html)) . '</p>';
    }

    /**
     * Vollständige Adresse einer Backend-Seite (Mails brauchen die Domain).
     *
     * @param array<string, mixed> $params
     */
    public static function backendUrl(string $page, array $params = []): string
    {
        $host = (string) preg_replace('#^(https?://[^/]+).*$#i', '$1', rex::getServer());
        $path = rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/redaxo/index.php'))), '/');

        return $host . ('cli' !== PHP_SAPI && str_starts_with($path, '/') ? $path : '/redaxo') . '/index.php?' . http_build_query(['page' => $page] + $params, '', '&', PHP_QUERY_RFC3986);
    }

    /** Vollständiges HTML: eigene Vorlagen mit <body>, aber ohne unseren Kopf, bekommen ihn vorangestellt */
    public static function wrap(string $body, string $subject): string
    {
        if (!preg_match('/<!doctype html|<html[\s>]/i', $body)) {
            return EmailTemplateService::getHtmlWrapper($body, $subject);
        }
        if (str_contains($body, 'class="email-header"')) {
            return $body;
        }

        return (string) preg_replace_callback('/<body\b[^>]*>/i', static fn (array $m): string => $m[0] . self::header(), $body, 1);
    }

    /** Textfassung ohne Kopfbereich und Formatangaben, Links mit Adresse */
    public static function text(string $html): string
    {
        $text = (string) preg_replace('#<(head|style|script)\b.*?</\1>#is', '', $html);
        $text = (string) preg_replace_callback('#<a\b[^>]*href="([^"]*)"[^>]*>(.*?)</a>#is', static function (array $m): string {
            $label = trim(strip_tags($m[2]));
            $url = preg_replace('#^mailto:#i', '', $m[1]);

            return $label === $url || '' === $label ? $url : $label . ' (' . $url . ')';
        }, $text);
        $text = (string) preg_replace(['#</(p|h[1-6]|blockquote|table|ul|ol)>#i', '#<br\s*/?>|</(div|li|tr)>#i'], ["$0\n\n", "$0\n"], $text);
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = (string) preg_replace('/^[ \t]+|[ \t]+$/m', '', $text);

        return trim((string) preg_replace('/\n{3,}/', "\n\n", $text));
    }

    private static function setting(string $key): string
    {
        $sql = rex_sql::factory();
        $sql->setQuery('SELECT setting_value FROM ' . rex::getTable('issue_tracker_settings') . ' WHERE setting_key = ?', [$key]);

        return $sql->getRows() > 0 ? trim((string) $sql->getValue('setting_value')) : '';
    }
}
