<?php

namespace moqo\flipbook\controllers;

use Craft;
use craft\web\Controller;
use moqo\flipbook\elements\Flipbook;
use moqo\flipbook\Plugin;
use yii\web\NotFoundHttpException;
use yii\web\Response;

/**
 * Editor for interactive zones on the pages: links, jumps to another page and videos (YouTube, Vimeo, MP4).
 * The zones are kept on the element (so a re-upload or restore keeps them) and sent to the service.
 */
class ZonesController extends Controller
{
    private const TYPES = ['link', 'page', 'video'];

    public function beforeAction($action): bool
    {
        if (! parent::beforeAction($action)) {
            return false;
        }
        $this->requirePermission('flipbook-manage');

        return true;
    }

    public function actionEdit(int $flipbookId): Response
    {
        $flipbook = $this->flipbook($flipbookId);

        return $this->renderTemplate('flipbook/flipbooks/_zones', [
            'flipbook' => $flipbook,
            'title' => Craft::t('flipbook', 'Interactieve zones: {title}', ['title' => $flipbook->title]),
        ]);
    }

    public function actionSave(): Response
    {
        $this->requirePostRequest();
        $this->requireAcceptsJson();
        $request = Craft::$app->getRequest();
        $flipbook = $this->flipbook((int) $request->getRequiredBodyParam('flipbookId'));

        $zones = $this->clean((array) $request->getBodyParam('zones', []), (int) $flipbook->pageCount);
        if (is_string($zones)) {
            return $this->asJson(['success' => false, 'message' => $zones]);
        }

        $flipbook->hotspots = $zones;
        if ($flipbook->remoteId) {
            try {
                $data = Plugin::getInstance()->api->update($flipbook->remoteId, ['hotspots' => $zones]);
                if (isset($data['hotspots'])) {
                    $flipbook->hotspots = $data['hotspots']; // with the ids the service gave new zones
                }
            } catch (\Throwable $e) {
                return $this->asJson(['success' => false, 'message' => $e->getMessage()]);
            }
        }
        Craft::$app->getElements()->saveElement($flipbook, false);

        return $this->asJson(['success' => true, 'zones' => $flipbook->hotspots, 'message' => Craft::t('flipbook', 'Zones bewaard.')]);
    }

    private function flipbook(int $id): Flipbook
    {
        $flipbook = Flipbook::find()->id($id)->status(null)->one();
        if (! $flipbook) {
            throw new NotFoundHttpException('Flipbook niet gevonden');
        }

        return $flipbook;
    }

    /** @return array|string Clean zones, or an error message. */
    private function clean(array $zones, int $pageCount)
    {
        $out = [];
        foreach (array_values($zones) as $i => $z) {
            if (! is_array($z)) {
                continue;
            }
            $n = $i + 1;
            $type = (string) ($z['type'] ?? '');
            $page = (int) ($z['page'] ?? 0);
            if (! in_array($type, self::TYPES, true) || $page < 1 || ($pageCount && $page > $pageCount)) {
                continue;
            }
            $x = max(0, min(1, (float) ($z['x'] ?? 0)));
            $y = max(0, min(1, (float) ($z['y'] ?? 0)));
            $w = min(1 - $x, max(0.005, (float) ($z['w'] ?? 0)));
            $h = min(1 - $y, max(0.005, (float) ($z['h'] ?? 0)));
            $zone = ['page' => $page, 'x' => round($x, 5), 'y' => round($y, 5), 'w' => round($w, 5), 'h' => round($h, 5), 'type' => $type];
            if (! empty($z['id'])) {
                $zone['id'] = substr(preg_replace('/[^A-Za-z0-9_-]/', '', (string) $z['id']), 0, 40);
            }
            $label = trim((string) ($z['label'] ?? ''));
            if ($label !== '') {
                $zone['label'] = mb_substr($label, 0, 255);
            }

            if ($type === 'link') {
                $url = $this->normalizeUrl((string) ($z['url'] ?? ''));
                if (! $url) {
                    return Craft::t('flipbook', 'Zone {n} (pagina {page}): vul een geldige link in (https://, mailto: of tel:).', ['n' => $n, 'page' => $page]);
                }
                $zone['url'] = $url;
                $zone['new_tab'] = ! isset($z['new_tab']) || filter_var($z['new_tab'], FILTER_VALIDATE_BOOLEAN);
            } elseif ($type === 'page') {
                $target = (int) ($z['target'] ?? 0);
                if ($target < 1 || ($pageCount && $target > $pageCount)) {
                    return Craft::t('flipbook', 'Zone {n} (pagina {page}): kies een pagina tussen 1 en {max}.', ['n' => $n, 'page' => $page, 'max' => $pageCount ?: '…']);
                }
                $zone['target'] = $target;
            } else {
                $video = trim((string) ($z['video'] ?? ''));
                if (! preg_match('#^https://#i', $video)) {
                    return Craft::t('flipbook', 'Zone {n} (pagina {page}): vul een video-URL in die met https:// begint (YouTube, Vimeo of een MP4-bestand).', ['n' => $n, 'page' => $page]);
                }
                $zone['video'] = $video;
                $zone['display'] = ($z['display'] ?? 'inline') === 'modal' ? 'modal' : 'inline';
            }
            $out[] = $zone;
        }

        return $out;
    }

    private function normalizeUrl(string $url): ?string
    {
        $url = trim($url);
        if ($url === '') {
            return null;
        }
        if (preg_match('/^[^\s@\/]+@[^\s@\/]+\.[a-z]{2,}$/i', $url)) {
            $url = 'mailto:'.$url;
        } elseif (preg_match('/^\+?[\d\s\/().-]{6,}$/', $url)) {
            $url = 'tel:'.preg_replace('/[^\d+]/', '', $url);
        } elseif (preg_match('/^www\.|^[a-z0-9-]+(\.[a-z0-9-]+)+(\/|$)/i', $url)) {
            $url = 'https://'.$url;
        }

        return preg_match('#^(https?://[^\s]+|mailto:[^\s]+|tel:\+?\d+)$#i', $url) && strlen($url) <= 2000 ? $url : null;
    }
}
