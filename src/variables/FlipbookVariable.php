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

    /** The paragraph about flipbooks for the privacy statement (also inserted automatically on the chosen page). */
    public function privacyText(): \Twig\Markup
    {
        return new \Twig\Markup(\moqo\flipbook\Plugin::getInstance()->privacy->html(), 'UTF-8');
    }

    public function render($flipbook, array $options = [])
    {
        return $flipbook instanceof Flipbook ? $flipbook->render($options) : null;
    }
}
