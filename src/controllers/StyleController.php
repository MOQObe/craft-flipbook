<?php

namespace moqo\flipbook\controllers;

use Craft;
use craft\web\Controller;
use craft\web\UploadedFile;
use moqo\flipbook\Plugin;
use moqo\flipbook\services\Flipbooks;
use yii\web\Response;

class StyleController extends Controller
{
    public function beforeAction($action): bool
    {
        if (! parent::beforeAction($action)) {
            return false;
        }
        $this->requirePermission('flipbook-style');

        return true;
    }

    public function actionIndex(): Response
    {
        $account = null;
        $error = null;
        try {
            $account = Plugin::getInstance()->api->site();
        } catch (\Throwable $e) {
            $error = $e->getMessage();
        }

        return $this->renderTemplate('flipbook/style/_index', ['account' => $account, 'error' => $error]);
    }

    public function actionSave()
    {
        $this->requirePostRequest();
        $api = Plugin::getInstance()->api;
        $request = Craft::$app->getRequest();

        $settings = [];
        foreach ((array) $request->getBodyParam('features', []) as $key => $value) {
            if ($value === '1') {
                $settings[$key] = true;
            } elseif ($value === '0') {
                $settings[$key] = false;
            } elseif ($value === '') {
                $settings[$key] = null;
            } else {
                $settings[$key] = $key === 'start_page' ? (int) $value : $value;
            }
        }
        $branding = [];
        foreach ((array) $request->getBodyParam('branding', []) as $key => $value) {
            if ($value === '') {
                $branding[$key] = null;
            } elseif (in_array($key, ['line_width', 'radius'], true)) {
                $branding[$key] = (int) $value;
            } elseif ($key === 'icon_stroke') {
                $branding[$key] = (float) $value;
            } elseif (in_array($key, ['background', 'toolbar', 'text', 'accent'], true)) {
                $branding[$key] = Flipbooks::color($value);
            } else {
                $branding[$key] = $value;
            }
        }

        try {
            $api->updateSite(['settings' => $settings, 'branding' => $branding]);

            $font = UploadedFile::getInstanceByName('font');
            if ($font) {
                $api->uploadFont($font->tempName, $font->name, $request->getBodyParam('fontName') ?: null);
            } elseif ($request->getBodyParam('removeFont')) {
                $api->deleteFont();
            }
        } catch (\Throwable $e) {
            $this->setFailFlash($e->getMessage());

            return null;
        }

        $this->setSuccessFlash(Craft::t('flipbook', 'Huisstijl bewaard. Alle flipbooks volgen meteen.'));

        return $this->redirectToPostedUrl();
    }
}
