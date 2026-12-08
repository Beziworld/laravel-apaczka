# Laravel Apaczka

[![tests](https://github.com/beziworld/laravel-apaczka/actions/workflows/tests.yml/badge.svg)](https://github.com/beziworld/laravel-apaczka/actions/workflows/tests.yml)
[![Latest Version](https://img.shields.io/packagist/v/beziworld/laravel-apaczka.svg)](https://packagist.org/packages/beziworld/laravel-apaczka)
[![License](https://img.shields.io/packagist/l/beziworld/laravel-apaczka.svg)](LICENSE.md)

Klient API v2 [Apaczka.pl](https://www.apaczka.pl) dla Laravela. Jedna integracja obsługuje wysyłki przez InPost, DPD,
DHL, UPS, Pocztę Polską (Pocztex), Orlen Paczkę i innych przewoźników:

- żądania podpisywane HMAC-SHA256, z błędami koperty zamienianymi na wyjątki
- wycena, zamówienia, anulowanie, etykiety (listy przewozowe) i protokoły nadania
- zamawianie kuriera, punkty (paczkomaty, punkty odbioru) i śledzenie
- podpisane webhooki śledzenia przekazywane jako zdarzenia Laravela

[English documentation](README.md)

## Instalacja

```bash
composer require beziworld/laravel-apaczka
php artisan vendor:publish --tag=apaczka-config   # opcjonalnie
```

```dotenv
APACZKA_APP_ID=twoje-app-id        # panel: Ustawienia > API (aplikacja WebAPI)
APACZKA_APP_SECRET=twoj-app-secret
APACZKA_SANDBOX=false              # true = panel-sandbox.apaczka.pl
```

## Wycena i nadanie paczki

```php
use Beziworld\Apaczka\Data\Address;
use Beziworld\Apaczka\Data\OrderRequest;
use Beziworld\Apaczka\Data\Parcel;
use Beziworld\Apaczka\Facades\Apaczka;

$order = new OrderRequest(
    serviceId: 41,                                       // Paczkomat InPost; identyfikatory z serviceStructure()
    sender: new Address('Sklep ACME', 'ul. Prosta 1', '00-001', 'Warszawa', email: 'sklep@acme.pl', phone: '500600700'),
    receiver: new Address('Jan Kowalski', 'ul. Długa 5/3', '30-001', 'Kraków',
        email: 'jan@example.com', phone: '600700800', pointId: 'KRA01M'),   // paczkomat lub punkt
    parcels: [new Parcel(length: 38, width: 64, height: 8, weight: 2.5)],
    content: 'Książki',
    codAmount: 149.99,                                   // w złotych; zamieniane na grosze
    codBankAccount: '61109010140000071219812874',
    declaredValue: 200,
    pushTrackingUrl: route('apaczka.webhook'),
);

$prices = Apaczka::valuation($order);   // [41 => ['price' => 1200, 'price_gross' => 1476]] w groszach

$created = Apaczka::sendOrder($order);
$created->id;              // identyfikator zamówienia Apaczki
$created->waybillNumber;   // numer listu przewozowego

$pdf = Apaczka::waybill($created->id);   // etykieta, binarny PDF
```

Bez `pickupDate` nadawca sam nadaje paczkę. Przekaż `pickupDate: now()->addDay(), pickupFrom: '10:00', pickupTo: '15:00'`,
aby zamówić kuriera razem z zamówieniem, albo użyj później `Apaczka::pickup()` / `Apaczka::batchPickup()`.

`sendOrder()` nie jest idempotentne i nigdy nie jest automatycznie ponawiane: po przekroczeniu czasu sprawdź
`Apaczka::orders()`, zanim wyślesz zamówienie ponownie.

## Pozostałe operacje

```php
Apaczka::serviceStructure();                    // usługi, opcje, typy przesyłek
Apaczka::points('INPOST');                      // list<Point>: id, adres, współrzędne, cod/send/deliver
Apaczka::tracking('6800000000000');             // Tracking: usługa, zdarzenia (od najnowszego), isDelivered()
Apaczka::pickupHours('00-001', serviceId: 21);  // dostępne okna odbioru
Apaczka::turnIn([123, 124]);                    // protokół nadania, binarny PDF
Apaczka::dispatchCode(123);                     // kod nadania
Apaczka::cancelOrder(123);
Apaczka::call('check_data/', ['vat_id' => 'PL5261040828']);   // dowolna inna metoda API v2
```

## Webhook śledzenia

Pakiet rejestruje `POST /apaczka/webhook` (nazwa trasy `apaczka.webhook`). Ustaw ten adres jako webhook śledzenia
aplikacji WebAPI albo przekazuj go w każdym zamówieniu jako `pushTrackingUrl`. Każde powiadomienie jest weryfikowane
HMAC-SHA256 i przekazywane jako zdarzenie:

```php
use Beziworld\Apaczka\Events\TrackingStatusChanged;

Event::listen(function (TrackingStatusChanged $event): void {
    $shipment = Shipment::where('apaczka_order_id', $event->notification->orderId)->first();
    $status = $event->notification->latest()?->status;   // np. ON_THE_WAY, DELIVERED, RETURNED
    // ...
});
```

Apaczka ponawia powiadomienie, dopóki nie dostanie HTTP 200, więc listenery muszą być idempotentne. Statusy webhooka
różnią się od statusów odpytywania (np. `CANCELED` zamiast `CANCELLED`; `SENT` oznacza wypłatę pobrania). Czas
w webhookach jest podany w strefie Europe/Warsaw.

Konfiguracja: `APACZKA_WEBHOOK_ENABLED`, `APACZKA_WEBHOOK_PATH` oraz `apaczka.webhook.middleware` (domyślnie `api`).

## Testy w aplikacji

`Apaczka::fake()` odpowiada na każdą metodę API przygotowaną kopertą odpowiedzi na endpointach sandbox i produkcji, więc
w testach działa prawdziwy klient, podpisywanie zapytań i obiekty danych, bez połączenia z siecią. Asercje widzą tylko
zapytania wysłane do Apaczki; metoda bez przygotowanej odpowiedzi kończy się kopertą błędu.

```php
use Beziworld\Apaczka\Facades\Apaczka;

Apaczka::fake();   // zamówienie 123456 z listem 6800000000000, list przewozowy PDF, doręczenie w śledzeniu, jeden punkt
Apaczka::fake(['tracking/*' => ['service' => 'InPost', 'data' => []]]);   // nadpisanie metody

Apaczka::assertShipmentCreated(fn (array $order) => $order['service_id'] === 41);
Apaczka::assertLabelRequested(123456);
Apaczka::assertPickupOrdered();
Apaczka::assertNothingSent();
```

## Niezawodność i diagnostyka

- **Ponawianie:** błędy połączenia, HTTP 429 i 5xx metod tylko do odczytu (struktura usług, wycena, zamówienia, listy
  przewozowe, kody nadania, godziny odbioru, punkty i śledzenie) są ponawiane z rosnącym opóźnieniem
  (`APACZKA_RETRY_ATTEMPTS=3`, `APACZKA_RETRY_SLEEP=200` ms, `1` wyłącza). Koperty błędów są odpowiedzią API i nie są
  ponawiane. `order_send/`, `cancel_order/`, `pickup/`, `batch_pickup/` i `turn_in/` nigdy nie są ponawiane.
- **Logi:** `APACZKA_LOG_CHANNEL` wskazuje kanał logów, do którego trafia metoda, URL, status i czas każdego zapytania.
  Treść, nagłówki, podpisy i dane dostępowe nigdy nie są logowane.
- **Sprawdzenie połączenia:** `php artisan apaczka:ping` weryfikuje dane dostępowe i podpis zapytania metodą struktury
  usług, tylko do odczytu.
- **About:** `php artisan about` pokazuje środowisko, obecność danych dostępowych, ścieżkę webhooka i kanał logów.

Zmiany statusów przychodzą przez webhook śledzenia opisany wyżej, więc pakiet nie potrzebuje komendy odpytującej.

## Błędy

Apaczka odpowiada na każde wywołanie kodem HTTP 200, a wynik podaje w treści. Klient rzuca `ApiException` dla każdego
`status` różnego od 200, z metodami `apiStatus()`, `route()` i `isSignatureError()`. Błędy połączenia również trafiają
do `ApiException`. Brak danych dostępowych zgłasza `InvalidConfiguration`.

## Rozwój

```bash
composer install
composer ci   # pint --test, phpstan (poziom 8), pest
```

## Autor

Pakiet tworzy i rozwija **Kamil Ćwiertnia**, [beziworld.eu](https://beziworld.eu), [biuro@beziworld.eu](mailto:biuro@beziworld.eu).
Potrzebujesz integracji wysyłek dla swojego sklepu? Zapraszam do kontaktu przez [beziworld.eu](https://beziworld.eu).

## Licencja

MIT. Pakiet nie jest powiązany z Apaczka.pl ani z Alsendo.
