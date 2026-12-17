<?php

namespace Tests\Support;

use Stripe\HttpClient\ClientInterface;

/**
 * Stands in for Stripe's HTTP API: records what the app sends and answers with a canned reply.
 */
class FakeStripeHttpClient implements ClientInterface
{
    /** @var array<int, array{method: string, url: string, params: array, headers: array}> */
    public array $requests = [];

    public function __construct(
        private int $status = 200,
        private array $body = ['id' => 'cs_test_123', 'object' => 'checkout.session', 'url' => 'https://checkout.stripe.com/c/pay/cs_test_123'],
    ) {}

    public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null)
    {
        $this->requests[] = ['method' => $method, 'url' => $absUrl, 'params' => $params, 'headers' => $headers];

        return [json_encode($this->body), $this->status, []];
    }

    public function lastParams(): array
    {
        return end($this->requests)['params'];
    }
}
