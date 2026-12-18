<?php

namespace Tests\Concerns;

use Stripe\ApiRequestor;
use Stripe\Exception\ApiConnectionException;
use Stripe\HttpClient\ClientInterface;
use Stripe\HttpClient\CurlClient;

/** A small in-memory Stripe behind the real SDK, so the tests cover the requests we really send. */
trait FakesStripe
{
    protected FakeStripe $stripe;

    protected function fakeStripe(): void
    {
        config([
            'cashier.key' => 'pk_test_fake',
            'cashier.secret' => 'sk_test_fake',
            'cashier.webhook.secret' => 'whsec_fake',
        ]);
        ApiRequestor::setHttpClient($this->stripe = new FakeStripe);
        $this->beforeApplicationDestroyed(fn () => ApiRequestor::setHttpClient(CurlClient::instance()));
    }
}

class FakeStripe implements ClientInterface
{
    /** @var array<string, array<string, mixed>> */
    public array $intents = [];

    /** @var list<array{string, string, array<string, mixed>}> */
    public array $requests = [];

    public bool $down = false;

    /** @param array<string, mixed> $changes */
    public function set(string $id, array $changes): void
    {
        $this->intents[$id] = [...$this->intents[$id], ...$changes];
    }

    /** The buyer's card was charged. */
    public function pay(string $id, int $refunded = 0): void
    {
        $this->set($id, ['status' => 'succeeded', 'last_payment_error' => null, 'latest_charge' => [
            'id' => 'ch_1', 'object' => 'charge', 'amount_refunded' => $refunded,
            'payment_method_details' => ['type' => 'card', 'card' => ['brand' => 'visa', 'last4' => '4242']],
        ]]);
    }

    public function count(string $method, string $path): int
    {
        return count(array_filter($this->requests, fn ($r) => $r[0] === $method && $r[1] === $path));
    }

    public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null)
    {
        if ($this->down) {
            throw new ApiConnectionException('Stripe is down');
        }

        $path = (string) parse_url($absUrl, PHP_URL_PATH);
        $this->requests[] = [$method, $path, $params];

        if ($path === '/v1/customers') {
            return $this->answer(['id' => 'cus_'.count($this->requests), 'object' => 'customer', ...$params]);
        }
        if ($path === '/v1/payment_intents') {
            $id = 'pi_'.(count($this->intents) + 1);

            return $this->answer($this->intents[$id] = [
                'id' => $id, 'object' => 'payment_intent', 'status' => 'requires_payment_method',
                'client_secret' => $id.'_secret', 'last_payment_error' => null, 'latest_charge' => null, ...$params,
            ]);
        }

        [, , , $id, $action] = [...explode('/', $path), null];
        if ($action === 'cancel') {
            if (in_array($this->intents[$id]['status'], ['succeeded', 'canceled', 'processing'], true)) {
                return $this->answer(['error' => ['type' => 'invalid_request_error', 'code' => 'payment_intent_unexpected_state', 'message' => 'No.']], 400);
            }
            $this->set($id, ['status' => 'canceled']);
        }

        return $this->answer($this->intents[$id]);
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array{string, int, array<string, string>}
     */
    private function answer(array $body, int $status = 200): array
    {
        return [json_encode($body), $status, []];
    }
}
