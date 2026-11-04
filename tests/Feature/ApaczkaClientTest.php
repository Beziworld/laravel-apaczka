<?php

declare(strict_types=1);

use Beziworld\Apaczka\ApaczkaConfig;
use Beziworld\Apaczka\Data\Address;
use Beziworld\Apaczka\Data\OrderRequest;
use Beziworld\Apaczka\Data\Parcel;
use Beziworld\Apaczka\Exceptions\ApaczkaException;
use Beziworld\Apaczka\Exceptions\ApiException;
use Beziworld\Apaczka\Exceptions\InvalidConfiguration;
use Beziworld\Apaczka\Facades\Apaczka;
use Beziworld\Apaczka\Tests\TestCase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

const SANDBOX = 'https://panel-sandbox.apaczka.pl/api/v2/';

/**
 * @param array<array-key, mixed>|null $response
 */
function envelope(?array $response, int $status = 200, string $message = ''): array
{
    return ['status' => $status, 'message' => $message, 'response' => $response];
}

function sampleOrder(): OrderRequest
{
    return new OrderRequest(
        serviceId: 41,
        sender: new Address('Sklep ACME', 'ul. Prosta 1', '00-001', 'Warszawa', email: 'sklep@acme.pl', phone: '500600700'),
        receiver: new Address('Jan Kowalski', 'ul. Długa 5/3', '30-001', 'Kraków', email: 'jan@example.com', phone: '600700800', pointId: 'KRA01M'),
        parcels: [new Parcel(38, 64, 8, 2.5)],
        content: 'Książki',
        codAmount: 149.99,
        codBankAccount: '61109010140000071219812874',
        declaredValue: 200,
        options: [58 => 1],
        pushTrackingUrl: 'https://shop.test/apaczka/webhook',
    );
}

it('signs every request with HMAC-SHA256 over app_id, route, request and expires', function (): void {
    Http::fake([SANDBOX . 'order_send/' => Http::response(envelope(['order' => ['id' => 123456, 'service_id' => 41, 'waybill_number' => '6800000000000', 'tracking_url' => 'https://track.test/680', 'status' => 'NEW']]))]);

    $order = Apaczka::sendOrder(sampleOrder());

    expect($order->id)->toBe(123456)
        ->and($order->waybillNumber)->toBe('6800000000000')
        ->and($order->status)->toBe('NEW');

    Http::assertSent(function (Request $request): bool {
        $expected = hash_hmac('sha256', sprintf('%s:%s:%s:%s', TestCase::APP_ID, 'order_send/', $request['request'], $request['expires']), TestCase::APP_SECRET);
        $payload = json_decode((string) $request['request'], true);
        $order = $payload['order'];

        return $request->method() === 'POST'
            && $request->isForm()
            && $request['app_id'] === TestCase::APP_ID
            && hash_equals($expected, (string) $request['signature'])
            && (int) $request['expires'] > time()
            && (int) $request['expires'] <= time() + 900
            && $order['service_id'] === 41
            && $order['pickup'] === ['type' => 'SELF']
            && $order['cod'] === ['amount' => 14999, 'currency' => 'PLN', 'bankaccount' => '61109010140000071219812874']
            && $order['shipment_value'] === 20000
            && $order['option'] === ['58' => 1]
            && $order['address']['receiver']['foreign_address_id'] === 'KRA01M'
            && $order['address']['sender']['country_code'] === 'PL'
            && ! array_key_exists('line2', $order['address']['sender'])
            && $order['shipment'][0] === ['shipment_type_code' => 'PACZKA', 'dimension1' => 38, 'dimension2' => 64, 'dimension3' => 8, 'weight' => 2.5, 'is_nstd' => 0]
            && $order['content'] === 'Książki'
            && $order['push_tracking_url'] === 'https://shop.test/apaczka/webhook';
    });
});

it('orders a courier pickup with the order when a date is given', function (): void {
    Http::fake([SANDBOX . '*' => Http::response(envelope(['order' => ['id' => 1]]))]);

    Apaczka::sendOrder(new OrderRequest(
        serviceId: 21,
        sender: new Address('A', 'B 1', '00-001', 'Warszawa'),
        receiver: new Address('C', 'D 2', '00-002', 'Warszawa', isResidential: true),
        parcels: [new Parcel(10, 10, 10, 1, nonStandard: true)],
        pickupDate: new DateTimeImmutable('2026-11-05'),
        pickupFrom: '10:00',
        pickupTo: '15:00',
        zebraLabel: true,
    ));

    Http::assertSent(function (Request $request): bool {
        $order = json_decode((string) $request['request'], true)['order'];

        return $order['pickup'] === ['type' => 'COURIER', 'date' => '2026-11-05', 'hours_from' => '10:00', 'hours_to' => '15:00']
            && $order['is_zebra'] === 1
            && $order['address']['receiver']['is_residential'] === 1
            && $order['shipment'][0]['is_nstd'] === 1
            && ! isset($order['cod'], $order['option']);
    });
});

