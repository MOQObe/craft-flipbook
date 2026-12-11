<?php

namespace moqo\flipbook\controllers;

use Craft;
use craft\helpers\ElementHelper;
use craft\web\Controller;
use moqo\flipbook\elements\Flipbook;
use moqo\flipbook\Plugin;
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

    public function actionEdit(?int $flipbookId = null, ?Flipbook $flipbook = null): Response
    {
        Plugin::getInstance()->flipbooks->refreshStats();
        if (! $flipbook) {
            if ($flipbookId) {
                $flipbook = Flipbook::find()->id($flipbookId)->status(null)->site('*')->unique()->one()
                    ?? throw new NotFoundHttpException('Flipbook niet gevonden');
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

    public function actionSave(): ?Response
    {
        $this->requirePostRequest();
        $request = Craft::$app->getRequest();
        $id = $request->getBodyParam('flipbookId');

        $flipbook = $id
            ? (Flipbook::find()->id($id)->status(null)->one() ?? throw new NotFoundHttpException('Flipbook niet gevonden'))
            : new Flipbook();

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

        if (! $flipbook->assetId) {
            $flipbook->addError('assetId', Craft::t('flipbook', 'Kies een PDF.'));
        } elseif (strtolower((string) $flipbook->getAsset()?->getExtension()) !== 'pdf') {
            $flipbook->addError('assetId', Craft::t('flipbook', 'Het bestand moet een PDF zijn.'));
        }

        if ($flipbook->hasErrors() || ! Craft::$app->getElements()->saveElement($flipbook)) {
            return $this->asModelFailure($flipbook, Craft::t('flipbook', 'Flipbook kon niet bewaard worden.'), 'flipbook');
        }

        try {
            Plugin::getInstance()->flipbooks->sync($flipbook, $oldAssetId !== $flipbook->assetId);
        } catch (\Throwable $e) {
            $this->setFailFlash(Craft::t('flipbook', 'Bewaard, maar niet doorgestuurd naar de flipbookdienst: {error}', ['error' => $e->getMessage()]));

            return $this->redirect($flipbook->getCpEditUrl());
        }

        return $this->asModelSuccess($flipbook, Craft::t('flipbook', 'Flipbook bewaard. De PDF wordt omgezet.'), 'flipbook');
    }

    public function actionRefresh(): Response
    {
        $this->requirePostRequest();
        $flipbook = Flipbook::find()->id($this->request->getRequiredBodyParam('flipbookId'))->status(null)->one()
            ?? throw new NotFoundHttpException();
        Plugin::getInstance()->flipbooks->refresh($flipbook);

        return $this->asJson(['status' => $flipbook->remoteStatus, 'pageCount' => $flipbook->pageCount, 'html' => $flipbook->statusLabelHtml()]);
    }

    /** Empty strings mean "use the account default". */
    private function clean(array $values, array $keys): array
    {
        $out = [];
        foreach ($keys as $key) {
            $value = $values[$key] ?? null;
            if ($value === null || $value === '') {
                continue;
            }
            $out[$key] = match (true) {
                $value === '1' || $value === 'true' => true,
                $value === '0' || $value === 'false' => false,
                in_array($key, ['line_width', 'radius', 'start_page'], true) => (int) $value,
                $key === 'icon_stroke' => (float) $value,
                in_array($key, ['background', 'toolbar', 'text', 'accent'], true) => \moqo\flipbook\services\Flipbooks::color($value),
                default => $value,
            };
        }

        return $out;
    }
}
