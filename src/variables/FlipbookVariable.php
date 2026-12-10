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

    public function render($flipbook, array $options = [])
    {
        return $flipbook instanceof Flipbook ? $flipbook->render($options) : null;
    }
}
