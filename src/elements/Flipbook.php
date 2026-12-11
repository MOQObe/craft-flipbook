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

    const FEATURES = ['navigation', 'search', 'fullscreen', 'zoom', 'download', 'single_page', 'cover', 'start_page', 'links'];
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
    /** @var array Interactive zones: page, x, y, w, h (fractions), type link|page|video, url, target, video, display, label. */
    public $hotspots = [];
    /** @var string|null Password in plain text (encrypted in the database). Empty = not protected. */
    public $password;
    /** @var bool Set when the password changed in this request, so the next sync sends it. */
    public $passwordChanged = false;
    /** @var string|null */
    public $error;
    /** @var mixed */
    public $syncedAt;

    /** @var int */
    public $views = 0;

    /** @var int */
    public $uniqueVisitors = 0;

    /** @var int */
    public $interactions = 0;

    /** @var int */
    public $downloads = 0;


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
        if (is_string($this->password) && strpos($this->password, 'enc:') === 0) {
            $plain = Craft::$app->getSecurity()->decryptByKey((string) base64_decode(substr($this->password, 4)));
            $this->password = $plain === false || $plain === '' ? null : $plain;
        }
        foreach (['features', 'branding', 'urls', 'hotspots'] as $attr) {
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

    protected static function defineActions(string $source = null): array
    {
        return [
            \craft\elements\actions\SetStatus::class,
            [
                'type' => \craft\elements\actions\Delete::class,
                'confirmationMessage' => Craft::t('flipbook', 'Weet je zeker dat je de geselecteerde flipbooks wilt verwijderen? Ze verdwijnen ook van de flipbookdienst.'),
                'successMessage' => Craft::t('flipbook', 'Flipbooks verwijderd.'),
            ],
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
            'views' => ['label' => Craft::t('flipbook', 'Weergaven')],
            'uniqueVisitors' => ['label' => Craft::t('flipbook', 'Unieke bezoekers')],
            'interactions' => ['label' => Craft::t('flipbook', 'Interacties')],
            'downloads' => ['label' => Craft::t('flipbook', 'Downloads')],
            'dateCreated' => ['label' => Craft::t('app', 'Date Created')],
            'dateUpdated' => ['label' => Craft::t('app', 'Date Updated')],
        ];
    }

    protected static function defineDefaultTableAttributes(string $source): array
    {
        return ['remoteStatus', 'views', 'uniqueVisitors', 'interactions', 'downloads', 'link', 'dateCreated'];
    }

    protected static function defineSortOptions(): array
    {
        return [
            'title' => Craft::t('app', 'Title'),
            'flipbook_flipbooks.views' => Craft::t('flipbook', 'Weergaven'),
            'flipbook_flipbooks.uniqueVisitors' => Craft::t('flipbook', 'Unieke bezoekers'),
            'flipbook_flipbooks.interactions' => Craft::t('flipbook', 'Interacties'),
            'flipbook_flipbooks.downloads' => Craft::t('flipbook', 'Downloads'),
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
            case 'views':
            case 'uniqueVisitors':
            case 'interactions':
            case 'downloads':
                return Craft::$app->getFormatter()->asInteger((int) $this->$attribute);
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

    public function getIsProtected(): bool
    {
        return $this->password !== null && $this->password !== '';
    }

    /** Manifest for previews in the CP: protected flipbooks get a temporary link from the service. */
    public function getPreviewManifestUrl(): ?string
    {
        if (! $this->getIsProtected() || ! $this->remoteId) {
            return $this->getManifestUrl();
        }
        $key = 'flipbook-preview-'.$this->id.'-'.md5((string) $this->password);
        $url = Craft::$app->getCache()->get($key);
        if (! $url) {
            try {
                $data = Plugin::getInstance()->api->get($this->remoteId);
                $url = $data['urls']['preview_manifest'] ?? null;
                if ($url) {
                    Craft::$app->getCache()->set($key, $url, 6 * 3600);
                }
            } catch (\Throwable $e) {
                Craft::warning($e->getMessage(), __METHOD__);
            }
        }

        return $url ?: $this->getManifestUrl();
    }

    private function encryptedPassword()
    {
        if (! $this->getIsProtected()) {
            return null;
        }

        return 'enc:'.base64_encode(Craft::$app->getSecurity()->encryptByKey((string) $this->password));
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
    /** Download of the PDF via this site; counted on the service. 404 when downloads are off for this flipbook. */
    public function getDownloadUrl(): string
    {
        return UrlHelper::siteUrl('flipbook-download/'.$this->id);
    }

    public function render(array $options = []): Markup
    {
        return Plugin::getInstance()->flipbooks->render($this, $options);
    }

    public function afterSave(bool $isNew)
    {
        if (! $this->propagating && ! $isNew && $this->remoteId && $this->wasEnabled !== null && $this->wasEnabled !== (bool) $this->enabled) {
            try {
                Plugin::getInstance()->api->update($this->remoteId, ['active' => (bool) $this->enabled]);
            } catch (\Throwable $e) {
                Craft::warning('Status van flipbook '.$this->id.' niet doorgegeven aan de dienst: '.$e->getMessage(), __METHOD__);
            }
        }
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
                'hotspots' => Json::encode(array_values((array) $this->hotspots)),
                'password' => $this->encryptedPassword(),
                'error' => $this->error,
                'syncedAt' => Db::prepareDateForDb($this->syncedAt),
            ], true, [], false);
        }

        parent::afterSave($isNew);
    }

    public function afterDelete()
    {
        // Gone from the CMS (also when moved to the trash) = gone from the service. Restoring uploads it again.
        if ($this->remoteId) {
            try {
                Plugin::getInstance()->api->delete($this->remoteId);
            } catch (\Throwable $e) {
                Craft::warning('Flipbook '.$this->remoteId.' kon niet verwijderd worden op de dienst: '.$e->getMessage(), __METHOD__);
            }
            Db::update('{{%flipbook_flipbooks}}', ['remoteId' => null, 'remoteStatus' => null, 'remoteVersion' => null, 'urls' => null], ['id' => $this->id], [], false);
            $this->remoteId = null;
            $this->remoteStatus = null;
        }

        parent::afterDelete();
    }

    public function afterRestore()
    {
        parent::afterRestore();
        try {
            Plugin::getInstance()->flipbooks->sync($this, true);
        } catch (\Throwable $e) {
            Craft::warning('Teruggezet flipbook '.$this->id.' kon niet opnieuw naar de dienst: '.$e->getMessage(), __METHOD__);
        }
    }

    /** @var bool|null enabled before this save, to push a status change to the service */
    private $wasEnabled;

    public function beforeSave(bool $isNew): bool
    {
        if (! $isNew && $this->id) {
            $this->wasEnabled = (bool) (new \craft\db\Query())->select('enabled')->from(\craft\db\Table::ELEMENTS)->where(['id' => $this->id])->scalar();
        }

        return parent::beforeSave($isNew);
    }
}
