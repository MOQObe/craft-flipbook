<?php

namespace moqo\flipbook\services;

use Craft;
use craft\base\Component;
use craft\db\Query;
use craft\elements\Entry;
use craft\events\TemplateEvent;
use craft\helpers\Html;
use craft\web\View;
use moqo\flipbook\Plugin;
use yii\base\Event;

/**
 * Privacy: whether statistics wait for the visitor's consent, and the paragraph about flipbooks for the
 * site's privacy statement, inserted automatically on the chosen page.
 *
 * Stored in the database (not project config), so editors can change it on production.
 */
class Privacy extends Component
{
    public const TABLE = '{{%flipbook_options}}';

    /** Marker editors or developers can put in a template or rich text field to choose the spot. */
    public const MARKER = '<!-- flipbook-privacy -->';

    private $cache = [];

    private $printed = false;

    public function registerHooks(): void
    {
        Event::on(View::class, View::EVENT_AFTER_RENDER_PAGE_TEMPLATE, function (TemplateEvent $e) {
            $request = Craft::$app->getRequest();
            if (! $request->getIsSiteRequest() || $request->getIsConsoleRequest() || $this->printed) {
                return;
            }
            $entryId = $this->privacyEntryId();
            if (! $entryId) {
                return;
            }
            $element = Craft::$app->getUrlManager()->getMatchedElement();
            if (! $element || (int) $element->id !== $entryId) {
                return;
            }
            $e->output = $this->insert((string) $e->output, (string) $this->html());
        });
    }

    /** Put the paragraph at the marker, else at the end of <main>, else before </body>. */
    public function insert(string $output, string $html): string
    {
        if ($html === '') {
            return $output;
        }
        if (strpos($output, self::MARKER) !== false) {
            return str_replace(self::MARKER, $html, $output);
        }
        $pos = strripos($output, '</main>');
        if ($pos === false) {
            $pos = strripos($output, '</body>');
        }

        return $pos === false ? $output.$html : substr($output, 0, $pos).$html.substr($output, $pos);
    }

    public function consentRequired(): bool
    {
        $value = $this->get('consentRequired');

        return $value === null ? true : (bool) $value;
    }

    public function privacyEntryId(): ?int
    {
        $id = (int) $this->get('privacyEntryId');

        return $id ?: null;
    }

    public function privacyEntry(?int $siteId = null): ?Entry
    {
        $id = $this->privacyEntryId();

        return $id ? Entry::find()->id($id)->siteId($siteId ?: Craft::$app->getSites()->getCurrentSite()->id)->status(null)->one() : null;
    }

    /** Own heading/text for a site, or null to use the standard text. */
    public function customText(int $siteId): array
    {
        return [
            'heading' => $this->get('heading', $siteId),
            'text' => $this->get('text', $siteId),
        ];
    }

    /** The paragraph as HTML for the current (or given) site. Marks it as printed for the automatic insert. */
    public function html(?int $siteId = null): string
    {
        $site = $siteId ? Craft::$app->getSites()->getSiteById($siteId) : Craft::$app->getSites()->getCurrentSite();
        if (! $site) {
            return '';
        }
        $custom = $this->customText((int) $site->id);
        $default = $this->defaultText($site->language);
        $heading = trim((string) ($custom['heading'] ?? '')) ?: $default['heading'];
        $text = trim((string) ($custom['text'] ?? '')) ?: $default['text'];
        $text = strtr($text, ['{retention}' => (string) $this->retentionMonths()]);

        $paragraphs = '';
        foreach (preg_split('/\R{2,}/', $text) as $p) {
            $paragraphs .= Html::tag('p', nl2br(Html::encode(trim($p)), false));
        }
        $this->printed = true;

        return Html::tag('section', Html::tag('h2', Html::encode($heading)).$paragraphs, ['class' => 'flipbook-privacy', 'id' => 'flipbooks']);
    }

