<?php

namespace moqo\flipbook\controllers;

use Craft;
use craft\web\Controller;
use moqo\flipbook\elements\Flipbook;
use moqo\flipbook\Plugin;
use moqo\flipbook\helpers\Bots;
use yii\web\ForbiddenHttpException;
use yii\web\NotFoundHttpException;
use yii\web\Response;

/** Renders a flipbook's own URL: never indexable, never served to AI crawlers. */
class PageController extends Controller
{
    protected array|int|bool $allowAnonymous = ['show', 'download'];

    public function actionShow(string $template, array $variables = []): Response
    {
        if (Bots::isAi($this->request->getUserAgent())) {
            throw new ForbiddenHttpException();
        }
        $response = $this->renderTemplate($template, $variables);
        $response->getHeaders()->set('X-Robots-Tag', Bots::ROBOTS_TAG);

        return $response;
    }

    /** The PDF of a flipbook, served by this site and counted on the service. */
    public function actionDownload(int $flipbookId): Response
    {
        if (Bots::isAi($this->request->getUserAgent())) {
            throw new ForbiddenHttpException();
        }
        $flipbook = Flipbook::find()->id($flipbookId)->one();
        $asset = $flipbook ? $flipbook->getAsset() : null;
        if (! $flipbook || ! $asset || ! $flipbook->remoteId || ! $flipbook->getIsReady() || $flipbook->getIsProtected()) {
            throw new NotFoundHttpException();
        }

        // ?nostats=1: the visitor gave no consent for statistics, so only check that downloading is allowed.
        $count = ! $this->request->getQueryParam('nostats');
        try {
            Plugin::getInstance()->api->event($flipbook->remoteId, 'download', $this->request->getUserIP(), $this->request->getUserAgent(), $count);
        } catch (\Throwable $e) {
            if ((int) $e->getCode() === 403) {
                throw new NotFoundHttpException(Craft::t('flipbook', 'Downloaden staat uit voor dit flipbook.'));
            }
            Craft::warning('Download van flipbook '.$flipbook->id.' niet geteld: '.$e->getMessage(), __METHOD__);
        }

        $this->response->getHeaders()->set('X-Robots-Tag', Bots::ROBOTS_TAG);
        try {
            $stream = $asset->getStream();
        } catch (\Throwable $e) {
            $url = $asset->getUrl();
            if (! $url) {
                throw new NotFoundHttpException();
            }

            return $this->redirect($url);
        }

        return $this->response->sendStreamAsFile($stream, $asset->getFilename(), ['mimeType' => 'application/pdf']);
    }
}
