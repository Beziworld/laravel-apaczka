<?php

declare(strict_types=1);

use Beziworld\Apaczka\ApaczkaClient;
use Beziworld\Apaczka\ApaczkaConfig;
use Beziworld\Apaczka\Exceptions\ApiException;
use Beziworld\Apaczka\Facades\Apaczka;
use Beziworld\Apaczka\Support\HttpLogger;
use Beziworld\Apaczka\Testing\ApaczkaFake;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\AssertionFailedError;

function reloadApaczka(array $values = []): void
{
    foreach ($values as $key => $value) {
        config()->set('apaczka.' . $key, $value);
    }

    app()->forgetInstance(ApaczkaConfig::class);
    app()->forgetInstance(ApaczkaClient::class);
    Apaczka::clearResolvedInstances();
}

beforeEach(function (): void {
    reloadApaczka(['retry.sleep' => 1]);
});

it('retries transient failures of read-only methods with the same signed request', function (): void {
    Http::fake([
        SANDBOX . 'tracking/*' => Http::sequence()->push('Bad gateway', 502)->push(envelope(['data' => []])),
        SANDBOX . 'points/*' => Http::sequence()->push('Too many requests', 429)->push(envelope(['points' => []])),
    ]);

    expect(Apaczka::tracking('680')->events)->toBe([])
        ->and(Apaczka::points('inpost'))->toBe([]);

    Http::assertSentCount(4);

    $signatures = Http::recorded()->map(fn(array $pair): string => (string) $pair[0]['signature'])->all();

    expect($signatures[0])->toBe($signatures[1]);
});

it('never retries methods that create or change something', function (): void {
    Http::fake([SANDBOX . '*' => Http::response('Service unavailable', 503)]);

    expect(fn() => Apaczka::sendOrder(sampleOrder()))->toThrow(ApiException::class, 'HTTP status 503')
        ->and(fn() => Apaczka::cancelOrder(1))->toThrow(ApiException::class)
        ->and(fn() => Apaczka::pickup(1, '2026-11-05', '09:00', '16:00'))->toThrow(ApiException::class)
        ->and(fn() => Apaczka::batchPickup([1], '2026-11-05', '09:00', '16:00'))->toThrow(ApiException::class)
        ->and(fn() => Apaczka::turnIn([1]))->toThrow(ApiException::class);

    Http::assertSentCount(5);
});

it('does not retry error envelopes', function (): void {
    Http::fake([SANDBOX . 'order/1/' => Http::response(envelope(null, 404, 'Order not found'))]);

    expect(fn() => Apaczka::order(1))->toThrow(ApiException::class, 'Order not found');

    Http::assertSentCount(1);
});

it('gives up after the configured attempts and retries connection errors', function (): void {
    reloadApaczka(['retry.attempts' => 2]);
    Http::fake([SANDBOX . 'orders/' => Http::response('Bad gateway', 502)]);

    expect(fn() => Apaczka::orders())->toThrow(ApiException::class, 'HTTP status 502');
    Http::assertSentCount(2);

    $attempts = 0;
    Http::fake(function () use (&$attempts): never {
        $attempts++;

        throw new ConnectionException('timed out');
    });

    expect(fn() => Apaczka::serviceStructure())->toThrow(ApiException::class, 'Could not connect to Apaczka')
        ->and($attempts)->toBe(2);
});

it('reads retry and log settings', function (): void {
    $config = ApaczkaConfig::fromArray(['app_id' => 'a', 'app_secret' => 'b', 'retry' => ['attempts' => '4', 'sleep' => 'x'], 'log' => ['channel' => ' stack ']]);

    expect($config->retryAttempts)->toBe(4)
        ->and($config->retrySleep)->toBe(200)
        ->and($config->logChannel)->toBe('stack')
        ->and($config->retryPolicy()->attempts)->toBe(4);
});

it('logs requests without the signature or credentials', function (): void {
    $logger = Mockery::mock(Psr\Log\LoggerInterface::class);
    $logger->shouldReceive('log')->once()->withArgs(fn(string $level, string $message, array $context): bool => $level === 'info'
        && $message === 'Apaczka API request'
        && $context['method'] === 'POST'
        && $context['url'] === SANDBOX . 'service_structure/'
        && ! str_contains(json_encode($context, JSON_THROW_ON_ERROR), 'test_app_secret'));
    Log::shouldReceive('channel')->with('apaczka-test')->andReturn($logger);
    reloadApaczka(['log.channel' => 'apaczka-test']);
    Http::fake([SANDBOX . 'service_structure/' => Http::response(envelope(['services' => []]))]);

    expect(Apaczka::serviceStructure())->toBe(['services' => []]);
});

