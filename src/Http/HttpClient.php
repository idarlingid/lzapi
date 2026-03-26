<?php

declare(strict_types=1);

namespace Lzteam\Api\Http;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\RequestOptions;
use Lzteam\Api\Exception\ApiException;
use Lzteam\Api\Exception\AuthException;
use Lzteam\Api\Exception\RateLimitException;
use Lzteam\Api\Exception\ServerException;
use Psr\Http\Message\ResponseInterface;

class HttpClient
{
    private Client $client;
    private string $token;
    private int $maxRetries;
    private float $retryBaseDelay;

    public function __construct(
        string $baseUrl,
        string $token,
        ?string $proxy = null,
        int $maxRetries = 5,
        float $retryBaseDelay = 1.0,
        float $timeout = 300.0,
        array $guzzleOptions = [],
    ) {
        $this->token = $token;
        $this->maxRetries = $maxRetries;
        $this->retryBaseDelay = $retryBaseDelay;

        $options = array_merge([
            'base_uri' => rtrim($baseUrl, '/') . '/',
            RequestOptions::TIMEOUT => $timeout,
            RequestOptions::CONNECT_TIMEOUT => 30.0,
            RequestOptions::HEADERS => [
                'Authorization' => 'Bearer ' . $token,
                'Accept' => 'application/json',
            ],
        ], $guzzleOptions);

        if ($proxy !== null) {
            $options[RequestOptions::PROXY] = $proxy;
        }

        $this->client = new Client($options);
    }

    /**
     * @return array<string, mixed>
     */
    public function request(string $method, string $path, array $params = []): array
    {
        $path = ltrim($path, '/');

        $options = [];
        if ($method === 'GET' || $method === 'DELETE') {
            $options[RequestOptions::QUERY] = $params;
        } else {
            $options[RequestOptions::FORM_PARAMS] = $params;
        }

        return $this->requestWithRetry($method, $path, $options);
    }

    private function requestWithRetry(string $method, string $path, array $options): array
    {
        $attempt = 0;

        while (true) {
            try {
                $response = $this->client->request($method, $path, $options);
                return $this->handleResponse($response);
            } catch (RequestException $e) {
                $response = $e->getResponse();
                $statusCode = $response?->getStatusCode() ?? 0;

                if ($this->isRetryable($statusCode) && $attempt < $this->maxRetries) {
                    $delay = $this->calculateDelay($attempt, $response);
                    usleep((int) ($delay * 1_000_000));
                    $attempt++;
                    continue;
                }

                throw $this->createApiException($e);
            } catch (ConnectException $e) {
                if ($attempt < $this->maxRetries) {
                    $delay = $this->calculateDelay($attempt, null);
                    usleep((int) ($delay * 1_000_000));
                    $attempt++;
                    continue;
                }

                throw new ServerException(
                    'Connection failed: ' . $e->getMessage(),
                    0,
                    $e,
                );
            }
        }
    }

    private function isRetryable(int $statusCode): bool
    {
        return in_array($statusCode, [429, 502, 503], true);
    }

    private function calculateDelay(int $attempt, ?ResponseInterface $response): float
    {
        if ($response !== null && $response->hasHeader('Retry-After')) {
            $retryAfter = (float) $response->getHeaderLine('Retry-After');
            if ($retryAfter > 0) {
                return min($retryAfter, 60.0);
            }
        }

        $delay = $this->retryBaseDelay * (2 ** $attempt);
        // Add jitter ±25%
        $jitter = $delay * 0.25 * (mt_rand() / mt_getrandmax() * 2 - 1);

        return min($delay + $jitter, 60.0);
    }

    private function handleResponse(ResponseInterface $response): array
    {
        $body = (string) $response->getBody();
        $data = json_decode($body, true);

        if (!is_array($data)) {
            throw new ApiException('Invalid JSON response: ' . $body, $response->getStatusCode());
        }

        return $data;
    }

    private function createApiException(RequestException $e): ApiException
    {
        $response = $e->getResponse();
        $statusCode = $response?->getStatusCode() ?? 0;
        $body = $response ? (string) $response->getBody() : '';
        $data = json_decode($body, true);
        $message = $data['message'] ?? $data['error_description'] ?? $e->getMessage();

        return match (true) {
            $statusCode === 401, $statusCode === 403 => new AuthException($message, $statusCode, $e),
            $statusCode === 429 => new RateLimitException($message, $statusCode, $e),
            $statusCode >= 500 => new ServerException($message, $statusCode, $e),
            default => new ApiException($message, $statusCode, $e),
        };
    }
}
