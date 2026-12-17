<?php

/**
 * Issue Tracker AddOn for REDAXO
 * 
 * @package issue_tracker
 */

// Media Manager Effect registrieren
if (rex_addon::get('media_manager')->isAvailable()) {
    rex_media_manager::addEffect('rex_effect_issue_attachment');

    // Anhänge nur für angemeldete Backend-Benutzer, die das Issue sehen dürfen – auch aus dem Cache des Media Managers
    // (der Effekt selbst läuft bei zwischengespeicherten Dateien nicht mehr)
    rex_extension::register('MEDIA_MANAGER_BEFORE_SEND', static function (): void {
        if (!in_array(rex_media_manager::getMediaType(), ['issue_tracker_attachment', 'issue_tracker_thumbnail'], true)) {
            return;
        }
        if (!\FriendsOfREDAXO\IssueTracker\Attachment::canDeliver(rex_media_manager::getMediaFile())) {
            rex_response::cleanOutputBuffers();
            rex_response::setStatus(rex_response::HTTP_FORBIDDEN);
            rex_response::sendContent('Forbidden');
            exit;
        }
        // Hochgeladene Dateien nie als aktive Inhalte im Backend-Ursprung ausführen: keine Skripte (Sandbox), kein
        // Erraten des Typs (Download statt Anzeige setzt der Effekt rex_effect_issue_attachment)
        $file = rex_media_manager::getMediaFile();
        $headers = ['X-Content-Type-Options' => 'nosniff'];
        if ('pdf' !== strtolower(pathinfo($file, PATHINFO_EXTENSION))) {
            // (Chrome zeigt PDFs in einer Sandbox nicht an; sein PDF-Betrachter führt keine Skripte im Backend-Ursprung aus)
            $headers['Content-Security-Policy'] = "sandbox; default-src 'none'; img-src 'self' data:; media-src 'self'; style-src 'unsafe-inline'";
        }
        foreach ($headers as $name => $value) {
            header($name . ': ' . $value);
            rex_response::setHeader($name, $value);
        }
    });
}

// Permissions registrieren
if (rex::isBackend() && rex::getUser()) {
    rex_perm::register('issue_tracker[]', null, rex_perm::OPTIONS);
    rex_perm::register('issue_tracker[issuer]', null, rex_perm::OPTIONS);
    rex_perm::register('issue_tracker[issue_manager]', null, rex_perm::OPTIONS);
    rex_perm::register('issue_tracker[reviews]', null, rex_perm::OPTIONS);
}

// Assets nur auf den Seiten des Issue Trackers einbinden
// (dieselben Adressen wie beim Nachladen in der Ebene, siehe AppShell::assetUrl – ein gemeinsamer Browser-Cache)
if (rex::isBackend() && rex::getUser() && 'issue_tracker' === rex_be_controller::getCurrentPagePart(1)) {
    $itApp = \FriendsOfREDAXO\IssueTracker\AppShell::isEnabled();
    foreach (\FriendsOfREDAXO\IssueTracker\AppShell::cssFiles() as $itFile) {
        if ($itApp || 'css/it-app.css' !== $itFile) {
            rex_view::addCssFile($this->getAssetsUrl($itFile));
        }
    }
    foreach (\FriendsOfREDAXO\IssueTracker\AppShell::jsFiles() as $itFile) {
        if ($itApp || 'js/it-app.js' !== $itFile) {
            rex_view::addJsFile($this->getAssetsUrl($itFile), [rex_view::JS_IMMUTABLE => true]);
        }
    }
    // Vollbild-App: Ebene und Fenster (gleiche Datei wie auf den übrigen Backend-Seiten)
    if ($itApp) {
        rex_view::addCssFile($this->getAssetsUrl('css/it-launcher.css'));
    }

    // Schriftgröße des Benutzers (90–140 %) als Klasse am body
    rex_extension::register('PAGE_BODY_ATTR', static function (rex_extension_point $ep) {
        $attr = $ep->getSubject();
        $userId = rex::requireUser()->getId();
        $scale = (int) rex_config::get('issue_tracker', 'font_scale_' . $userId, 100);
        if (in_array($scale, [90, 110, 120, 130, 140], true)) {
            $attr['class'][] = 'it-scale-' . $scale;
        }
        // Gespeicherte Spaltenbreiten (nur eigene CSS-Variablen)
        $cols = rex_config::get('issue_tracker', 'columns_' . $userId, []);
        if (is_array($cols) && isset($cols['mbx'], $cols['ml'])) {
            $attr['style'][] = '--it-col-mbx:' . (int) $cols['mbx'] . 'px;--it-col-ml:' . (int) $cols['ml'] . 'px;';
        }
        return $attr;
    });
}

