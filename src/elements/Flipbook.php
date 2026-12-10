<?php

namespace moqo\flipbook\elements;

use Craft;
use craft\base\Element;
use craft\elements\Asset;
use craft\elements\db\ElementQueryInterface;
use craft\helpers\Db;
use craft\helpers\Html;
use craft\helpers\Json;
use craft\helpers\UrlHelper;
use moqo\flipbook\elements\db\FlipbookQuery;
use moqo\flipbook\Plugin;
use Twig\Markup;

/**
 * A flipbook made from a PDF asset (Craft 3 version). The PDF is converted and served by flipbook.moqo.be.
 */
class Flipbook extends Element
{
    const STATUS_QUEUED = 'queued';
    const STATUS_PROCESSING = 'processing';
    const STATUS_READY = 'ready';
    const STATUS_FAILED = 'failed';

    const FEATURES = ['navigation', 'search', 'fullscreen', 'zoom', 'download', 'single_page', 'cover', 'start_page'];
    const BRANDING = ['background', 'toolbar', 'text', 'accent', 'line_width', 'icon_stroke', 'radius', 'font_family'];

    /** @var int|null */
    public $assetId;
    /** @var string|null */
    public $remoteId;
    /** @var string|null */
    public $remoteStatus;
    /** @var int|null */
    public $remoteVersion;
    /** @var int|null */
    public $pageCount;
    /** @var array Overrides only. */
    public $features = [];
    /** @var array Overrides only. */
    public $branding = [];
    /** @var array view, embed, manifest, cover, cover_thumb, embed_code */
    public $urls = [];
    /** @var string|null */
    public $error;
    /** @var mixed */
    public $syncedAt;

    public static function displayName(): string
    {
        return Craft::t('flipbook', 'Flipbook');
    }

    public static function pluralDisplayName(): string
    {
        return Craft::t('flipbook', 'Flipbooks');
    }

    public static function refHandle()
    {
        return 'flipbook';
    }

    public static function hasContent(): bool
    {
        return true;
    }

    public static function hasTitles(): bool
    {
        return true;
    }

    public static function hasUris(): bool
    {
        return true;
    }

    public static function isLocalized(): bool
    {
        return true;
    }

    public static function hasStatuses(): bool
    {
        return true;
    }

    /** @return FlipbookQuery */
    public static function find(): ElementQueryInterface
    {
        return new FlipbookQuery(static::class);
    }

    public function init()
    {
        parent::init();
        foreach (['features', 'branding', 'urls'] as $attr) {
            $value = $this->$attr;
            // JSON columns come back as strings; values may be double-encoded.
            while (is_string($value)) {
                $decoded = Json::decodeIfJson($value);
                $value = $decoded === $value ? [] : $decoded;
            }
            $this->$attr = (array) $value;
        }
    }

    protected static function defineSources(string $context = null): array
    {
        return [
            ['key' => '*', 'label' => Craft::t('flipbook', 'Alle flipbooks'), 'defaultSort' => ['dateCreated', 'desc']],
            ['heading' => Craft::t('flipbook', 'Verwerking')],
            ['key' => 'status:ready', 'label' => Craft::t('flipbook', 'Klaar'), 'criteria' => ['remoteStatus' => self::STATUS_READY]],
            ['key' => 'status:busy', 'label' => Craft::t('flipbook', 'Bezig'), 'criteria' => ['remoteStatus' => [self::STATUS_QUEUED, self::STATUS_PROCESSING]]],
            ['key' => 'status:failed', 'label' => Craft::t('flipbook', 'Mislukt'), 'criteria' => ['remoteStatus' => self::STATUS_FAILED]],
        ];
    }

    protected static function defineTableAttributes(): array
    {
        return [
            'title' => ['label' => Craft::t('app', 'Title')],
            'remoteStatus' => ['label' => Craft::t('flipbook', 'Verwerking')],
            'pageCount' => ['label' => Craft::t('flipbook', "Pagina's")],
            'asset' => ['label' => Craft::t('flipbook', 'PDF')],
            'uri' => ['label' => Craft::t('app', 'URI')],
            'link' => ['label' => Craft::t('app', 'Link'), 'icon' => 'world'],
            'dateCreated' => ['label' => Craft::t('app', 'Date Created')],
            'dateUpdated' => ['label' => Craft::t('app', 'Date Updated')],
        ];
    }

