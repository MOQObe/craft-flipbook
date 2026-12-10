<?php

namespace moqo\flipbook\models;

use craft\base\Model;
use craft\helpers\App;

class Settings extends Model
{
    /** Base URL of the central service. */
    public string $apiUrl = 'https://flipbook.moqo.be';

    /** API key of this site/account. Use an environment variable, e.g. $FLIPBOOK_API_KEY. */
    public string $apiKey = '$FLIPBOOK_API_KEY';

    /** Optional: webhook secret of this site on the service, to receive "ready" notifications. */
    public string $webhookSecret = '';

    /** URI format for the flipbook's own page, per site. */
    public string $uriFormat = 'flipbook/{slug}';

    /** Site template for that page. Empty = the plugin's own template. */
    public string $template = '';

    /** Default render mode for {{ flipbook.render() }}: "inline" (web component) or "iframe". */
    public string $defaultMode = 'inline';

    public function getApiUrl(): string
    {
        return rtrim((string) App::parseEnv($this->apiUrl), '/');
    }

    public function getApiKey(): string
    {
        return (string) App::parseEnv($this->apiKey);
    }

    public function getWebhookSecret(): string
    {
        return (string) App::parseEnv($this->webhookSecret);
    }

    protected function defineRules(): array
    {
        return [
            [['apiUrl', 'apiKey', 'uriFormat'], 'required'],
            [['defaultMode'], 'in', 'range' => ['inline', 'iframe']],
        ];
    }
}
