<?php

namespace moqo\flipbook\variables;

use Craft;
use moqo\flipbook\elements\db\FlipbookQuery;
use moqo\flipbook\elements\Flipbook;

class FlipbookVariable
{
    public function flipbooks(array $criteria = []): FlipbookQuery
    {
        $query = Flipbook::find();
        Craft::configure($query, $criteria);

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

    public function render($flipbook, array $options = [])
    {
        return $flipbook instanceof Flipbook ? $flipbook->render($options) : null;
    }
}
