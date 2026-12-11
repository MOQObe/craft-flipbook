<?php

namespace moqo\flipbook\controllers;

use Craft;
use craft\elements\Entry;
use craft\web\Controller;
use moqo\flipbook\Plugin;
use yii\web\Response;

/**
 * Privacy page in the control panel: the page with the site's privacy statement, whether statistics wait for
 * consent, and the paragraph about flipbooks (standard text in Dutch, French or English, or an own text per site).
 */
class PrivacyController extends Controller
{
    public function beforeAction($action): bool
    {
        if (! parent::beforeAction($action)) {
            return false;
        }
        $this->requirePermission('flipbook-privacy');

        return true;
    }

    public function actionIndex(): Response
    {
        $privacy = Plugin::getInstance()->privacy;
        $sites = [];
        foreach (Craft::$app->getSites()->getAllSites() as $site) {
            $sites[] = [
                'site' => $site,
                'custom' => $privacy->customText((int) $site->id),
                'default' => $privacy->defaultText($site->language),
                'html' => $privacy->html((int) $site->id),
            ];
        }
        $entryId = $privacy->privacyEntryId();
        $entry = $entryId ? Entry::find()->id($entryId)->status(null)->one() : null;

        return $this->renderTemplate('flipbook/privacy/_index', [
            'consentRequired' => $privacy->consentRequired(),
            'entry' => $entry,
            'sites' => $sites,
            'retention' => $privacy->retentionMonths(),
            'marker' => $privacy::MARKER,
        ]);
    }

    public function actionSave(): ?Response
    {
        $this->requirePostRequest();
        $privacy = Plugin::getInstance()->privacy;
        $request = $this->request;

        $privacy->set('consentRequired', $request->getBodyParam('consentRequired') ? '1' : '0');
        $entry = array_filter((array) $request->getBodyParam('privacyEntry', []));
        $privacy->set('privacyEntryId', $entry ? (int) reset($entry) : null);
        foreach ((array) $request->getBodyParam('texts', []) as $siteId => $values) {
            $privacy->set('heading', trim((string) ($values['heading'] ?? '')), (int) $siteId);
            $privacy->set('text', trim((string) ($values['text'] ?? '')), (int) $siteId);
        }
        // Rendered pages (static cache, template caches) must pick up the new text.
        Craft::$app->getElements()->invalidateCachesForElementType(Entry::class);

        $this->setSuccessFlash(Craft::t('flipbook', 'Privacy-instellingen bewaard.'));

        return $this->redirectToPostedUrl();
    }
}
