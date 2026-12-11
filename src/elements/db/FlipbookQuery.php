<?php

namespace moqo\flipbook\elements\db;

use craft\elements\db\ElementQuery;
use craft\helpers\Db;

class FlipbookQuery extends ElementQuery
{
    public $assetId;
    public $remoteId;
    public $remoteStatus;

    public function assetId($value)
    {
        $this->assetId = $value;

        return $this;
    }

    public function remoteId($value)
    {
        $this->remoteId = $value;

        return $this;
    }

    /** queued, processing, ready or failed */
    public function remoteStatus($value)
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
            $this->subQuery->andWhere(Db::parseParam('flipbook_flipbooks.assetId', $this->assetId));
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
