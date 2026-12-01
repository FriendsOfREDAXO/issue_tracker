<?php

use FriendsOfREDAXO\IssueTracker\Announcement;

/**
 * Hinweis nach dem Login als gesehen merken (POST, nur für den angemeldeten Benutzer selbst).
 *
 * @package issue_tracker
 */
class rex_api_issue_tracker_announcement extends rex_api_function
{
    protected $published = false;

    public function execute()
    {
        rex_response::cleanOutputBuffers();
        $user = rex::getUser();
        $announcement = Announcement::get(rex_request('id', 'int', 0));
        if (!$user || !$announcement || 'post' !== rex_request_method() || !rex_csrf_token::factory('issue_tracker_announcement')->isValid()) {
            rex_response::setStatus(rex_response::HTTP_FORBIDDEN);
            rex_response::sendJson(['ok' => false]);
            exit;
        }
        // Wer sich als anderer Benutzer angemeldet hat, bestätigt nicht für ihn
        if (!rex::getImpersonator()) {
            $announcement->markSeen($user->getId());
        }
        rex_response::sendJson(['ok' => true]);
        exit;
    }
}
