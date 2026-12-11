<?php

namespace moqo\flipbook\services;

use Craft;
use craft\base\Component;
use craft\helpers\DateTimeHelper;
use craft\helpers\Db;
use craft\helpers\Html;
use craft\helpers\Json;
use craft\helpers\Template;
use moqo\flipbook\elements\Flipbook;
use moqo\flipbook\Plugin;
use RuntimeException;
use Twig\Markup;

class Flipbooks extends Component
{
    /** Passes analytics events from flipbooks in iframes on to this page's GTM / GA4 / Matomo / Plausible. */
    private const FRAME_LISTENER_JS = <<<'JS'
window.addEventListener('message', function (e) {
    var d = e.data;
    if (!d || d.source !== 'moqo-flipbook') { return; }
    if (d.type === 'context') {
        // The framed flipbook asks on which page it is shown and where the visitor came from (statistics).
        try { e.source.postMessage({ source: 'moqo-flipbook-host', type: 'context', url: location.href.split(/[?#]/)[0], referrer: document.referrer }, '*'); } catch (err) {}
        return;
    }
    if (typeof d.event !== 'string') { return; }
    var p = d.params || {}, w = window;
    try {
        if (w.google_tag_manager || (Array.isArray(w.dataLayer) && typeof w.gtag !== 'function')) {
            (w.dataLayer = w.dataLayer || []).push(Object.assign({ event: d.event }, p));
        } else if (typeof w.gtag === 'function') { w.gtag('event', d.event, p); }
        if (Array.isArray(w._paq)) { w._paq.push(['trackEvent', 'Flipbook', d.event.replace('flipbook_', ''), p.flipbook_title, p.page]); }
        if (typeof w.plausible === 'function') { w.plausible(d.event, { props: p }); }
        if (w.fathom && typeof w.fathom.trackEvent === 'function') { w.fathom.trackEvent(d.event); }
    } catch (err) {}
});
JS;

    /** Iframes with consent: the viewer script answers context, consent and analytics questions from the frames. */
    private const FRAME_CONSENT_JS = <<<'JS'
document.addEventListener('DOMContentLoaded', function () {
    if (window.MoqoFlipbook && window.MoqoFlipbook.listenToFrames) { window.MoqoFlipbook.listenToFrames(); }
});
JS;

    /**
     * Send the flipbook to the service: upload the PDF the first time, replace it when the asset changed,
     * and always push title, features and branding. Stores the result on the element (without re-saving it).
     */
    public function sync(Flipbook $flipbook, bool $pdfChanged): void
    {
        $api = Plugin::getInstance()->api;
        $payload = [
            'title' => $flipbook->title,
            'external_id' => 'craft:'.$flipbook->id,
            'active' => (bool) $flipbook->enabled,
            'settings' => $this->overrides($flipbook->features, Flipbook::FEATURES),
            'branding' => $this->overrides($flipbook->branding, Flipbook::BRANDING),
        ];
        // Only when it changed (or for a new upload): every new password invalidates the visitors' access.
        if ($flipbook->getIsProtected() && (! $flipbook->remoteId || $flipbook->passwordChanged)) {
            $payload['password'] = $flipbook->password;
        } elseif ($flipbook->passwordChanged && $flipbook->remoteId) {
            $payload['password'] = null;
        }

        try {
            if (! $flipbook->remoteId) {
                $asset = $flipbook->getAsset() ?? throw new RuntimeException(Craft::t('flipbook', 'Kies een PDF.'));
                $data = $this->withLocalCopy($asset, fn ($path) => $api->create($path, $asset->filename, array_filter($payload, fn ($v) => $v !== [])));
            } else {
                if ($pdfChanged) {
                    $asset = $flipbook->getAsset() ?? throw new RuntimeException(Craft::t('flipbook', 'Kies een PDF.'));
                    $this->withLocalCopy($asset, fn ($path) => $api->replace($flipbook->remoteId, $path, $asset->filename));
                }
                // Send every known key so cleared overrides (null) fall back to the account style on the service.
                $payload['settings'] = $this->overrides($flipbook->features, Flipbook::FEATURES, true);
                $payload['branding'] = $this->overrides($flipbook->branding, Flipbook::BRANDING, true);
                $payload['hotspots'] = array_values((array) $flipbook->hotspots);
                $data = $api->update($flipbook->remoteId, $payload);
            }
            if (! empty($data['id']) && $flipbook->hotspots && empty($data['hotspots'])) {
                // A new upload (or a restore): send the zones drawn earlier along.
                $data = $api->update($data['id'], ['hotspots' => array_values((array) $flipbook->hotspots)]);
            }
            $this->apply($flipbook, $data);
            $flipbook->error = null;
            $flipbook->passwordChanged = false;
        } catch (\Throwable $e) {
            $flipbook->error = $e->getMessage();
            $this->store($flipbook);
            throw $e;
        }

        $this->store($flipbook);
    }

    /** Colour pickers may send "0b3d5c", "#0b3d5c" or "##0b3d5c". */
    public static function color(mixed $value): ?string
    {
        $value = ltrim(trim((string) $value), '#');
        if ($value === '') {
            return null;
        }

        return $value === 'transparent' ? $value : '#'.strtolower($value);
    }

    /** Volumes can be remote (S3...): work on a temporary local copy and clean it up. */
    private function withLocalCopy(\craft\elements\Asset $asset, callable $fn): mixed
    {
        $path = $this->copyOfFile($asset);
        try {
            return $fn($path);
        } finally {
            @unlink($path);
        }
    }

    /**
     * Local copy of the PDF. Reads it through the volume first; when that fails (S3 or another remote
     * filesystem whose key or subfolder does not match), falls back to the asset's public URL.
     */
    private function copyOfFile(\craft\elements\Asset $asset): string
    {
        try {
            return $asset->getCopyOfFile();
        } catch (\Throwable $e) {
            $url = $asset->getUrl();
            if (! $url) {
                throw $e;
            }
            if (strpos($url, '//') === 0) {
                $url = 'https:'.$url;
            } elseif (strpos($url, '/') === 0) {
                $url = rtrim(Craft::$app->getSites()->getCurrentSite()->getBaseUrl(), '/').$url;
            }
            $path = Craft::$app->getPath()->getTempPath().DIRECTORY_SEPARATOR.uniqid('flipbook-', true).'.pdf';
            try {
                Craft::createGuzzleClient()->get($url, ['sink' => $path, 'timeout' => 120]);
            } catch (\Throwable $httpError) {
                @unlink($path);
                throw new \RuntimeException(Craft::t('flipbook', 'Kan het PDF-bestand niet lezen uit het volume ({volumeError}) en ook niet via de URL {url} ({urlError}).', [
                    'volumeError' => $e->getMessage(),
                    'url' => $url,
                    'urlError' => $httpError->getMessage(),
                ]), 0, $e);
            }
            Craft::warning('Flipbook: PDF via URL gehaald omdat het volume faalde: '.$e->getMessage(), __METHOD__);

            return $path;
        }
    }

    /** Copy views, visitors, interactions and downloads from the service (at most every 5 minutes). */
    public function refreshStats(bool $force = false): void
    {
        $cache = Craft::$app->getCache();
        if (! $force && $cache->get('flipbook-stats')) {
            return;
        }
        $cache->set('flipbook-stats', 1, 300);
        try {
            $totals = Plugin::getInstance()->api->stats();
        } catch (\Throwable $e) {
            Craft::warning('Flipbook-statistieken niet opgehaald: '.$e->getMessage(), __METHOD__);

            return;
        }
        $now = Db::prepareDateForDb(new \DateTime());
        foreach ($totals as $remoteId => $t) {
            Db::update('{{%flipbook_flipbooks}}', [
                'views' => (int) ($t['views'] ?? 0),
                'uniqueVisitors' => (int) ($t['unique_visitors'] ?? 0),
                'interactions' => (int) ($t['interactions'] ?? 0),
                'downloads' => (int) ($t['downloads'] ?? 0),
                'statsUpdatedAt' => $now,
            ], ['remoteId' => $remoteId], [], false);
        }
    }

    /** Fetch the current status from the service. */
    public function refresh(Flipbook $flipbook): void
    {
        if (! $flipbook->remoteId) {
            return;
        }
        $this->apply($flipbook, Plugin::getInstance()->api->get($flipbook->remoteId));
        $this->store($flipbook);
    }

    /** Refresh at most every 15 seconds while the service is still converting. */
    public function refreshIfBusy(Flipbook $flipbook): void
    {
        if (! $flipbook->remoteId || in_array($flipbook->remoteStatus, [Flipbook::STATUS_READY, Flipbook::STATUS_FAILED], true)) {
            return;
        }
        $cache = Craft::$app->getCache();
        $key = 'flipbook-refresh-'.$flipbook->id;
        if ($cache->get($key)) {
            return;
        }
        $cache->set($key, 1, 15);
        try {
            $this->refresh($flipbook);
        } catch (\Throwable $e) {
            Craft::warning('Flipbookstatus ophalen mislukt: '.$e->getMessage(), __METHOD__);
        }
    }

    /** Apply a webhook or API payload to the matching element. */
    public function applyRemote(array $data): ?Flipbook
    {
        if (empty($data['id'])) {
            return null;
        }
        $flipbook = Flipbook::find()->remoteId($data['id'])->status(null)->one();
        if ($flipbook) {
            $this->apply($flipbook, $data);
            $this->store($flipbook);
        }

        return $flipbook;
    }

    public function render(Flipbook $flipbook, array $options = []): Markup
    {
        $this->refreshIfBusy($flipbook);
        $settings = Plugin::getInstance()->getSettings();
        $mode = $options['mode'] ?? $settings->defaultMode;

        if (! $flipbook->getIsReady()) {
            $text = $flipbook->remoteStatus === Flipbook::STATUS_FAILED
                ? Craft::t('flipbook', 'Dit flipbook kon niet gemaakt worden.')
                : Craft::t('flipbook', 'Dit flipbook wordt nog klaargemaakt. Probeer het zo meteen opnieuw.');

            return Template::raw(Html::tag('div', Html::encode($text), ['class' => array_filter(['flipbook-pending', $options['class'] ?? null])]));
        }

        $consent = Plugin::getInstance()->privacy->consentRequired();

        if ($mode === 'iframe') {
            $view = Craft::$app->getView();
            if ($consent) {
                // The framed flipbook asks this page for consent: the viewer script recognises the cookie banners.
                $view->registerJsFile(Plugin::getInstance()->api->viewerScriptUrl(), ['defer' => true], 'moqo-flipbook');
                $view->registerJs(self::FRAME_CONSENT_JS, \yii\web\View::POS_END, 'moqo-flipbook-listener');
            } else {
                $view->registerJs(self::FRAME_LISTENER_JS, \yii\web\View::POS_END, 'moqo-flipbook-listener');
            }
            $style = 'width:100%;border:0;'.(isset($options['height']) ? 'height:'.$options['height'] : 'aspect-ratio:'.$this->aspectRatio($flipbook));
            // Version in the URL: a changed style or PDF shows without a hard refresh.
            $version = substr(md5(Json::encode([$flipbook->remoteVersion, $flipbook->features, $flipbook->branding, $flipbook->dateUpdated ? $flipbook->dateUpdated->getTimestamp() : null])), 0, 8);
            $src = $flipbook->getEmbedUrl().'?v='.$version.($consent ? '&consent=1' : '').(isset($options['page']) ? '#p='.(int) $options['page'] : '');

            return Template::raw(Html::tag('iframe', '', [
                'src' => $src,
                'title' => $flipbook->title,
                'style' => $style,
                'class' => $options['class'] ?? null,
                'allow' => 'fullscreen',
                'allowfullscreen' => true,
                'loading' => 'lazy',
                'data-nosnippet' => true,
            ]));
        }

        $view = Craft::$app->getView();
        $view->registerJsFile(Plugin::getInstance()->api->viewerScriptUrl(), ['defer' => true], 'moqo-flipbook');

        return Template::raw(Html::tag('moqo-flipbook', '', array_filter([
            'src' => $flipbook->getManifestUrl(),
            'class' => $options['class'] ?? null,
            'page' => isset($options['page']) ? (int) $options['page'] : null,
            'height' => $options['height'] ?? null,
            'fit' => ! empty($options['fit']) ? true : null,
            'deeplink' => ! empty($options['deeplink']) ? true : null,
            'data-nosnippet' => true,
            'consent' => $consent ? true : null,
            'download-url' => $flipbook->getIsProtected() ? null : $flipbook->getDownloadUrl(),
        ], fn ($v) => $v !== null)));
    }

    private function aspectRatio(Flipbook $flipbook): string
    {
        if (preg_match('/aspect-ratio:([^;"]+)/', $flipbook->urls['embed_code'] ?? '', $m)) {
            return trim($m[1]);
        }

        return '4 / 3';
    }

    /** Keep only known keys; with $includeNulls every key is sent (null resets on the service). */
    private function overrides(array $values, array $keys, bool $includeNulls = false): array
    {
        $out = [];
        foreach ($keys as $key) {
            $value = $values[$key] ?? null;
            if ($value !== null && $value !== '') {
                $out[$key] = $value;
            } elseif ($includeNulls) {
                $out[$key] = null;
            }
        }

        return $out;
    }

    private function apply(Flipbook $flipbook, array $data): void
    {
        if (! $data) {
            return;
        }
        $flipbook->remoteId = $data['id'] ?? $flipbook->remoteId;
        $flipbook->remoteStatus = $data['status'] ?? $flipbook->remoteStatus;
        $flipbook->remoteVersion = $data['version'] ?? $flipbook->remoteVersion;
        $flipbook->pageCount = $data['page_count'] ?? $flipbook->pageCount;
        $flipbook->error = $data['error'] ?? null;
        if (isset($data['urls'])) {
            $flipbook->urls = array_merge($data['urls'], ['embed_code' => $data['embed_code'] ?? null]);
        }
        $flipbook->syncedAt = DateTimeHelper::now();
    }

    private function store(Flipbook $flipbook): void
    {
        if (! $flipbook->id) {
            return;
        }
        Db::update('{{%flipbook_flipbooks}}', [
            'remoteId' => $flipbook->remoteId,
            'remoteStatus' => $flipbook->remoteStatus,
            'remoteVersion' => $flipbook->remoteVersion,
            'pageCount' => $flipbook->pageCount,
            'urls' => $flipbook->urls,
            'error' => $flipbook->error,
            'syncedAt' => Db::prepareDateForDb($flipbook->syncedAt),
        ], ['id' => $flipbook->id]);
        Craft::$app->getElements()->invalidateCachesForElement($flipbook);
    }
}