it('masks credential-like query parameters in logged URLs', function (): void {
    expect(HttpLogger::maskedUrl('https://user:pw@api.test/api/v2/?signature=abc&page=1'))->toBe('https://api.test/api/v2/?signature=***&page=1');
});

it('adds a section to the about command', function (): void {
    Artisan::call('about', ['--only' => 'apaczka', '--json' => true]);

    $about = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

    expect($about['apaczka'])->toMatchArray([
        'environment' => 'sandbox',
        'webhook' => '/apaczka/webhook',
        'log_channel' => 'none',
    ])
        ->and($about['apaczka']['credentials'])->toContain('CONFIGURED')
        ->and(json_encode($about, JSON_THROW_ON_ERROR))->not->toContain('test_app_secret');
});

it('pings the API', function (): void {
    Apaczka::fake();

    $this->artisan('apaczka:ping')->expectsOutputToContain('Connected to Apaczka (sandbox): 1 services available.')->assertSuccessful();

    Apaczka::assertSent(fn(Request $request): bool => str_ends_with($request->url(), 'service_structure/'));
});

it('reports a failed ping', function (): void {
    Http::fake([SANDBOX . '*' => Http::response(envelope(null, 400, 'Invalid signature'))]);

    $this->artisan('apaczka:ping')->expectsOutputToContain('Invalid signature')->assertFailed();
});

it('fakes the whole shipping flow', function (): void {
    Apaczka::fake();

    $order = Apaczka::sendOrder(sampleOrder());

    expect($order->id)->toBe(ApaczkaFake::ORDER_ID)
        ->and($order->waybillNumber)->toBe(ApaczkaFake::WAYBILL)
        ->and(Apaczka::valuation(sampleOrder()))->toBe([41 => ['price' => 1200, 'price_gross' => 1476]])
        ->and(Apaczka::order($order->id)->id)->toBe(ApaczkaFake::ORDER_ID)
        ->and(Apaczka::orders())->toHaveCount(1)
        ->and(Apaczka::waybill($order->id))->toStartWith('%PDF')
        ->and(Apaczka::turnIn([$order->id]))->toStartWith('%PDF')
        ->and(Apaczka::dispatchCode($order->id))->toBe(['dispatch_code' => '123456'])
        ->and(Apaczka::pickupHours('00-001'))->toHaveKey('hours')
        ->and(Apaczka::pickup($order->id, '2026-11-05', '09:00', '16:00'))->toBe(['pickup_number' => 'P1'])
        ->and(Apaczka::points('inpost'))->toHaveCount(1)
        ->and(Apaczka::tracking(ApaczkaFake::WAYBILL)->isDelivered())->toBeTrue();

    Apaczka::cancelOrder($order->id);

    Apaczka::assertShipmentCreated(fn(array $payload): bool => $payload['service_id'] === 41);
    Apaczka::assertLabelRequested(ApaczkaFake::ORDER_ID);
    Apaczka::assertPickupOrdered();
    Apaczka::assertSentCount(12);
    expect(Apaczka::recorded())->toHaveCount(12);
});

it('fakes the production endpoint, overrides and unknown methods', function (): void {
    reloadApaczka(['sandbox' => false]);
    Apaczka::fake(['tracking/*' => ['service' => 'DPD', 'data' => []]]);

    expect(Apaczka::tracking('680')->service)->toBe('DPD')
        ->and(fn() => Apaczka::call('unknown_method/'))->toThrow(ApiException::class, 'No fake response');

    Apaczka::assertSent(fn(Request $request): bool => str_starts_with($request->url(), ApaczkaConfig::PRODUCTION_URL));
    Apaczka::assertSentCount(2);
});

it('fails assertions when nothing matches', function (): void {
    Apaczka::fake();
    Apaczka::assertNothingSent();
    Apaczka::assertNotSent();

    Apaczka::waybill(1);

    expect(fn() => Apaczka::assertShipmentCreated())->toThrow(AssertionFailedError::class)
        ->and(fn() => Apaczka::assertLabelRequested(2))->toThrow(AssertionFailedError::class)
        ->and(fn() => Apaczka::assertPickupOrdered())->toThrow(AssertionFailedError::class);

    Apaczka::assertLabelRequested();
});

it('ignores requests to other services in assertions', function (): void {
    Apaczka::fake();
    Http::fake(['https://other.test/*' => Http::response([])]);
    Http::get('https://other.test/ping');

    Apaczka::assertNothingSent();
});
