<?php

namespace moqo\flipbook\controllers;

use Craft;
use craft\web\Controller;
use moqo\flipbook\Plugin;
use yii\web\BadRequestHttpException;
use yii\web\Response;

/**
 * Receives flipbook.ready / flipbook.failed from the service. Point the site's webhook_url on the service to
 * https://<site>/actions/flipbook/webhook and set the same secret in the plugin settings.
 */
class WebhookController extends Controller
{
    protected array|int|bool $allowAnonymous = ['index'];

    public $enableCsrfValidation = false;

    public function actionIndex(): Response
    {
        $this->requirePostRequest();
        $body = $this->request->getRawBody();
        $secret = Plugin::getInstance()->getSettings()->getWebhookSecret();

        if ($secret === '') {
            throw new BadRequestHttpException('Webhooks zijn niet ingesteld.');
        }
        $header = (string) $this->request->getHeaders()->get('X-Flipbook-Signature');
        if (! preg_match('/t=(\d+),v1=([a-f0-9]+)/', $header, $m)
            || abs(time() - (int) $m[1]) > 300
            || ! hash_equals(hash_hmac('sha256', $m[1].'.'.$body, $secret), $m[2])) {
            throw new BadRequestHttpException('Ongeldige handtekening.');
        }

        $payload = json_decode($body, true) ?: [];
        $flipbook = Plugin::getInstance()->flipbooks->applyRemote($payload['data'] ?? []);
        Craft::info('Flipbook-webhook '.($payload['event'] ?? '?').' voor '.($flipbook?->id ?? 'onbekend'), __METHOD__);

        return $this->asJson(['ok' => true]);
    }
}
