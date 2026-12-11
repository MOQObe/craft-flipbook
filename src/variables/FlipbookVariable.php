<?php

namespace moqo\flipbook\variables;

use moqo\flipbook\elements\db\FlipbookQuery;
use moqo\flipbook\elements\Flipbook;
use Twig\Markup;

/**
 * craft.flipbook
 *
 *     {% for book in craft.flipbook.flipbooks().remoteStatus('ready').all() %}...{% endfor %}
 *     {{ craft.flipbook.render(book, { mode: 'iframe' }) }}
 */
class FlipbookVariable
{
    public function flipbooks(array $criteria = []): FlipbookQuery
    {
        $query = Flipbook::find();
        \Craft::configure($query, $criteria);

        return $query;
    }

    /** Refresh the statistics from the service (cached for 5 minutes). */
    public function refreshStats(): void
    {
        \moqo\flipbook\Plugin::getInstance()->flipbooks->refreshStats();
    }

    /** URL of the viewer web component script. */
    public function viewerScriptUrl(): string
    {
        return \moqo\flipbook\Plugin::getInstance()->api->viewerScriptUrl();
    }

    /** The paragraph about flipbooks for the privacy statement (also inserted automatically on the chosen page). */
    public function privacyText(): Markup
    {
        return new Markup(\moqo\flipbook\Plugin::getInstance()->privacy->html(), 'UTF-8');
    }

    public function render(?Flipbook $flipbook, array $options = []): ?Markup
    {
        return $flipbook?->render($options);
    }
}
