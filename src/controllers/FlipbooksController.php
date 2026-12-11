<?php

namespace moqo\flipbook\controllers;

use Craft;
use craft\helpers\ElementHelper;
use craft\web\Controller;
use moqo\flipbook\elements\Flipbook;
use moqo\flipbook\Plugin;
use moqo\flipbook\services\Flipbooks;
use yii\web\NotFoundHttpException;
use yii\web\Response;

class FlipbooksController extends Controller
{
    public function beforeAction($action): bool
    {
        if (! parent::beforeAction($action)) {
            return false;
        }
        $this->requirePermission('flipbook-manage');

        return true;
    }

    public function actionEdit(int $flipbookId = null, Flipbook $flipbook = null): Response
    {
        Plugin::getInstance()->flipbooks->refreshStats();
        if (! $flipbook) {
            if ($flipbookId) {
                $flipbook = Flipbook::find()->id($flipbookId)->anyStatus()->one();
                if (! $flipbook) {
                    throw new NotFoundHttpException('Flipbook niet gevonden');
                }
                Plugin::getInstance()->flipbooks->refreshIfBusy($flipbook);
            } else {
                $flipbook = new Flipbook();
            }
        }

        $account = null;
        if (Plugin::getInstance()->api->isConfigured()) {
            try {
                $account = Plugin::getInstance()->api->site();
            } catch (\Throwable $e) {
                Craft::warning($e->getMessage(), __METHOD__);
            }
        }

        return $this->renderTemplate('flipbook/flipbooks/_edit', [
            'flipbook' => $flipbook,
            'account' => $account,
            'title' => $flipbook->id ? $flipbook->title : Craft::t('flipbook', 'Nieuw flipbook'),
        ]);
    }

    public function actionSave()
    {
        $this->requirePostRequest();
        $request = Craft::$app->getRequest();
        $id = $request->getBodyParam('flipbookId');

        if ($id) {
            $flipbook = Flipbook::find()->id($id)->anyStatus()->one();
            if (! $flipbook) {
                throw new NotFoundHttpException('Flipbook niet gevonden');
            }
        } else {
            $flipbook = new Flipbook();
        }

        $oldAssetId = $flipbook->assetId;
        $assetIds = $request->getBodyParam('assetId');
        $flipbook->assetId = is_array($assetIds) ? ((int) reset($assetIds) ?: null) : ((int) $assetIds ?: null);
        $flipbook->title = $request->getBodyParam('title', $flipbook->title);
        $flipbook->slug = $request->getBodyParam('slug') ?: ElementHelper::generateSlug((string) $flipbook->title);
        $flipbook->enabled = (bool) $request->getBodyParam('enabled', $flipbook->enabled);
        $flipbook->features = $this->clean((array) $request->getBodyParam('features', []), Flipbook::FEATURES);
        $password = $request->getBodyParam('password');
        if ($password !== null) {
            $password = trim((string) $password);
            if ($password !== '' && mb_strlen($password) < 4) {
                $flipbook->addError('password', Craft::t('flipbook', 'Het wachtwoord moet minstens 4 tekens hebben.'));
            }
            if ($password !== (string) $flipbook->password) {
                $flipbook->password = $password === '' ? null : $password;
                $flipbook->passwordChanged = true;
            }
        }
        $flipbook->branding = $this->clean((array) $request->getBodyParam('branding', []), Flipbook::BRANDING);

        $asset = $flipbook->getAsset();
        if (! $flipbook->assetId) {
            $flipbook->addError('assetId', Craft::t('flipbook', 'Kies een PDF.'));
        } elseif (! $asset || strtolower((string) $asset->getExtension()) !== 'pdf') {
            $flipbook->addError('assetId', Craft::t('flipbook', 'Het bestand moet een PDF zijn.'));
        }

        if ($flipbook->hasErrors() || ! Craft::$app->getElements()->saveElement($flipbook)) {
            $this->setFailFlash(Craft::t('flipbook', 'Flipbook kon niet bewaard worden.'));
            Craft::$app->getUrlManager()->setRouteParams(['flipbook' => $flipbook]);

            return null;
        }

        try {
            Plugin::getInstance()->flipbooks->sync($flipbook, $oldAssetId !== $flipbook->assetId);
        } catch (\Throwable $e) {
            $this->setFailFlash(Craft::t('flipbook', 'Bewaard, maar niet doorgestuurd naar de flipbookdienst: {error}', ['error' => $e->getMessage()]));

            return $this->redirect($flipbook->getCpEditUrl());
        }

        $this->setSuccessFlash(Craft::t('flipbook', 'Flipbook bewaard. De PDF wordt omgezet.'));

        return $this->redirectToPostedUrl($flipbook);
    }

    public function actionRefresh(): Response
    {
        $this->requirePostRequest();
        $flipbook = Flipbook::find()->id(Craft::$app->getRequest()->getRequiredBodyParam('flipbookId'))->anyStatus()->one();
        if (! $flipbook) {
            throw new NotFoundHttpException();
        }
        Plugin::getInstance()->flipbooks->refresh($flipbook);

        return $this->asJson(['status' => $flipbook->remoteStatus, 'pageCount' => $flipbook->pageCount, 'html' => $flipbook->statusLabelHtml()]);
    }

    private function clean(array $values, array $keys): array
    {
        $out = [];
        foreach ($keys as $key) {
            $value = $values[$key] ?? null;
            if ($value === null || $value === '') {
                continue;
            }
            if ($value === '1' || $value === 'true') {
                $value = true;
            } elseif ($value === '0' || $value === 'false') {
                $value = false;
            } elseif (in_array($key, ['line_width', 'radius', 'start_page'], true)) {
                $value = (int) $value;
            } elseif ($key === 'icon_stroke') {
                $value = (float) $value;
            } elseif (in_array($key, ['background', 'toolbar', 'text', 'accent'], true)) {
                $value = Flipbooks::color($value);
            }
            $out[$key] = $value;
        }

        return $out;
    }
}
