<?php

namespace moqo\flipbook\elements\db;

use craft\elements\db\ElementQuery;
use craft\helpers\Db;

/**
 * @method \moqo\flipbook\elements\Flipbook[]|array all($db = null)
 * @method \moqo\flipbook\elements\Flipbook|array|null one($db = null)
 */
class FlipbookQuery extends ElementQuery
{
    public mixed $assetId = null;
    public mixed $remoteId = null;
    public mixed $remoteStatus = null;

    public function assetId(mixed $value): static
    {
        $this->assetId = $value;

        return $this;
    }

    public function remoteId(mixed $value): static
    {
        $this->remoteId = $value;

        return $this;
    }

    /** Filter on the conversion status on the service: queued, processing, ready or failed. */
    public function remoteStatus(mixed $value): static
    {
        $this->remoteStatus = $value;

        return $this;
    }

    protected function beforePrepare(): bool
    {
        $this->joinElementTable('flipbook_flipbooks');

        $this->query->select([
            'flipbook_flipbooks.assetId',
            'flipbook_flipbooks.remoteId',
            'flipbook_flipbooks.remoteStatus',
            'flipbook_flipbooks.remoteVersion',
            'flipbook_flipbooks.pageCount',
            'flipbook_flipbooks.features',
            'flipbook_flipbooks.branding',
            'flipbook_flipbooks.urls',
            'flipbook_flipbooks.hotspots',
            'flipbook_flipbooks.password',
            'flipbook_flipbooks.error',
            'flipbook_flipbooks.syncedAt',
            'flipbook_flipbooks.views',
            'flipbook_flipbooks.uniqueVisitors',
            'flipbook_flipbooks.interactions',
            'flipbook_flipbooks.downloads',
        ]);

        if ($this->assetId !== null) {
            $this->subQuery->andWhere(Db::parseNumericParam('flipbook_flipbooks.assetId', $this->assetId));
        }
        if ($this->remoteId !== null) {
            $this->subQuery->andWhere(Db::parseParam('flipbook_flipbooks.remoteId', $this->remoteId));
        }
        if ($this->remoteStatus !== null) {
            $this->subQuery->andWhere(Db::parseParam('flipbook_flipbooks.remoteStatus', $this->remoteStatus));
        }

        return parent::beforePrepare();
    }
}
