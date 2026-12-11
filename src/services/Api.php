<?php

namespace moqo\flipbook\services;

use Craft;
use craft\base\Component;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\RequestException;
use moqo\flipbook\Plugin;
use RuntimeException;

/**
 * Thin client for the central flipbook API (v1).
 */
class Api extends Component
{
    private ?Client $client = null;

    public function isConfigured(): bool
    {
        return Plugin::getInstance()->getSettings()->getApiKey() !== '';
    }

    public function viewerScriptUrl(): string
    {
        return Plugin::getInstance()->getSettings()->getApiUrl().'/viewer/v1/moqo-flipbook.js';
    }

    /** Upload a PDF and create a flipbook. Returns the API's flipbook data. */
    public function create(string $pdfPath, string $filename, array $data): array
    {
        return $this->request('POST', 'flipbooks', ['multipart' => $this->multipart($pdfPath, $filename, $data)]);
    }

    public function replace(string $remoteId, string $pdfPath, string $filename): array
    {
        return $this->request('POST', "flipbooks/$remoteId/replace", ['multipart' => $this->multipart($pdfPath, $filename, [])]);
    }

    public function update(string $remoteId, array $data): array
    {
        return $this->request('PATCH', "flipbooks/$remoteId", ['json' => $data]);
    }

    public function get(string $remoteId): array
    {
        return $this->request('GET', "flipbooks/$remoteId");
    }

    public function delete(string $remoteId): void
    {
        $this->request('DELETE', "flipbooks/$remoteId");
    }

    public function site(): array
    {
        return $this->request('GET', 'site');
    }

    public function updateSite(array $data): array
    {
        return $this->request('PATCH', 'site', ['json' => $data]);
    }

    public function uploadFont(string $path, string $filename, ?string $name = null): array
    {
        $parts = [['name' => 'font', 'contents' => fopen($path, 'rb'), 'filename' => $filename]];
        if ($name) {
            $parts[] = ['name' => 'name', 'contents' => $name];
        }

        return $this->request('POST', 'site/font', ['multipart' => $parts]);
    }

    public function deleteFont(): array
    {
        return $this->request('DELETE', 'site/font');
    }

    /** Totals per flipbook id: views, unique_visitors, interactions, downloads. */
    public function stats(): array
    {
        return $this->request('GET', 'stats');
    }

    /** Detailed report: from, to (Y-m-d) and optionally flipbook (remote id). */
    public function analytics(array $query): array
    {
        return $this->request('GET', 'analytics', ['query' => $query]);
    }

    /** Count an event that happened on this site (e.g. a download). */
    /** Count an event; with $count false the service only checks it (e.g. download allowed) and records nothing. */
    public function event(string $remoteId, string $type, $ip = null, $userAgent = null, bool $count = true): array
    {
        return $this->request('POST', 'flipbooks/'.$remoteId.'/events', ['json' => [
            'type' => $type,
            'ip' => $ip,
            'user_agent' => $userAgent,
            'count' => $count,
        ]]);
    }

    private function multipart(string $pdfPath, string $filename, array $data): array
    {
        $parts = [['name' => 'file', 'contents' => fopen($pdfPath, 'rb'), 'filename' => $filename, 'headers' => ['Content-Type' => 'application/pdf']]];
        foreach ($this->flatten($data) as $name => $value) {
            $parts[] = ['name' => $name, 'contents' => is_bool($value) ? ($value ? '1' : '0') : (string) $value];
        }

        return $parts;
    }

    /** ['settings' => ['zoom' => true]] => ['settings[zoom]' => true] */
    private function flatten(array $data, string $prefix = ''): array
    {
        $out = [];
        foreach ($data as $key => $value) {
            $name = $prefix === '' ? (string) $key : $prefix.'['.$key.']';
            if (is_array($value)) {
                $out += $this->flatten($value, $name);
            } elseif ($value !== null) {
                $out[$name] = $value;
            }
        }

        return $out;
    }

    private function request(string $method, string $path, array $options = []): array
    {
        $settings = Plugin::getInstance()->getSettings();
        if ($settings->getApiKey() === '') {
            throw new RuntimeException(Craft::t('flipbook', 'Er is nog geen API-sleutel ingesteld voor Flipbook.'));
        }

        $this->client ??= Craft::createGuzzleClient([
            'base_uri' => $settings->getApiUrl().'/api/v1/',
            'timeout' => 300,
            'headers' => [
                'Authorization' => 'Bearer '.$settings->getApiKey(),
                'Accept' => 'application/json',
            ],
        ]);

        try {
            $response = $this->client->request($method, $path, $options);
        } catch (RequestException $e) {
            $body = $e->getResponse() ? json_decode((string) $e->getResponse()->getBody(), true) : null;
            $message = $body['message'] ?? $e->getMessage();
            if (! empty($body['errors'])) {
                $message .= ' '.implode(' ', array_merge(...array_values($body['errors'])));
            }
            $base = $settings->getApiUrl();
            $message = str_ireplace([$base, (string) parse_url($base, PHP_URL_HOST)], 'flipbookdienst', $message);
            throw new RuntimeException('Flipbook-API: '.$message, $e->getCode(), $e);
        }

        if ($response->getStatusCode() === 204) {
            return [];
        }
        $json = json_decode((string) $response->getBody(), true);

        return $json['data'] ?? $json ?? [];
    }
}
