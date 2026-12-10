<?php

namespace moqo\flipbook\models;

use Craft;
use craft\base\Model;

class Settings extends Model
{
    /** @var string Base URL of the central service. */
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
        return rtrim((string) Craft::parseEnv($this->apiUrl), '/');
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
            [['apiUrl', 'apiKey', 'uriFormat'], 'required'],
            [['defaultMode'], 'in', 'range' => ['inline', 'iframe']],
        ];
    }
}
