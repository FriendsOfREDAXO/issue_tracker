<?php
/**
 * Druckübersicht einer Review-Runde: eigenständige HTML-Seite ohne Backend-Layout (als PDF speichern über den Browser)
 *
 * @var rex_fragment $this
 */

use FriendsOfREDAXO\IssueTracker\AppShell;
use FriendsOfREDAXO\IssueTracker\Review\Overview;

$package = rex_addon::get('issue_tracker');

/** @var \FriendsOfREDAXO\IssueTracker\Review\Round $round */
$round = $this->getVar('round');
/** @var list<array{title: string, url: string, notes: list<array{id: int, number: int, kind: string, text: string}>}> $sections */
$sections = $this->getVar('sections', []);
?>
<!doctype html>
<html lang="<?= rex_escape(rex_i18n::getLanguage()) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title><?= rex_escape($round->title) ?></title>
    <link rel="stylesheet" href="<?= rex_escape(AppShell::assetUrl('css/it-review-overview.css')) ?>">
</head>
<body>
    <header>
        <button type="button" id="it-print"><?= $package->i18n('issue_tracker_review_overview_print') ?></button>
        <h1><?= rex_escape($round->title) ?></h1>
        <?php if ('' !== $round->description): ?>
            <p><?= nl2br(rex_escape($round->description)) ?></p>
        <?php endif ?>
        <p class="date"><?= $package->i18n('issue_tracker_review_overview_date', rex_formatter::intlDate(time(), IntlDateFormatter::LONG)) ?></p>
    </header>
    <main>
        <?php if ([] === $sections): ?>
            <p><?= $package->i18n('issue_tracker_review_overview_empty') ?></p>
        <?php endif ?>
        <?php foreach ($sections as $section):
            $cards = '';
            $rest = '';
            foreach ($section['notes'] as $note) {
                $text = '<p><span class="number">' . $note['number'] . '</span> ' . nl2br(rex_escape($note['text'])) . '</p>';
                $shot = Overview::screenshot($note['id']);
                if (null !== $shot) {
                    $cards .= '<article><img src="' . $shot->getUrl() . '" alt="">' . $text . '</article>';
                } else {
                    $rest .= $text;
                }
            }
        ?>
            <section>
                <div class="head">
                    <h2><?= rex_escape($section['title']) ?></h2>
                    <a href="<?= rex_escape($section['url']) ?>"><?= $package->i18n('issue_tracker_review_overview_page') ?></a>
                </div>
                <?php if ('' !== $cards): ?>
                    <div class="cards"><?= $cards ?></div>
                <?php endif ?>
                <?php if ('' !== $rest): ?>
                    <div class="rest">
                        <h3><?= $package->i18n('issue_tracker_review_overview_without_picture') ?></h3>
                        <?= $rest ?>
                    </div>
                <?php endif ?>
            </section>
        <?php endforeach ?>
    </main>
    <script nonce="<?= rex_response::getNonce() ?>">
        document.getElementById('it-print').addEventListener('click', function () { window.print(); });
    </script>
</body>
</html>
