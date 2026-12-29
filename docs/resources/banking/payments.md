# Banking payments (v4)

Use `Bexio\Resources\Banking\Payments\Payment` for `/4.0/banking/payments`.
The legacy v3 IBAN/QR classes remain available for existing integrations.

Create with a bank account UUID in `account_id`, a `PaymentRecipient`, an amount,
ISO currency, execution date, `is_salary`, and `type` (`iban` or `qr`). The client
serializes amounts as JSON numbers even when a fetched amount is a string.
Bexio documents `is_salary: true` as valid for IBAN payments only.
`refresh()`, `save()` and `delete()` use the payment UUID when available.

Updates include the payment `type`: the live API requires it although the
published update schema omits it. QR requests omit the IBAN-only `allowance`
field. Optional unset fields are omitted when the API rejects explicit nulls.

Bexio replaces the whole payment on update and blanks optional fields that are
missing from the request. The client therefore always sends every updatable
field the instance holds, and `only()` and `except()` do not limit the update.
An instance with unset optional fields, such as a new one from `useClient()`,
blanks those fields at Bexio. Fetch the payment first, change it,
then call `update()`:

```php
$payment = Payment::useClient($client)->find($paymentId);
$payment->amount = 120.50;
$payment->update();
```

Bexio rejects updates of payments created with `is_salary: true`
("Payment not updatable").

QR payments support `qr_reference_number` and `additional_information` on both
create and update. For IBAN payments use `message`; the live API does not retain
QR additional information on an IBAN payment. `purchase_reference` is accepted
in create payloads and omitted from updates.

List pagination uses zero-based `page` and `per-page`. The builder's
`forPage(1, 20)` translates the public one-based page to API page zero.
`offset()` and `orderBy()` are unsupported.

Verified on 2026-12-29 with disposable, unsubmitted IBAN and QR payments,
including update and deletion. No transmission endpoint is invoked by these
operations. [Official contract](https://docs.bexio.com/#tag/Payments).