    /** Standard text in the site's language (Dutch, French or English), following the consent choice. */
    public function defaultText(string $language, ?bool $consent = null): array
    {
        $consent = $consent === null ? $this->consentRequired() : $consent;
        $lang = strtolower(substr($language, 0, 2));
        $texts = [
            'nl' => [
                'heading' => 'Flipbooks',
                'intro' => 'Sommige documenten op deze website tonen we als flipbook, via een dienst van MOQO (België) die voor ons als verwerker werkt.',
                'consent' => 'Als je toestemming geeft voor statistieken, meten we hoe de flipbooks gelezen worden.',
                'interest' => 'Om onze documenten te verbeteren, meten we hoe de flipbooks gelezen worden (gerechtvaardigd belang).',
                'data' => 'We verwerken daarbij: het land (afgeleid van je IP-adres, dat zelf niet bewaard wordt), het type toestel en de browser, de pagina waarop je het flipbook bekeek en de website waarvan je kwam, welke pagina\'s je las en hoe lang, zoektermen in het document, kliks op links en video\'s, en downloads. Je wordt enkel binnen dezelfde dag herkend, via een versleutelde code die elke dag verandert. Er worden geen cookies geplaatst.',
                'storage' => 'Deze gegevens worden bewaard op servers in de Europese Unie, gedurende {retention} maanden, en niet gedeeld met derden.',
                'consentEnd' => 'Je kan je toestemming altijd intrekken via de cookie-instellingen van deze website.',
                'interestEnd' => 'Je kan je hiertegen verzetten door contact met ons op te nemen.',
            ],
            'fr' => [
                'heading' => 'Flipbooks',
                'intro' => 'Certains documents de ce site sont présentés sous forme de flipbook, via un service de MOQO (Belgique) qui agit pour nous en tant que sous-traitant.',
                'consent' => 'Si vous acceptez les cookies statistiques, nous mesurons la manière dont les flipbooks sont lus.',
                'interest' => 'Afin d\'améliorer nos documents, nous mesurons la manière dont les flipbooks sont lus (intérêt légitime).',
                'data' => 'Nous traitons : le pays (déduit de votre adresse IP, qui n\'est pas conservée), le type d\'appareil et le navigateur, la page sur laquelle vous avez consulté le flipbook et le site d\'où vous veniez, les pages lues et la durée de lecture, les termes recherchés dans le document, les clics sur les liens et vidéos, et les téléchargements. Vous n\'êtes reconnu qu\'au cours d\'une même journée, au moyen d\'un code chiffré qui change chaque jour. Aucun cookie n\'est placé.',
                'storage' => 'Ces données sont conservées sur des serveurs situés dans l\'Union européenne pendant {retention} mois et ne sont pas partagées avec des tiers.',
                'consentEnd' => 'Vous pouvez retirer votre consentement à tout moment via les paramètres de cookies de ce site.',
                'interestEnd' => 'Vous pouvez vous y opposer en nous contactant.',
            ],
            'en' => [
                'heading' => 'Flipbooks',
                'intro' => 'Some documents on this website are shown as a flipbook, through a service of MOQO (Belgium) that acts as our processor.',
                'consent' => 'If you accept statistics cookies, we measure how the flipbooks are read.',
                'interest' => 'To improve our documents, we measure how the flipbooks are read (legitimate interest).',
                'data' => 'We process: the country (derived from your IP address, which itself is not stored), the type of device and browser, the page on which you viewed the flipbook and the website you came from, which pages you read and for how long, search terms in the document, clicks on links and videos, and downloads. You are only recognised within the same day, through an encrypted code that changes daily. No cookies are set.',
                'storage' => 'This data is stored on servers in the European Union for {retention} months and is not shared with third parties.',
                'consentEnd' => 'You can withdraw your consent at any time through this website\'s cookie settings.',
                'interestEnd' => 'You can object to this by contacting us.',
            ],
        ];
        $t = $texts[$lang] ?? $texts['en'];

        return [
            'heading' => $t['heading'],
            'text' => $t['intro']."\n\n".($consent ? $t['consent'] : $t['interest']).' '.$t['data']."\n\n".$t['storage'].' '.($consent ? $t['consentEnd'] : $t['interestEnd']),
        ];
    }

    public function retentionMonths(): int
    {
        $cached = Craft::$app->getCache()->get('flipbook-retention');
        if ($cached) {
            return (int) $cached;
        }
        $months = 25;
        try {
            $site = Plugin::getInstance()->api->site();
            $months = (int) ($site['privacy']['retention_months'] ?? 25) ?: 25;
        } catch (\Throwable $e) {
            Craft::warning($e->getMessage(), __METHOD__);
        }
        Craft::$app->getCache()->set('flipbook-retention', $months, 86400);

        return $months;
    }

    public function get(string $key, ?int $siteId = null)
    {
        $cacheKey = $key.'|'.$siteId;
        if (! array_key_exists($cacheKey, $this->cache)) {
            try {
                $this->cache[$cacheKey] = (new Query())->select('value')->from(self::TABLE)
                    ->where(['key' => $key, 'siteId' => $siteId])->scalar();
            } catch (\Throwable $e) {
                $this->cache[$cacheKey] = null; // table not there yet (migration pending)
            }
            if ($this->cache[$cacheKey] === false) {
                $this->cache[$cacheKey] = null;
            }
        }

        return $this->cache[$cacheKey];
    }

    public function set(string $key, $value, ?int $siteId = null): void
    {
        $db = Craft::$app->getDb();
        $db->createCommand()->delete(self::TABLE, ['key' => $key, 'siteId' => $siteId])->execute();
        if ($value !== null && $value !== '') {
            $db->createCommand()->insert(self::TABLE, ['key' => $key, 'siteId' => $siteId, 'value' => (string) $value])->execute();
        }
        unset($this->cache[$key.'|'.$siteId]);
    }
}
