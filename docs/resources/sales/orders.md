# Orders

`Order` covers sales orders and exposes both the standard resource operations and an order-specific query builder. Unfiltered queries use `GET /2.0/kb_order`, and filtered queries switch to `POST /2.0/kb_order/search`.

## Setup

```php
use Bexio\BexioClient;
use Bexio\Resources\Sales\ItemPositions\ItemPositionCustom;
use Bexio\Resources\Sales\Orders\Enums\OrderRepetitionMonthlySchedule;
use Bexio\Resources\Sales\Orders\Enums\OrderRepetitionWeekday;
use Bexio\Resources\Sales\Orders\Enums\OrderStatus;
use Bexio\Resources\Sales\Orders\Order;
use Bexio\Resources\Sales\Orders\OrderRepetition;
use Bexio\Support\Data\SearchCriteria;

$client = app(BexioClient::class);
```

## Fetch Orders

```php
$orders = Order::useClient($client)
    ->query()
    ->limit(20)
    ->orderBy('updated_at', 'desc')
    ->get();

$order = Order::useClient($client)->find(1);
```

## Search Orders

```php
$orders = Order::useClient($client)
    ->query()
    ->status(OrderStatus::PENDING)
    ->validFrom('2026-01-01')
    ->where('document_nr', SearchCriteria::EQUAL, 'AU-00001')
    ->orderBy('updated_at', 'desc')
    ->get();
```

## Status Filters

- `OrderStatus::PENDING` (`5`)
- `OrderStatus::DONE` (`6`)
- `OrderStatus::PARTIAL` (`15`)
- `OrderStatus::CANCELED` (`21`)

## Date Helpers

```php
$orders = Order::useClient($client)
    ->query()
    ->statusIn([OrderStatus::PENDING, OrderStatus::PARTIAL])
    ->validBetween('2026-01-01', '2026-01-31')
    ->get();
```

## Create An Order

```php
$order = new Order(
    title: 'API order',
    contact_id: 1,
    is_valid_from: '2026-01-01',
);

$order->positions->add(new ItemPositionCustom(
    amount: '1',
    text: 'Consulting',
    unit_price: '100.00',
    account_id: 1,
    tax_id: 1,
));

$created = $order->attachClient($client)->create();
```

## Update And Delete

```php
$order = Order::useClient($client)->find(1);

$order->title = 'Updated order title';
$updated = $order->save();

$updated->delete();
```

## Project link and manual addresses

A fetched document keeps its project link and manual addresses when you update it:

- `pr_project_id` is filled from the returned `project_id`. Set `pr_project_id = null` after a fetch to unlink the project.
- Null manual addresses are left out of the request, so Bexio keeps the current address. Set `contact_address_manual` or `delivery_address_manual` to `''` to blank it.

## Download A PDF

```php
$pdf = Order::useClient($client)->pdf(1);

file_put_contents($pdf->name, $pdf->decodedContent());
```

## Manage Repetition

```php
$repetition = OrderRepetition::weekly(
    start: '2026-05-01',
    end: '2026-12-31',
    interval: 2,
    weekdays: [
        OrderRepetitionWeekday::MONDAY,
        OrderRepetitionWeekday::FRIDAY,
    ],
);

$updated = Order::useClient($client)->updateRepetition($repetition, 1);
$current = Order::useClient($client)->getRepetition(1);

Order::useClient($client)->deleteRepetition(1);
```

`getRepetition()` returns `null` for an order without a repetition.

Monthly repetitions use `OrderRepetitionMonthlySchedule`:

```php
$repetition = OrderRepetition::monthly(
    start: '2026-05-01',
    schedule: OrderRepetitionMonthlySchedule::FIXED_DAY,
);
```

## Convert Orders

```php
$order = Order::useClient($client)->find(1);

$delivery = $order->createDelivery();
$invoice = $order->createInvoice();
```

You can also call conversions from a client-bound shell when you only have the order id:

```php
$invoice = Order::useClient($client)->createInvoice(1);
```

## Notes

- Unfiltered order queries use `GET /2.0/kb_order` and support `orderBy()`, `limit()`, `offset()`, `forPage()`, and `first()`.
- The order query builder switches to `POST /2.0/kb_order/search` as soon as a search clause is added.
- Supported order helpers are `status()`, `statusIn()`, `validFrom()`, `validTo()`, and `validBetween()`.
- Outgoing create payloads automatically strip response-only and API-rejected fields before the request is sent.
- Sales documents containing `ItemPositionArticle` are created as an empty document first, then positions are added through the dedicated item position endpoints so `article_id` is not sent to strict create widget schemas.
- Outgoing update payloads strip response-only fields and positions. Manage positions through item position endpoints.
- Updating an existing `ItemPositionArticle` keeps the current linked item; `article_id` and response-only nesting context are omitted from update payloads. Delete and recreate the article position to link a different item.
- PDF responses are returned as a `DocumentPdf` DTO with base64 `content` and `decodedContent()`.
- Repetition helpers use `OrderRepetition` plus enums for type-specific values such as weekdays and monthly schedules.
- `createDelivery()` and `createInvoice()` call the Bexio conversion endpoints and automatically send source-position references when no explicit conversion positions are provided.