it('sends an empty JSON object for methods without payload', function (): void {
    Http::fake([SANDBOX . 'order/77/' => Http::response(envelope(['order' => ['id' => 77, 'price' => 1299, 'price_gross' => 1598]]))]);

    $order = Apaczka::order(77);

    expect($order->priceGross)->toBe(1598);
    Http::assertSent(fn(Request $request): bool => $request['request'] === '{}');
});

it('prices an order per service in grosze', function (): void {
    Http::fake([SANDBOX . 'order_valuation/' => Http::response(envelope(['price_table' => ['41' => ['price' => 1200, 'price_gross' => 1476], '21' => ['price' => '1500', 'price_gross' => '1845'], 'x' => 'bad']]))]);

    expect(Apaczka::valuation(sampleOrder()->toArray()))->toBe([
        41 => ['price' => 1200, 'price_gross' => 1476],
        21 => ['price' => 1500, 'price_gross' => 1845],
    ]);
});

it('lists, cancels and documents orders', function (): void {
    Http::fake([
        SANDBOX . 'orders/' => Http::response(envelope(['orders' => [['id' => 1, 'status' => 'NEW'], ['id' => 2], 'bad']])),
        SANDBOX . 'cancel_order/1/' => Http::response(envelope([])),
        SANDBOX . 'waybill/1/' => Http::response(envelope(['waybill' => base64_encode('%PDF-label'), 'type' => 'pdf'])),
        SANDBOX . 'turn_in/' => Http::response(envelope(['turn_in' => base64_encode('%PDF-protocol')])),
        SANDBOX . 'dispatch_code/1/' => Http::response(envelope(['dispatch_code' => '123456'])),
        SANDBOX . 'waybill/2/' => Http::response(envelope(['waybill' => ''])),
    ]);

    expect(Apaczka::orders(limit: 100))->toHaveCount(2)
        ->and(Apaczka::waybill(1))->toBe('%PDF-label')
        ->and(Apaczka::turnIn([1, 2]))->toBe('%PDF-protocol')
        ->and(Apaczka::dispatchCode(1))->toBe(['dispatch_code' => '123456'])
        ->and(fn() => Apaczka::waybill(2))->toThrow(ApaczkaException::class, 'no waybill');

    Apaczka::cancelOrder(1);

    Http::assertSent(fn(Request $request): bool => str_ends_with($request->url(), 'orders/') && json_decode((string) $request['request'], true) === ['page' => 1, 'limit' => 25]);
    Http::assertSent(fn(Request $request): bool => str_ends_with($request->url(), 'turn_in/') && json_decode((string) $request['request'], true) === ['order_ids' => [1, 2]]);
});

it('handles pickups', function (): void {
    Http::fake([
        SANDBOX . 'pickup_hours/' => Http::response(envelope(['hours' => [['date' => '2026-11-05', 'hours' => ['09:00-16:00']]]])),
        SANDBOX . 'pickup/5/' => Http::response(envelope(['pickup_number' => 'P1'])),
        SANDBOX . 'batch_pickup/' => Http::response(envelope(['pickup_number' => 'P2'])),
    ]);

    expect(Apaczka::pickupHours('00-001', 21))->toHaveKey('hours')
        ->and(Apaczka::pickup(5, '2026-11-05', '09:00', '16:00'))->toBe(['pickup_number' => 'P1'])
        ->and(Apaczka::batchPickup([5, 6], new DateTimeImmutable('2026-11-05'), '09:00', '16:00'))->toBe(['pickup_number' => 'P2']);

    Http::assertSent(fn(Request $request): bool => str_ends_with($request->url(), 'pickup/5/') && json_decode((string) $request['request'], true) === ['date' => '2026-11-05', 'hour_from' => '09:00', 'hour_to' => '16:00']);
    Http::assertSent(fn(Request $request): bool => str_ends_with($request->url(), 'pickup_hours/') && json_decode((string) $request['request'], true) === ['postal_code' => '00-001', 'service_id' => 21]);
});

