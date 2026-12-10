<?php

namespace moqo\flipbook\helpers;

/**
 * Flipbooks are not meant for search engines or AI: every flipbook page gets a noindex header and
 * crawlers of AI companies get a 403.
 */
class Bots
{
    const ROBOTS_TAG = 'noindex, nofollow, noarchive, nosnippet, noimageindex, notranslate, noai, noimageai';

    const AI_AGENTS = [
        'GPTBot',
        'ChatGPT-User',
        'OAI-SearchBot',
        'ClaudeBot',
        'Claude-User',
        'Claude-SearchBot',
        'Claude-Web',
        'anthropic-ai',
        'Google-CloudVertexBot',
        'Gemini-Deep-Research',
        'GoogleAgent-Mariner',
        'PerplexityBot',
        'Perplexity-User',
        'CCBot',
        'Bytespider',
        'Amazonbot',
        'meta-externalagent',
        'meta-externalfetcher',
        'FacebookBot',
        'cohere-ai',
        'cohere-training-data-crawler',
        'Diffbot',
        'YouBot',
        'MistralAI-User',
        'DuckAssistBot',
        'AI2Bot',
        'Ai2Bot-Dolma',
        'Timpibot',
        'ImagesiftBot',
        'omgili',
        'PetalBot',
        'Kangaroo Bot',
        'PanguBot',
        'Scrapy',
        'img2dataset',
        'TikTokSpider',
    ];

    public static function isAi($userAgent): bool
    {
        if (! $userAgent) {
            return false;
        }
        foreach (self::AI_AGENTS as $agent) {
            if (stripos($userAgent, $agent) !== false) {
                return true;
            }
        }

        return false;
    }
}
