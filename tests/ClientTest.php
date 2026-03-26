<?php

declare(strict_types=1);

namespace Lzteam\Api\Tests;

use Lzteam\Api\Client;
use Lzteam\Api\Forum\ForumClient;
use Lzteam\Api\Market\MarketClient;
use PHPUnit\Framework\TestCase;

class ClientTest extends TestCase
{
    public function testClientCreatesForumAndMarketClients(): void
    {
        $client = new Client('test-token');

        $this->assertInstanceOf(ForumClient::class, $client->forum);
        $this->assertInstanceOf(MarketClient::class, $client->market);
    }

    public function testForumClientBaseUrl(): void
    {
        $this->assertSame('https://prod-api.lolz.live', ForumClient::BASE_URL);
    }

    public function testMarketClientBaseUrl(): void
    {
        $this->assertSame('https://prod-api.lzt.market', MarketClient::BASE_URL);
    }

    public function testClientAcceptsProxy(): void
    {
        // Should not throw
        $client = new Client(
            token: 'test-token',
            proxy: 'socks5://127.0.0.1:1080',
        );

        $this->assertInstanceOf(Client::class, $client);
    }

    public function testClientAcceptsCustomBaseUrls(): void
    {
        $client = new Client(
            token: 'test-token',
            forumBaseUrl: 'https://custom-forum.example.com',
            marketBaseUrl: 'https://custom-market.example.com',
        );

        $this->assertInstanceOf(Client::class, $client);
    }
}