// Vollbild-App: von jeder Backend-Seite aus öffnen (Hauptmenü + Knopf in der Kopfzeile), als Ebene über der Seite.
// Nur ein kleines Skript; Dateien und Inhalt der App lädt es erst beim Öffnen (bzw. vorab beim Zeigen auf den Knopf).
// Nicht auf der Anmeldeseite, in Popups, bei PJAX-Anfragen und im Issue Tracker selbst.
if (rex::isBackend() && rex::getUser() && \FriendsOfREDAXO\IssueTracker\AppShell::isEnabled()) {
    $itAddon = $this;
    rex_extension::register('PAGES_PREPARED', static function (rex_extension_point $ep) {
        $pages = $ep->getSubject();
        if (isset($pages['issue_tracker']) && $pages['issue_tracker'] instanceof rex_be_page) {
            // Klick im Hauptmenü öffnet die Ebene (it-launcher.js); ohne JavaScript führt der Link zur Seite
            $pages['issue_tracker']->setLinkAttr('data-it-app-open', '1');
            // Review-Runden: Admins, Issue-Manager und Benutzer mit dem Recht issue_tracker[reviews]
            if (!\FriendsOfREDAXO\IssueTracker\PermissionService::canUseReviews()) {
                $pages['issue_tracker']->getSubpage('reviews')?->setRequiredPermissions(['issue_tracker[issue_manager]']);
            }
        }
        return $pages;
    });
    rex_extension::register('PAGE_CHECKED', static function () use ($itAddon) {
        $current = rex_be_controller::getCurrentPageObject();
        if (!$current || 'issue_tracker' === rex_be_controller::getCurrentPagePart(1) || 'login' === rex_be_controller::getCurrentPage()
            || $current->isPopup() || !$current->hasLayout() || !$current->hasNavigation() || rex_request::isXmlHttpRequest() || rex_request::isPJAXRequest()
            || !\FriendsOfREDAXO\IssueTracker\AppShell::userCanOpen()) {
            return;
        }
        rex_view::addCssFile($itAddon->getAssetsUrl('css/it-launcher.css'));
        rex_view::addJsFile($itAddon->getAssetsUrl('js/it-launcher.js'), [rex_view::JS_IMMUTABLE => true]);
        rex_extension::register('META_NAVI', static function (rex_extension_point $ep) {
            $items = $ep->getSubject();
            array_unshift($items, \FriendsOfREDAXO\IssueTracker\AppShell::launcherItems());
            return $items;
        });
    });
}

