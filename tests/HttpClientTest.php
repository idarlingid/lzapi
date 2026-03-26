<?php

declare(strict_types=1);

namespace Lzteam\Api\Tests;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Exception\RequestException;
use Lzteam\Api\Http\HttpClient;
use Lzteam\Api\Exception\ApiException;
use Lzteam\Api\Exception\AuthException;
use Lzteam\Api\Exception\RateLimitException;
use Lzteam\Api\Exception\ServerException;
use PHPUnit\Framework\TestCase;

class HttpClientTest extends TestCase
{
    private function createClient(MockHandler $mock): HttpClient
    {
        $handlerStack = HandlerStack::create($mock);

        return new HttpClient(
            baseUrl: 'https://example.com',
            token: 'test-token',
            maxRetries: 2,
            retryBaseDelay: 0.01,
            guzzleOptions: ['handler' => $handlerStack],
        );
    }

    public function testSuccessfulGetRequest(): void
    {
        $mock = new MockHandler([
            new Response(200, [], json_encode([
                'system_info' => ['visitor_id' => 1, 'time' => 1234567890],
                'user' => ['user_id' => 42, 'username' => 'test'],
            ])),
        ]);

        $client = $this->createClient($mock);
        $result = $client->request('GET', '/users/42');

        $this->assertArrayHasKey('system_info', $result);
        $this->assertArrayHasKey('user', $result);
        $this->assertSame(42, $result['user']['user_id']);
    }

    public function testSuccessfulPostRequest(): void
    {
        $mock = new MockHandler([
            new Response(200, [], json_encode([
                'system_info' => ['visitor_id' => 1, 'time' => 1234567890],
                'thread' => ['thread_id' => 100],
            ])),
        ]);

        $client = $this->createClient($mock);
        $result = $client->request('POST', '/threads', [
            'forum_id' => 5,
            'thread_title' => 'Test',
            'post_body' => 'Hello',
        ]);

        $this->assertSame(100, $result['thread']['thread_id']);
    }

    public function testAuthExceptionOn401(): void
    {
        $mock = new MockHandler([
            new RequestException(
                'Unauthorized',
                new Request('GET', '/users/me'),
                new Response(401, [], json_encode(['message' => 'Invalid token']))
            ),
        ]);

        $client = $this->createClient($mock);

        $this->expectException(AuthException::class);
        $this->expectExceptionMessage('Invalid token');
        $client->request('GET', '/users/me');
    }

    public function testAuthExceptionOn403(): void
    {
        $mock = new MockHandler([
            new RequestException(
                'Forbidden',
                new Request('GET', '/admin'),
                new Response(403, [], json_encode(['message' => 'Access denied']))
            ),
        ]);

        $client = $this->createClient($mock);

        $this->expectException(AuthException::class);
        $client->request('GET', '/admin');
    }

    public function testRetryOn429ThenSuccess(): void
    {
        $mock = new MockHandler([
            new RequestException(
                'Too Many Requests',
                new Request('GET', '/threads'),
                new Response(429, ['Retry-After' => '0'], json_encode(['message' => 'Rate limited']))
            ),
            new Response(200, [], json_encode([
                'threads' => [],
                'system_info' => ['visitor_id' => 1, 'time' => 0],
            ])),
        ]);

        $client = $this->createClient($mock);
        $result = $client->request('GET', '/threads');

        $this->assertArrayHasKey('threads', $result);
    }

    public function testRetryOn502ThenSuccess(): void
    {
        $mock = new MockHandler([
            new RequestException(
                'Bad Gateway',
                new Request('GET', '/forums'),
                new Response(502, [], '')
            ),
            new Response(200, [], json_encode(['forums' => []])),
        ]);

        $client = $this->createClient($mock);
        $result = $client->request('GET', '/forums');

        $this->assertArrayHasKey('forums', $result);
    }

    public function testRetryOn503ThenSuccess(): void
    {
        $mock = new MockHandler([
            new RequestException(
                'Service Unavailable',
                new Request('GET', '/users'),
                new Response(503, [], '')
            ),
            new Response(200, [], json_encode(['users' => []])),
        ]);

        $client = $this->createClient($mock);
        $result = $client->request('GET', '/users');

        $this->assertArrayHasKey('users', $result);
    }

