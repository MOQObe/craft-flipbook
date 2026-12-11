<?php

namespace moqo\flipbook\models;

use craft\base\Model;
use craft\helpers\App;

class Settings extends Model
{
    /** Base URL of the central service. Not editable in the CP; override with FLIPBOOK_API_URL in .env. */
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
        // Not shown in the control panel on purpose: clients may not see where the service runs.
        $url = getenv('FLIPBOOK_API_URL') ?: ($_ENV['FLIPBOOK_API_URL'] ?? ($_SERVER['FLIPBOOK_API_URL'] ?? ''));
        if (! $url && $this->apiUrl) {
            $url = (string) App::parseEnv($this->apiUrl);
        }
        if (! $url || strpos($url, '$') === 0) {
            $url = 'https://flipbook.moqo.be';
        }

        return rtrim($url, '/');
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
            [['apiKey', 'uriFormat'], 'required'],
            [['defaultMode'], 'in', 'range' => ['inline', 'iframe']],
        ];
    }
}
