<?php

declare(strict_types=1);

namespace Lzteam\Api;

use Lzteam\Api\Forum\ForumClient;
use Lzteam\Api\Market\MarketClient;

class Client
{
    public readonly ForumClient $forum;
    public readonly MarketClient $market;

    public function __construct(
        string $token,
        ?string $forumBaseUrl = null,
        ?string $marketBaseUrl = null,
        ?string $proxy = null,
        int $maxRetries = 5,
        float $timeout = 300.0,
        array $guzzleOptions = [],
    ) {
        $this->forum = new ForumClient(
            token: $token,
            baseUrl: $forumBaseUrl,
            proxy: $proxy,
            maxRetries: $maxRetries,
            timeout: $timeout,
            guzzleOptions: $guzzleOptions,
        );

        $this->market = new MarketClient(
            token: $token,
            baseUrl: $marketBaseUrl,
            proxy: $proxy,
            maxRetries: $maxRetries,
            timeout: $timeout,
            guzzleOptions: $guzzleOptions,
        );
    }
}
