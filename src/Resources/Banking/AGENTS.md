# Banking

Rules for payments. They add to the repository's root `AGENTS.md`.

## Banking payments

- V4 payment instance refresh/delete/save uses `uuid` when present. Create/update bodies serialize `amount` as a JSON number, including hydrated string amounts.
- Live v4 updates require `type` even though the public update schema omits it. QR payloads omit the IBAN-only `allowance`; QR reference and additional information remain writable.

- The live `/4.0/banking/payments` index may return payment UUIDs that immediately 404 on `GET /4.0/banking/payments/{payment_id}` in the shared test account.
- Tests for `Payment::find()` therefore create, read and delete their own payment, as in `tests/Resources/Banking/PaymentRequestsTest.php`, instead of reading an indexed one. The list shows a new payment immediately and with the same `uuid`.