// Hinweis nach dem Login: einmal je Benutzer, auf der ersten gewöhnlichen Backend-Seite (nicht in Popups, PJAX, Anmeldung)
if (rex::isBackend() && rex::getUser()) {
    $itAnnAddon = $this;
    rex_extension::register('PAGE_CHECKED', static function () use ($itAnnAddon) {
        $current = rex_be_controller::getCurrentPageObject();
        $user = rex::getUser();
        if (!$current || !$user || 'login' === rex_be_controller::getCurrentPage() || $current->isPopup() || !$current->hasLayout() || !$current->hasNavigation()
            || rex_request::isXmlHttpRequest() || rex_request::isPJAXRequest() || rex_get('rex-api-call', 'string', '') !== '') {
            return;
        }
        $announcement = \FriendsOfREDAXO\IssueTracker\Announcement::nextFor($user);
        // Auf dem Thema selbst gilt der Hinweis als gesehen
        if ($announcement && 'issue_tracker' === rex_be_controller::getCurrentPagePart(1) && rex_request('issue_id', 'int', 0) === $announcement->issueId) {
            if (!rex::getImpersonator()) {
                $announcement->markSeen($user->getId());
            }
            return;
        }
        if (!$announcement) {
            return;
        }
        rex_view::addCssFile($itAnnAddon->getAssetsUrl('css/it-announcement.css'));
        rex_view::addJsFile($itAnnAddon->getAssetsUrl('js/it-announcement.js'), [rex_view::JS_IMMUTABLE => true]);
        rex_extension::register('OUTPUT_FILTER', static function (rex_extension_point $ep) use ($announcement) {
            $html = (string) $ep->getSubject();
            $pos = strripos($html, '</body>');
            return false === $pos ? $html : substr_replace($html, $announcement->dialog(), $pos, 0);
        });
    });
}

// Benutzerdefinierten Menü-Titel setzen
if (rex::isBackend()) {
    rex_extension::register('PACKAGES_INCLUDED', static function () {
        $sql = rex_sql::factory();
        $sql->setQuery('SELECT setting_value FROM ' . rex::getTable('issue_tracker_settings') . ' WHERE setting_key = "menu_title"');
        
        if ($sql->getRows() > 0) {
            $customTitle = trim($sql->getValue('setting_value'));
            if ($customTitle !== '') {
                $addon = rex_addon::get('issue_tracker');
                $page = $addon->getProperty('page');
                if ($page) {
                    $page['title'] = $customTitle;
                    $addon->setProperty('page', $page);
                }
            }
        }
    }, rex_extension::EARLY);
}

// Nach erfolgreichem Login prüfen ob Token in der Session ist
if (rex::isBackend() && rex::getUser() && isset($_SESSION['issue_tracker_token'])) {
    $token = $_SESSION['issue_tracker_token'];
    unset($_SESSION['issue_tracker_token']);
    
    // Zum API-Call weiterleiten der den Token verarbeitet
    rex_response::sendRedirect(rex::getServer() . 'index.php?rex-api-call=issue_tracker_link&token=' . $token);
    exit;
}

// Ungelesene Nachrichten Badge in Navigation anzeigen
if (rex::isBackend() && rex::getUser()) {
    rex_extension::register('PAGE_TITLE', static function (rex_extension_point $ep) {
        // Das Badge sitzt in der Unternavigation des Issue Trackers – nur dort ausgeben (dort ist auch das Skript geladen)
        if ('issue_tracker' !== rex_be_controller::getCurrentPagePart(1)) {
            return;
        }
        $unreadCount = \FriendsOfREDAXO\IssueTracker\Message::getUnreadCount(rex::getUser()->getId());
        if ($unreadCount > 0) {
            // Badge setzt issue_tracker.js (kein Inline-Skript; CSS ist in issue_tracker.css)
            $ep->setSubject($ep->getSubject() . '<span hidden data-it-unread-badge="' . (int) $unreadCount . '" data-it-inbox-url="' . rex_escape(rex_url::backendPage('issue_tracker/issues/list', ['box' => 'inbox'], false)) . '"></span>');
        }
    });
}
// Review im Frontend: Leiste für eingeladene Gäste und Teilnehmer aktiver Runden
if (rex::isFrontend()) {
    \FriendsOfREDAXO\IssueTracker\Review\Frontend::boot();
}

// API-Funktionen registrieren
rex_api_function::register('issue_tracker_export', 'FriendsOfREDAXO\IssueTracker\rex_api_issue_tracker_export');