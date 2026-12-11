<?php

namespace moqo\flipbook\models;

use Craft;
use craft\base\Model;

class Settings extends Model
{
    /** @var string Base URL of the central service. Not editable in the CP; override with FLIPBOOK_API_URL in .env. */
    public $apiUrl = 'https://flipbook.moqo.be';

    /** @var string API key of this site/account. Use an environment variable, e.g. $FLIPBOOK_API_KEY. */
    public $apiKey = '$FLIPBOOK_API_KEY';

    /** @var string Optional webhook secret of this site on the service. */
    public $webhookSecret = '';

    /** @var string URI format for the flipbook's own page, per site. */
    public $uriFormat = 'flipbook/{slug}';

    /** @var string Site template for that page. Empty = the plugin's own template. */
    public $template = '';

    /** @var string Default render mode: "inline" (web component) or "iframe". */
    public $defaultMode = 'inline';

    public function getApiUrl(): string
    {
        // Not shown in the control panel on purpose: clients may not see where the service runs.
        $url = getenv('FLIPBOOK_API_URL') ?: ($_ENV['FLIPBOOK_API_URL'] ?? ($_SERVER['FLIPBOOK_API_URL'] ?? ''));
        if (! $url && $this->apiUrl) {
            $url = (string) Craft::parseEnv($this->apiUrl);
        }
        if (! $url || strpos($url, '$') === 0) {
            $url = 'https://flipbook.moqo.be';
        }

        return rtrim($url, '/');
    }

    public function getApiKey(): string
    {
        return (string) Craft::parseEnv($this->apiKey);
    }

    public function getWebhookSecret(): string
    {
        return (string) Craft::parseEnv($this->webhookSecret);
    }

    public function rules()
    {
        return [
            [['apiKey', 'uriFormat'], 'required'],
            [['defaultMode'], 'in', 'range' => ['inline', 'iframe']],
        ];
    }
}
