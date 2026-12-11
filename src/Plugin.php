<?php

namespace moqo\flipbook;

use Craft;
use craft\base\Model;
use craft\base\Plugin as BasePlugin;
use craft\events\RegisterComponentTypesEvent;
use craft\events\RegisterUrlRulesEvent;
use craft\events\RegisterTemplateRootsEvent;
use craft\events\RegisterUserPermissionsEvent;
use craft\services\Elements;
use craft\services\Fields;
use craft\services\UserPermissions;
use craft\web\twig\variables\CraftVariable;
use craft\web\UrlManager;
use craft\web\View;
use moqo\flipbook\elements\Flipbook;
use moqo\flipbook\fields\FlipbookField;
use moqo\flipbook\models\Settings;
use moqo\flipbook\services\Api;
use moqo\flipbook\services\Flipbooks;
use moqo\flipbook\services\Privacy;
use moqo\flipbook\variables\FlipbookVariable;
use yii\base\Event;

/**
 * @property-read Api $api
 * @property-read Flipbooks $flipbooks
 * @property-read Privacy $privacy
 * @method Settings getSettings()
 */
class Plugin extends BasePlugin
{
    public string $schemaVersion = '1.4.0';
    public bool $hasCpSettings = true;
    public bool $hasCpSection = true;

    public static function config(): array
    {
        return [
            'components' => [
                'api' => Api::class,
                'flipbooks' => Flipbooks::class,
                'privacy' => Privacy::class,
            ],
        ];
    }

    public function init(): void
    {
        parent::init();

        Event::on(Elements::class, Elements::EVENT_REGISTER_ELEMENT_TYPES, function (RegisterComponentTypesEvent $e) {
            $e->types[] = Flipbook::class;
        });

        Event::on(Fields::class, Fields::EVENT_REGISTER_FIELD_TYPES, function (RegisterComponentTypesEvent $e) {
            $e->types[] = FlipbookField::class;
        });

        Event::on(CraftVariable::class, CraftVariable::EVENT_INIT, function (Event $e) {
            $e->sender->set('flipbook', FlipbookVariable::class);
        });

        Event::on(UserPermissions::class, UserPermissions::EVENT_REGISTER_PERMISSIONS, function (RegisterUserPermissionsEvent $e) {
            $e->permissions[] = [
                'heading' => 'Flipbook',
                'permissions' => [
                    'flipbook-manage' => ['label' => Craft::t('flipbook', 'Flipbooks beheren')],
                    'flipbook-style' => ['label' => Craft::t('flipbook', 'Huisstijl van de flipbooks aanpassen')],
                    'flipbook-analytics' => ['label' => Craft::t('flipbook', 'Analytics bekijken')],
                    'flipbook-privacy' => ['label' => Craft::t('flipbook', 'Privacy-instellingen aanpassen')],
                ],
            ];
        });

        // Front-end access to the plugin's default page template (moqo-flipbook/_page).
        Event::on(View::class, View::EVENT_REGISTER_SITE_TEMPLATE_ROOTS, function (RegisterTemplateRootsEvent $e) {
            $e->roots['moqo-flipbook'] = $this->getBasePath().DIRECTORY_SEPARATOR.'templates';
        });

        // Download of the PDF through the site itself (counted, and the service URL stays hidden).
        Event::on(UrlManager::class, UrlManager::EVENT_REGISTER_SITE_URL_RULES, function (RegisterUrlRulesEvent $e) {
            $e->rules['flipbook-download/<flipbookId:\\d+>'] = 'flipbook/page/download';
        });

        Event::on(UrlManager::class, UrlManager::EVENT_REGISTER_CP_URL_RULES, function (RegisterUrlRulesEvent $e) {
            $e->rules['flipbook'] = ['template' => 'flipbook/flipbooks/_index'];
            $e->rules['flipbook/new'] = 'flipbook/flipbooks/edit';
            $e->rules['flipbook/<flipbookId:\d+>'] = 'flipbook/flipbooks/edit';
            $e->rules['flipbook/<flipbookId:\d+>/zones'] = 'flipbook/zones/edit';
            $e->rules['flipbook/style'] = 'flipbook/style/index';
            $e->rules['flipbook/analytics'] = 'flipbook/analytics/index';
            $e->rules['flipbook/analytics/export'] = 'flipbook/analytics/export';
            $e->rules['flipbook/privacy'] = 'flipbook/privacy/index';
        });

        // The paragraph about flipbooks on the chosen privacy page.
        $this->privacy->registerHooks();
    }

    public function getCpNavItem(): ?array
    {
        $item = parent::getCpNavItem();
        $item['label'] = 'Flipbooks';
        $user = Craft::$app->getUser();
        $item['subnav'] = array_filter([
            'flipbooks' => $user->checkPermission('flipbook-manage') ? ['label' => Craft::t('flipbook', 'Flipbooks'), 'url' => 'flipbook'] : null,
            'analytics' => $user->checkPermission('flipbook-analytics') || $user->checkPermission('flipbook-manage')
                ? ['label' => Craft::t('flipbook', 'Analytics'), 'url' => 'flipbook/analytics'] : null,
            'style' => $user->checkPermission('flipbook-style') ? ['label' => Craft::t('flipbook', 'Huisstijl'), 'url' => 'flipbook/style'] : null,
            'privacy' => $user->checkPermission('flipbook-privacy') ? ['label' => Craft::t('flipbook', 'Privacy'), 'url' => 'flipbook/privacy'] : null,
            'settings' => $user->getIsAdmin() && Craft::$app->getConfig()->getGeneral()->allowAdminChanges
                ? ['label' => Craft::t('app', 'Settings'), 'url' => 'settings/plugins/flipbook'] : null,
        ]);

        return $item;
    }

    protected function createSettingsModel(): ?Model
    {
        return new Settings();
    }

    protected function settingsHtml(): ?string
    {
        return Craft::$app->getView()->renderTemplate('flipbook/_settings/index', ['settings' => $this->getSettings()]);
    }
}