    protected static function defineDefaultTableAttributes(string $source): array
    {
        return ['remoteStatus', 'pageCount', 'asset', 'link', 'dateCreated'];
    }

    protected static function defineSortOptions(): array
    {
        return [
            'title' => Craft::t('app', 'Title'),
            'elements.dateCreated' => Craft::t('app', 'Date Created'),
            'elements.dateUpdated' => Craft::t('app', 'Date Updated'),
        ];
    }

    protected function tableAttributeHtml(string $attribute): string
    {
        switch ($attribute) {
            case 'remoteStatus':
                return $this->statusLabelHtml();
            case 'pageCount':
                return $this->pageCount ? (string) $this->pageCount : '';
            case 'asset':
                $asset = $this->getAsset();

                return $asset ? Html::encode($asset->filename) : '';
        }

        return parent::tableAttributeHtml($attribute);
    }

    public function statusLabelHtml(): string
    {
        switch ($this->remoteStatus) {
            case self::STATUS_READY:
                $color = 'green';
                $label = Craft::t('flipbook', 'Klaar');
                break;
            case self::STATUS_FAILED:
                $color = 'red';
                $label = Craft::t('flipbook', 'Mislukt');
                break;
            case self::STATUS_QUEUED:
            case self::STATUS_PROCESSING:
                $color = 'orange';
                $label = Craft::t('flipbook', 'Bezig');
                break;
            default:
                $color = '';
                $label = Craft::t('flipbook', 'Niet verstuurd');
        }

        return Html::tag('span', '', ['class' => ['status', $color]]).Html::encode($label);
    }

    public function getThumbUrl(int $size)
    {
        return $this->urls['cover_thumb'] ?? null;
    }

    public function getUriFormat()
    {
        return Plugin::getInstance()->getSettings()->uriFormat ?: null;
    }

    protected function route()
    {
        if (! $this->enabled) {
            return null;
        }
        $template = Plugin::getInstance()->getSettings()->template ?: 'moqo-flipbook/_page';

        return ['flipbook/page/show', ['template' => $template, 'variables' => ['flipbook' => $this]]];
    }

    public function getIsEditable(): bool
    {
        return Craft::$app->getUser()->checkPermission('flipbook-manage');
    }

    public function getCpEditUrl()
    {
        return $this->id ? UrlHelper::cpUrl('flipbook/'.$this->id) : null;
    }

    /** @return Asset|null */
    public function getAsset()
    {
        return $this->assetId ? Craft::$app->getAssets()->getAssetById($this->assetId) : null;
    }

    public function getIsReady(): bool
    {
        return $this->remoteStatus === self::STATUS_READY;
    }

    public function getCoverUrl()
    {
        return $this->urls['cover'] ?? null;
    }

    public function getViewUrl()
    {
        return $this->urls['view'] ?? null;
    }

    public function getEmbedUrl()
    {
        return $this->urls['embed'] ?? null;
    }

    public function getManifestUrl()
    {
        return $this->urls['manifest'] ?? null;
    }

    /**
     *     {{ flipbook.render() }}
     *     {{ flipbook.render({ mode: 'iframe' }) }}
     */
    public function render(array $options = []): Markup
    {
        return Plugin::getInstance()->flipbooks->render($this, $options);
    }

    public function afterSave(bool $isNew)
    {
        if (! $this->propagating) {
            Db::upsert('{{%flipbook_flipbooks}}', [
                'id' => $this->id,
                'assetId' => $this->assetId,
                'remoteId' => $this->remoteId,
                'remoteStatus' => $this->remoteStatus,
                'remoteVersion' => $this->remoteVersion,
                'pageCount' => $this->pageCount,
                'features' => Json::encode($this->features ?: new \stdClass()),
                'branding' => Json::encode($this->branding ?: new \stdClass()),
                'urls' => Json::encode($this->urls ?: new \stdClass()),
                'error' => $this->error,
                'syncedAt' => Db::prepareDateForDb($this->syncedAt),
            ], true, [], false);
        }

        parent::afterSave($isNew);
    }

    public function afterDelete()
    {
        if ($this->hardDelete && $this->remoteId) {
            try {
                Plugin::getInstance()->api->delete($this->remoteId);
            } catch (\Throwable $e) {
                Craft::warning('Flipbook '.$this->remoteId.' kon niet verwijderd worden op de dienst: '.$e->getMessage(), __METHOD__);
            }
        }

        parent::afterDelete();
    }
}
