<?php

namespace moqo\flipbook\elements;

use Craft;
use craft\base\Element;
use craft\elements\Asset;
use craft\elements\User;
use craft\helpers\Db;
use craft\helpers\Html;
use craft\helpers\Json;
use craft\helpers\UrlHelper;
use moqo\flipbook\elements\db\FlipbookQuery;
use moqo\flipbook\Plugin;
use Twig\Markup;

/**
 * A flipbook made from a PDF asset. The PDF is converted and served by flipbook.moqo.be; this element keeps the
 * link (remoteId), the chosen features and branding overrides, and gives the flipbook its own URL per site.
 */
class Flipbook extends Element
{
    public const STATUS_QUEUED = 'queued';
    public const STATUS_PROCESSING = 'processing';
    public const STATUS_READY = 'ready';
    public const STATUS_FAILED = 'failed';

    /** Feature keys that can be set per flipbook (null = account default). */
    public const FEATURES = ['navigation', 'search', 'fullscreen', 'zoom', 'download', 'single_page', 'cover', 'start_page', 'links'];

    /** Branding keys that can be overridden per flipbook (null = account style). */
    public const BRANDING = ['background', 'toolbar', 'text', 'accent', 'line_width', 'icon_stroke', 'radius', 'font_family'];

    public ?int $assetId = null;
    public ?string $remoteId = null;
    public ?string $remoteStatus = null;
    public ?int $remoteVersion = null;
    public ?int $pageCount = null;
    /** @var array Overrides only (JSON string when loaded from the database, normalised in init()). */
    public mixed $features = [];
    /** @var array Overrides only. */
    public mixed $branding = [];
    /** @var array view, embed, manifest, cover, cover_thumb, embed_code */
    public mixed $urls = [];
    /** @var array Interactive zones: page, x, y, w, h (fractions), type link|page|video, url, target, video, display, label. */
    public mixed $hotspots = [];
    /** Password in plain text (encrypted in the database). Empty = not protected. */
    public ?string $password = null;
    /** Set when the password changed in this request, so the next sync sends it. */
    public bool $passwordChanged = false;
    public ?string $error = null;
    public mixed $syncedAt = null;
    public int $views = 0;
    public int $uniqueVisitors = 0;
    public int $interactions = 0;
    public int $downloads = 0;

    public static function displayName(): string
    {
        return Craft::t('flipbook', 'Flipbook');
    }

    public static function pluralDisplayName(): string
    {
        return Craft::t('flipbook', 'Flipbooks');
    }

    public static function refHandle(): ?string
    {
        return 'flipbook';
    }

    public static function hasTitles(): bool
    {
        return true;
    }

    /** Craft 4 keeps titles in the content table (ignored by Craft 5). */
    public static function hasContent(): bool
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

    public static function find(): FlipbookQuery
    {
        return new FlipbookQuery(static::class);
    }

    public function init(): void
    {
        parent::init();
        if (is_string($this->password) && strpos($this->password, 'enc:') === 0) {
            $plain = Craft::$app->getSecurity()->decryptByKey((string) base64_decode(substr($this->password, 4)));
            $this->password = $plain === false || $plain === '' ? null : $plain;
        }
        foreach (['features', 'branding', 'urls', 'hotspots'] as $attr) {
            // JSON columns come back as strings; older rows may be double-encoded.
            while (is_string($this->$attr)) {
                $this->$attr = Json::decodeIfJson($this->$attr);
                if (is_string($this->$attr) && ! str_starts_with(ltrim($this->$attr), '{') && ! str_starts_with(ltrim($this->$attr), '[')) {
                    $this->$attr = [];
                }
            }
            $this->$attr = (array) $this->$attr;
            $this->$attr ??= [];
        }
    }

    protected static function defineSources(string $context): array
    {
        return [
            ['key' => '*', 'label' => Craft::t('flipbook', 'Alle flipbooks'), 'defaultSort' => ['dateCreated', 'desc']],
            ['heading' => Craft::t('flipbook', 'Verwerking')],
            ['key' => 'status:ready', 'label' => Craft::t('flipbook', 'Klaar'), 'criteria' => ['remoteStatus' => self::STATUS_READY]],
            ['key' => 'status:busy', 'label' => Craft::t('flipbook', 'Bezig'), 'criteria' => ['remoteStatus' => [self::STATUS_QUEUED, self::STATUS_PROCESSING]]],
            ['key' => 'status:failed', 'label' => Craft::t('flipbook', 'Mislukt'), 'criteria' => ['remoteStatus' => self::STATUS_FAILED]],
        ];
    }

