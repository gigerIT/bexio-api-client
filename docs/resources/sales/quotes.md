# Quotes

`Quote` covers sales quotes and exposes both the standard resource operations and a quote-specific query builder. Unfiltered queries use `GET /2.0/kb_offer`, and filtered queries switch to `POST /2.0/kb_offer/search`.

## Setup

```php
use Bexio\BexioClient;
use Bexio\Resources\Sales\ItemPositions\ItemPositionCustom;
use Bexio\Resources\Sales\Quotes\Enums\QuoteStatus;
use Bexio\Resources\Sales\Quotes\Quote;
use Bexio\Support\Data\SearchCriteria;

$client = app(BexioClient::class);
```

## Fetch Quotes

```php
$quotes = Quote::useClient($client)
    ->query()
    ->limit(20)
    ->orderBy('updated_at', 'desc')
    ->get();

$quote = Quote::useClient($client)->find(1);
```

## Search Quotes

```php
$quotes = Quote::useClient($client)
    ->query()
    ->status(QuoteStatus::DRAFT)
    ->validBetween('2026-04-01', '2026-04-15')
    ->where('title', SearchCriteria::LIKE, 'API quote')
    ->orderBy('updated_at', 'desc')
    ->get();
```

## Create And Delete

```php
$quote = new Quote(
    title: 'API quote',
    contact_id: 1,
    is_valid_from: '2026-04-01',
    is_valid_until: '2026-04-15',
    positions: collect(),
);

$quote->positions->add(new ItemPositionCustom(
    amount: '1',
    text: 'Consulting',
    unit_price: '100.00',
    account_id: 1,
    tax_id: 1,
));

$created = $quote->attachClient($client)->create();

$created->delete();
```

## Convert Quotes

Quote conversion endpoints require the quote to be accepted in Bexio before conversion.

```php
$quote = Quote::useClient($client)->find(1);

$order = $quote->createOrder();
$invoice = $quote->createInvoice();
```

You can also call conversions from a client-bound shell when you only have the quote id:

```php
$order = Quote::useClient($client)->createOrder(1);
```

## Notes

- Unfiltered quote queries use `GET /2.0/kb_offer` and support `orderBy()`, `limit()`, `offset()`, `forPage()`, and `first()`.
- The quote query builder switches to `POST /2.0/kb_offer/search` as soon as a search clause is added.
- Supported quote helpers are `status()`, `statusIn()`, `validFrom()`, `validTo()`, and `validBetween()`.
- `validTo()` and `validBetween()` filter on `is_valid_until`, which matches the live quote search endpoint.
- Quotes containing `ItemPositionArticle` are created as an empty quote first, then positions are added through the dedicated item position endpoints so `article_id` is not sent to strict quote-create widget schemas.
- `createOrder()` and `createInvoice()` call the Bexio conversion endpoints and automatically send source-position references when no explicit conversion positions are provided.

## Manual addresses and project references

Create/update accepts `contact_address_manual` and `delivery_address_manual`.
Use `delivery_address_type: 1` for a manual delivery address. Read the resulting
formatted `contact_address` and `delivery_address` from the response.
`project_id` is response metadata; write a project link using `pr_project_id`.
`network_link` can be null. Use `template_slug` instead of deprecated logopaper
identifiers. Disposable create/update was verified on 2026-10-02.

A fetched document keeps its project link and manual addresses when you update it:

- `pr_project_id` is filled from the returned `project_id`. Set `pr_project_id = null` after a fetch to unlink the project.
- Null manual addresses are left out of the request, so Bexio keeps the current address. Set `contact_address_manual` or `delivery_address_manual` to `''` to blank it.

`copy()` without a payload keeps the project of a fetched quote.

## Sending by email

The message must contain `[Network Link]`, the only placeholder Bexio documents.
Fill in every other value before sending; see [sending invoices](invoices.md#sending-by-email).

```php
use Bexio\Resources\Sales\Email\Email;

$quote->send(new Email(
    recipient_email: $recipient,
    subject: 'Your quote',
    message: "Hello {$name}, amount: {$total}. [Network Link]",
));
```
