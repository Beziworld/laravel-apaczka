# Laravel Apaczka

[![tests](https://github.com/beziworld/laravel-apaczka/actions/workflows/tests.yml/badge.svg)](https://github.com/beziworld/laravel-apaczka/actions/workflows/tests.yml)
[![Latest Version](https://img.shields.io/packagist/v/beziworld/laravel-apaczka.svg)](https://packagist.org/packages/beziworld/laravel-apaczka)
[![License](https://img.shields.io/packagist/l/beziworld/laravel-apaczka.svg)](LICENSE.md)

[Apaczka.pl](https://www.apaczka.pl) API v2 client for Laravel. One integration ships parcels with InPost, DPD, DHL,
UPS, Poczta Polska (Pocztex), Orlen Paczka and more:

- HMAC-SHA256 signed requests, with the error envelope turned into exceptions
- price valuation, orders, cancellation, labels (waybills) and handover protocols
- courier pickups, parcel points (lockers, pickup points) and tracking
- signed push tracking webhooks dispatched as Laravel events

[Polska wersja dokumentacji](README.pl.md)

## Installation

```bash
composer require beziworld/laravel-apaczka
php artisan vendor:publish --tag=apaczka-config   # optional
```

```dotenv
APACZKA_APP_ID=your-app-id         # panel: Settings > API (WebAPI application)
APACZKA_APP_SECRET=your-app-secret
APACZKA_SANDBOX=false              # true = panel-sandbox.apaczka.pl
```

## Price and send a parcel

```php
use Beziworld\Apaczka\Data\Address;
use Beziworld\Apaczka\Data\OrderRequest;
use Beziworld\Apaczka\Data\Parcel;
use Beziworld\Apaczka\Facades\Apaczka;

$order = new OrderRequest(
    serviceId: 41,                                       // InPost locker; ids come from serviceStructure()
    sender: new Address('ACME Shop', 'ul. Prosta 1', '00-001', 'Warszawa', email: 'shop@acme.pl', phone: '500600700'),
    receiver: new Address('Jan Kowalski', 'ul. Długa 5/3', '30-001', 'Kraków',
        email: 'jan@example.com', phone: '600700800', pointId: 'KRA01M'),   // locker or pickup point
    parcels: [new Parcel(length: 38, width: 64, height: 8, weight: 2.5)],
    content: 'Books',
    codAmount: 149.99,                                   // zloty; converted to grosze
    codBankAccount: '61109010140000071219812874',
    declaredValue: 200,
    pushTrackingUrl: route('apaczka.webhook'),
);

$prices = Apaczka::valuation($order);   // [41 => ['price' => 1200, 'price_gross' => 1476]] in grosze

$created = Apaczka::sendOrder($order);
$created->id;              // Apaczka order id
$created->waybillNumber;   // carrier waybill number

$pdf = Apaczka::waybill($created->id);   // label, binary PDF
```

Without `pickupDate` the parcel is dropped off by the sender. Pass `pickupDate: now()->addDay(), pickupFrom: '10:00',
pickupTo: '15:00'` to order a courier with the order, or use `Apaczka::pickup()` / `Apaczka::batchPickup()` later.

`sendOrder()` is not idempotent and is never retried automatically: on a timeout, check `Apaczka::orders()` before
sending again.

## Other operations

```php
Apaczka::serviceStructure();                    // services, options, parcel types
Apaczka::points('INPOST');                      // list<Point>: id, address, coordinates, cod/send/deliver
Apaczka::tracking('6800000000000');             // Tracking: service, events (newest first), isDelivered()
Apaczka::pickupHours('00-001', serviceId: 21);  // available courier windows
Apaczka::turnIn([123, 124]);                    // handover protocol, binary PDF
Apaczka::dispatchCode(123);                     // drop-off code
Apaczka::cancelOrder(123);
Apaczka::call('check_data/', ['vat_id' => 'PL5261040828']);   // any other API v2 method
```

## Push tracking webhook

The package registers `POST /apaczka/webhook` (route name `apaczka.webhook`). Set its URL as the tracking webhook
of the WebAPI application, or send it with each order as `pushTrackingUrl`. Every notification is verified with
HMAC-SHA256 and dispatched as an event:

```php
use Beziworld\Apaczka\Events\TrackingStatusChanged;

Event::listen(function (TrackingStatusChanged $event): void {
    $shipment = Shipment::where('apaczka_order_id', $event->notification->orderId)->first();
    $status = $event->notification->latest()?->status;   // e.g. ON_THE_WAY, DELIVERED, RETURNED
    // ...
});
```

Apaczka redelivers a notification until it gets HTTP 200, so make listeners idempotent. Webhook statuses differ from
polling statuses (for example `CANCELED` versus `CANCELLED`; `SENT` means a COD payout). Webhook timestamps are
Europe/Warsaw time.

Configuration: `APACZKA_WEBHOOK_ENABLED`, `APACZKA_WEBHOOK_PATH`, and `apaczka.webhook.middleware` (default `api`).

## Testing your application

`Apaczka::fake()` answers every API method with a canned response envelope on the sandbox and production endpoints,
so the real client, its request signing and its data objects run in your tests without network access. Assertions see
only requests sent to Apaczka; a method without a canned response fails with an error envelope.

```php
use Beziworld\Apaczka\Facades\Apaczka;

Apaczka::fake();   // order 123456 with waybill 6800000000000, PDF waybill, delivered tracking, one point
Apaczka::fake(['tracking/*' => ['service' => 'InPost', 'data' => []]]);   // override a method

$this->post('/orders/1001/ship');

Apaczka::assertShipmentCreated(fn (array $order) => $order['service_id'] === 41);
Apaczka::assertLabelRequested(123456);
Apaczka::assertPickupOrdered();
Apaczka::assertSentCount(3);
Apaczka::assertNothingSent();
```

## Reliability and diagnostics

- **Retries:** connection errors, HTTP 429 and 5xx responses of read-only methods (service structure, valuation,
  orders, waybills, dispatch codes, pickup hours, points and tracking) are retried with an exponential delay
  (`APACZKA_RETRY_ATTEMPTS=3`, `APACZKA_RETRY_SLEEP=200` ms, `1` disables it). Error envelopes are answers, not
  transient failures, and are not repeated. `order_send/`, `cancel_order/`, `pickup/`, `batch_pickup/` and `turn_in/`
  are never retried.
- **Logging:** set `APACZKA_LOG_CHANNEL` to a log channel to record the method, URL, status and duration of every
  request. Bodies, headers, signatures and credentials are never logged.
- **Health check:** `php artisan apaczka:ping` verifies the credentials and the request signature with the read-only
  service structure method.
- **About:** `php artisan about` shows the environment, whether the credentials are set, the webhook path and the log
  channel.

Status changes arrive through the push tracking webhook above, so the package needs no polling command.

## Errors

Apaczka answers every call with HTTP 200 and reports the outcome in the body. The client throws `ApiException` for
every non-200 `status`, with `apiStatus()`, `route()` and `isSignatureError()`. Connection failures are thrown as
`ApiException` too. Missing credentials raise `InvalidConfiguration`.

## Development

```bash
composer install
composer ci   # pint --test, phpstan (level 8), pest
```

## Author

Created and maintained by **Kamil Ćwiertnia**, [beziworld.eu](https://beziworld.eu).

- E-mail: [biuro@beziworld.eu](mailto:biuro@beziworld.eu)
- Issues: [GitHub issues](https://github.com/beziworld/laravel-apaczka/issues)

Need a shipping integration for your shop? Get in touch through [beziworld.eu](https://beziworld.eu).

### Other packages by the author

[laravel-inpost](https://github.com/beziworld/laravel-inpost) ·
[laravel-furgonetka](https://github.com/beziworld/laravel-furgonetka) ·
[laravel-dpd](https://github.com/beziworld/laravel-dpd) ·
[laravel-dhl-parcel](https://github.com/beziworld/laravel-dhl-parcel) ·
[laravel-orlen-paczka](https://github.com/beziworld/laravel-orlen-paczka)

## License

MIT. See [LICENSE.md](LICENSE.md). This package is not affiliated with Apaczka.pl or Alsendo.