it('reads parcel points', function (): void {
    Http::fake([SANDBOX . 'points/INPOST/' => Http::response(envelope(['points' => [
        'KRA01M' => [
            'foreign_address_id' => 'KRA01M',
            'type' => 'INPOST',
            'subtype' => 'parcel_locker',
            'name' => 'KRA01M',
            'address' => ['street' => 'Długa', 'house_number' => '5', 'flat_number' => '3', 'postal_code' => '30-001', 'city' => 'Kraków', 'country_code' => 'PL', 'latitude' => '50.06', 'longitude' => 19.94],
            'option_cod' => 1,
            'option_send' => true,
            'option_deliver' => 0,
            'open_hours' => ['monday' => '24h'],
        ],
        'broken' => 'x',
    ]]))]);

    $points = Apaczka::points('inpost');

    expect($points)->toHaveCount(1)
        ->and($points[0]->id)->toBe('KRA01M')
        ->and($points[0]->street)->toBe('Długa 5/3')
        ->and($points[0]->latitude)->toBe(50.06)
        ->and($points[0]->cod)->toBeTrue()
        ->and($points[0]->deliver)->toBeFalse()
        ->and($points[0]->openingHours)->toBe(['monday' => '24h']);

    Http::assertSent(fn(Request $request): bool => json_decode((string) $request['request'], true) === ['country_code' => 'PL']);
});

it('tracks a waybill', function (): void {
    Http::fake([SANDBOX . 'tracking/680%2F1/' => Http::response(envelope(['service' => 'InPost Paczkomaty', 'data' => [
        ['status' => 'DELIVERED', 'status_original' => 'Doręczona', 'description' => 'Paczka odebrana', 'place' => 'Kraków', 'updated_at' => '2026-11-04T12:00:00+00:00'],
        ['status' => 'IN_TRANSIT', 'updated_at' => '2026-11-03T08:00:00+00:00'],
    ]]))]);

    $tracking = Apaczka::tracking('680/1');

    expect($tracking->service)->toBe('InPost Paczkomaty')
        ->and($tracking->isDelivered())->toBeTrue()
        ->and($tracking->latest()?->originalStatus)->toBe('Doręczona')
        ->and($tracking->latest()?->occurredAt?->toIso8601String())->toBe('2026-11-04T12:00:00+00:00')
        ->and($tracking->events[1]->isDelivered())->toBeFalse();
});

it('turns error envelopes, HTTP errors and connection failures into exceptions', function (): void {
    Http::fake([
        SANDBOX . 'order_send/' => Http::response(envelope(null, 400, 'Invalid signature')),
        SANDBOX . 'service_structure/' => Http::response('Bad gateway', 502),
    ]);

    try {
        Apaczka::sendOrder(sampleOrder());
        $this->fail('Expected an exception.');
    } catch (ApiException $exception) {
        expect($exception->apiStatus())->toBe(400)
            ->and($exception->route())->toBe('order_send/')
            ->and($exception->isSignatureError())->toBeTrue()
            ->and($exception->getMessage())->toBe('Apaczka order_send/ failed (400): Invalid signature');
    }

    expect(fn() => Apaczka::serviceStructure())->toThrow(ApiException::class, 'HTTP status 502');

    Http::fake(fn() => throw new ConnectionException('timed out'));

    expect(fn() => Apaczka::call('/service_structure/'))->toThrow(ApiException::class, 'Could not connect to Apaczka: timed out');
});

it('reads the configuration', function (): void {
    $config = ApaczkaConfig::fromArray(['app_id' => ' id ', 'app_secret' => 'secret', 'sandbox' => 'false', 'timeout' => 0]);

    expect($config->appId)->toBe('id')
        ->and($config->sandbox)->toBeFalse()
        ->and($config->timeout)->toBe(30)
        ->and($config->baseUrl())->toBe('https://www.apaczka.pl/api/v2/')
        ->and(Apaczka::config()->baseUrl())->toBe(SANDBOX)
        ->and(fn() => ApaczkaConfig::fromArray(['app_id' => 'x']))->toThrow(InvalidConfiguration::class, 'APACZKA_APP_SECRET')
        ->and(fn() => ApaczkaConfig::fromArray([]))->toThrow(InvalidConfiguration::class, 'APACZKA_APP_ID');
});