    public function testExhaustedRetriesThrowsRateLimitException(): void
    {
        $mock = new MockHandler([
            new RequestException('Rate limited', new Request('GET', '/x'), new Response(429, [], json_encode(['message' => 'slow down']))),
            new RequestException('Rate limited', new Request('GET', '/x'), new Response(429, [], json_encode(['message' => 'slow down']))),
            new RequestException('Rate limited', new Request('GET', '/x'), new Response(429, [], json_encode(['message' => 'slow down']))),
        ]);

        $client = $this->createClient($mock);

        $this->expectException(RateLimitException::class);
        $client->request('GET', '/x');
    }

    public function testExhaustedRetriesThrowsServerException(): void
    {
        $mock = new MockHandler([
            new RequestException('Bad Gateway', new Request('GET', '/y'), new Response(502, [], '')),
            new RequestException('Bad Gateway', new Request('GET', '/y'), new Response(502, [], '')),
            new RequestException('Bad Gateway', new Request('GET', '/y'), new Response(502, [], '')),
        ]);

        $client = $this->createClient($mock);

        $this->expectException(ServerException::class);
        $client->request('GET', '/y');
    }

    public function testNoRetryOn404(): void
    {
        $mock = new MockHandler([
            new RequestException(
                'Not Found',
                new Request('GET', '/items/999'),
                new Response(404, [], json_encode(['message' => 'Not found']))
            ),
        ]);

        $client = $this->createClient($mock);

        $this->expectException(ApiException::class);
        $this->expectExceptionMessage('Not found');
        $client->request('GET', '/items/999');
    }

    public function testInvalidJsonThrowsException(): void
    {
        $mock = new MockHandler([
            new Response(200, [], 'not json at all'),
        ]);

        $client = $this->createClient($mock);

        $this->expectException(ApiException::class);
        $this->expectExceptionMessage('Invalid JSON');
        $client->request('GET', '/broken');
    }

    public function testBearerTokenSent(): void
    {
        $sentRequests = [];
        $mock = new MockHandler([
            new Response(200, [], json_encode(['ok' => true])),
        ]);
        $handlerStack = HandlerStack::create($mock);
        $handlerStack->push(\GuzzleHttp\Middleware::history($sentRequests));

        $client = new HttpClient(
            baseUrl: 'https://example.com',
            token: 'my-secret-token',
            guzzleOptions: ['handler' => $handlerStack],
        );

        $client->request('GET', '/test');

        $this->assertCount(1, $sentRequests);
        $this->assertSame(
            'Bearer my-secret-token',
            $sentRequests[0]['request']->getHeaderLine('Authorization')
        );
    }

    public function testQueryParamsOnGet(): void
    {
        $sentRequests = [];
        $mock = new MockHandler([
            new Response(200, [], json_encode(['ok' => true])),
        ]);
        $handlerStack = HandlerStack::create($mock);
        $handlerStack->push(\GuzzleHttp\Middleware::history($sentRequests));

        $client = new HttpClient(
            baseUrl: 'https://example.com',
            token: 'tok',
            guzzleOptions: ['handler' => $handlerStack],
        );

        $client->request('GET', '/search', ['q' => 'hello', 'page' => 2]);

        $uri = $sentRequests[0]['request']->getUri();
        parse_str($uri->getQuery(), $query);
        $this->assertSame('hello', $query['q']);
        $this->assertSame('2', $query['page']);
    }

    public function testFormParamsOnPost(): void
    {
        $sentRequests = [];
        $mock = new MockHandler([
            new Response(200, [], json_encode(['ok' => true])),
        ]);
        $handlerStack = HandlerStack::create($mock);
        $handlerStack->push(\GuzzleHttp\Middleware::history($sentRequests));

        $client = new HttpClient(
            baseUrl: 'https://example.com',
            token: 'tok',
            guzzleOptions: ['handler' => $handlerStack],
        );

        $client->request('POST', '/posts', ['thread_id' => 1, 'post_body' => 'hey']);

        $body = (string) $sentRequests[0]['request']->getBody();
        parse_str($body, $params);
        $this->assertSame('1', $params['thread_id']);
        $this->assertSame('hey', $params['post_body']);
    }
}
