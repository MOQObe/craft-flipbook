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

    /** URL of the viewer web component script. */
    public function viewerScriptUrl(): string
    {
        return \moqo\flipbook\Plugin::getInstance()->api->viewerScriptUrl();
    }

    public function render(?Flipbook $flipbook, array $options = []): ?Markup
    {
        return $flipbook?->render($options);
    }
}