    protected static function defineActions(string $source): array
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
            'dateCreated' => Craft::t('app', 'Date Created'),
            'dateUpdated' => Craft::t('app', 'Date Updated'),
        ];
    }

    /** Craft 5 */
    protected function attributeHtml(string $attribute): string
    {
        return $this->customAttributeHtml($attribute) ?? parent::attributeHtml($attribute);
    }

    /** Craft 4 */
    protected function tableAttributeHtml(string $attribute): string
    {
        return $this->customAttributeHtml($attribute) ?? parent::tableAttributeHtml($attribute);
    }

    private function customAttributeHtml(string $attribute): ?string
    {
        return match ($attribute) {
            'remoteStatus' => $this->statusLabelHtml(),
            'pageCount' => $this->pageCount ? (string) $this->pageCount : '',
            'views', 'uniqueVisitors', 'interactions', 'downloads' => Craft::$app->getFormatter()->asInteger((int) $this->$attribute),
            'asset' => ($asset = $this->getAsset()) ? Html::encode($asset->filename) : '',
            default => null,
        };
    }

    public function statusLabelHtml(): string
    {
        [$color, $label] = match ($this->remoteStatus) {
            self::STATUS_READY => ['green', Craft::t('flipbook', 'Klaar')],
            self::STATUS_FAILED => ['red', Craft::t('flipbook', 'Mislukt')],
            self::STATUS_QUEUED, self::STATUS_PROCESSING => ['orange', Craft::t('flipbook', 'Bezig')],
            default => ['', Craft::t('flipbook', 'Niet verstuurd')],
        };

        return Html::tag('span', '', ['class' => ['status', $color]]).Html::encode($label);
    }

    /** Craft 5 */
    protected function thumbUrl(int $size): ?string
    {
        return $this->urls['cover_thumb'] ?? null;
    }

    /** Craft 4 */
    public function getThumbUrl(int $size): ?string
    {
        return $this->urls['cover_thumb'] ?? null;
    }

    public function getUriFormat(): ?string
    {
        return Plugin::getInstance()->getSettings()->uriFormat ?: null;
    }

    protected function route(): array|string|null
    {
        if (! $this->enabled) {
            return null;
        }
        $template = Plugin::getInstance()->getSettings()->template ?: 'moqo-flipbook/_page';

        return ['flipbook/page/show', ['template' => $template, 'variables' => ['flipbook' => $this]]];
    }

    protected function cpEditUrl(): ?string
    {
        return UrlHelper::cpUrl('flipbook/'.$this->id);
    }

    public function getPostEditUrl(): ?string
    {
        return UrlHelper::cpUrl('flipbook');
    }

    public function canView(User $user): bool
    {
        return $user->can('flipbook-manage');
    }

    public function canSave(User $user): bool
    {
        return $user->can('flipbook-manage');
    }

    public function canDelete(User $user): bool
    {
        return $user->can('flipbook-manage');
    }

    public function canDuplicate(User $user): bool
    {
        return false;
    }

    public function getAsset(): ?Asset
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

    public function getCoverUrl(): ?string
    {
        return $this->urls['cover'] ?? null;
    }

    public function getViewUrl(): ?string
    {
        return $this->urls['view'] ?? null;
    }

    public function getEmbedUrl(): ?string
    {
        return $this->urls['embed'] ?? null;
    }

    public function getManifestUrl(): ?string
    {
        return $this->urls['manifest'] ?? null;
    }

    /**
     * Render the flipbook.
     *
     *     {{ flipbook.render() }}
     *     {{ flipbook.render({ mode: 'iframe' }) }}
     *     {{ flipbook.render({ height: '80vh', page: 3, class: 'my-book' }) }}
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

    public function afterSave(bool $isNew): void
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
                'features' => $this->features,
                'branding' => $this->branding,
                'urls' => $this->urls,
                'hotspots' => array_values((array) $this->hotspots),
                'password' => $this->encryptedPassword(),
                'error' => $this->error,
                'syncedAt' => Db::prepareDateForDb($this->syncedAt),
            ]);
        }

        parent::afterSave($isNew);
    }

    public function afterDelete(): void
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

    public function afterRestore(): void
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
