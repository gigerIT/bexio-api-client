# Banking

Rules for payments. They add to the repository's root `AGENTS.md`.

## Banking payments

- V4 payment instance refresh/delete/save uses `uuid` when present. Create/update bodies serialize `amount` as a JSON number, including hydrated string amounts.
- Live v4 updates require `type` even though the public update schema omits it. QR payloads omit the IBAN-only `allowance`; QR reference and additional information remain writable.
- `PUT /4.0/banking/payments/{uuid}` replaces the payment. Leaving out `message` (IBAN) or `additional_information` (QR) blanks it, and leaving out `is_editing_restricted` resets it to false. `Payment::toUpdateApi()` therefore ignores `only()` and `except()` and always sends the full body.
- Live updates require `type`, `recipient` with its full address, `amount`, `currency` and `execution_date`, plus `allowance` and `is_salary` for IBAN and `qr_reference_number` for QR. A QR update without `is_salary` is accepted, but whether Bexio keeps or resets it is not settled, because only false is valid there. The error for a missing field lists both payment schemas, so read only the one for your type; a missing `type` answers HTTP 500.
- Bexio rejects every update of a payment created with `is_salary: true` with HTTP 422 `Payment not updatable`. Test updates with `is_salary: false`.
- The live `/4.0/banking/payments` index may return payment UUIDs that immediately 404 on `GET /4.0/banking/payments/{payment_id}` in the shared test account.
- Tests for `Payment::find()` therefore create, read and delete their own payment, as in `tests/Resources/Banking/PaymentRequestsTest.php`, instead of reading an indexed one. The list shows a new payment immediately and with the same `uuid`.
