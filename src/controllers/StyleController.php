<?php

namespace moqo\flipbook\controllers;

use Craft;
use craft\web\Controller;
use craft\web\UploadedFile;
use moqo\flipbook\Plugin;
use yii\web\Response;

/**
 * The account's favourite style ("huisstijl") and default features, stored on the service for this API key.
 */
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

    public function actionSave(): ?Response
    {
        $this->requirePostRequest();
        $api = Plugin::getInstance()->api;
        $request = $this->request;

        $settings = [];
        foreach ((array) $request->getBodyParam('features', []) as $key => $value) {
            $settings[$key] = match ($value) {
                '1' => true, '0' => false, '' => null,
                default => $key === 'start_page' ? (int) $value : $value,
            };
        }
        $branding = [];
        foreach ((array) $request->getBodyParam('branding', []) as $key => $value) {
            $branding[$key] = $value === '' ? null : match ($key) {
                'line_width', 'radius' => (int) $value,
                'icon_stroke' => (float) $value,
                'background', 'toolbar', 'text', 'accent' => \moqo\flipbook\services\Flipbooks::color($value),
                default => $value,
            };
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
