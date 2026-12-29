# Tests

Rules for writing and running tests. They add to the repository's root `AGENTS.md`. The commands are listed there.

## Test helpers

- `tests/Pest.php` helpers:
  - `testClient()` for live API via `BexioClient::testAccount()`
  - `testMockClient()` for Saloon mock responses
  - cached helpers: `testSaleTax()`, `testSalesAccount()`, `testAccountId()`, `testUserId()`, `testCurrencyId('CHF')`
  - `testContact()` returns one disposable contact per test file, also across a `->depends()` chain. `tests/TestCase.php` deletes it after the file, also when a test failed.
- Never use a fixed record id or account number in a live test, because a new trial company does not guarantee it. Take ids from the helpers above, the list endpoint, or a record the test created.
- `testSaleTax()` returns the account's first sales tax, a 0 % tax (`U00`) in the shared test account, so total or tax-amount assertions built on it pass for any tax mode. Tests that check tax amounts pick an active sales tax with `value > 0`, as in `tests/Resources/Sales/Invoices/InvoiceTaxModeTest.php`.
- Tests that need an existing item with a unit take it from `testItemWithUnit()`.
- Payment tests take their date from `nextPaymentExecutionDate()` and their account from `testBankAccountWithIban()`: Bexio rejects weekend dates first and a sender account without IBAN only after that. Purchase flows also need a calendar year for every date they book; guard it with `skipWithoutCalendarYearFor()`.
- Resource coverage should use real API requests. API key exists locally and CI. New API feature/resource tests should use `testClient()` and real Bexio endpoints, not mocks.
- `tests/Resources/LiveApiOperationCoverageTest.php` guards exposed `SHOW_REQUEST` operations: any resource advertising `find()` must have live resource-level show coverage and a matching README coverage-table row.
- Keep mocks/fixtures for narrow unit tests only: DTO, casting, request construction. Mocked tests alone are insufficient for new API features. Put tests that need no API in `tests/Unit/`: PR CI skips `tests/Resources/`, so a regression covered only there passes the PR.
- Existing live API patterns:
  - create/update/delete disposable records as in `tests/Resources/Contacts/Contacts/ContactRequestsTest.php`, `tests/Resources/Purchase/Bills/BillRequestsTest.php`, `tests/Resources/Sales/Invoices/InvoiceRequestsTest.php`
  - read/search/query-builder tests of a resource that the API can create and delete read their own disposable record, as in `tests/Resources/Other/Tasks/TaskRequestsTest.php`, `tests/Resources/Purchase/Expenses/ExpenseRequestsTest.php`. A missing record fails the test.
- Parallel live tests share one Bexio account. Do not assert that an unfiltered `orderBy('id', 'desc')` or `first()` result is the record just created by the current test; another worker may create a newer record. Scope the query by unique fixture data when testing a specific record, or assert only stable ordering/type/id invariants.
- Live files that share one record through `->depends()` (e.g. `$testOrder` in `tests/Resources/Sales/Orders/OrderRequestsTest.php`) delete it only in their final delete test. A `--filter` run must include that delete test and every test it depends on, or Pest skips it and the record stays in the shared account; delete leftovers yourself after such a run.
- For write endpoints, create prerequisite record in test instead of depending on existing account data.
- Bexio has no endpoint to delete a delivery (HTTP 501) and refuses to delete its order (HTTP 403), so every full run leaves one `Order to delivery` pair. Deleting a contact archives it, even with documents left.
- Skip for missing data only when the API cannot both create and delete the record, as with bank accounts, calendar years and business activities. Fetch a small live dataset first. The shared account has no bookings, so journal tests book a manual entry, which appears in `/3.0/accounting/journal` immediately and leaves it on delete.
- One Saloon fixture exists: `tests/Fixtures/Saloon/contacts/contacts/get.json`.

## Test environment behavior

- `tests/TestCase.php` loads `LaravelDataServiceProvider` and `BexioServiceProvider`.
- Test env loads package-root `.env` only when neither `BEXIO_ACCESS_TOKEN` nor `TEST_API_KEY` exists in process env, then sets `config('bexio.access_token')` from those vars.
- If a live test cannot run while other endpoints answer, assume missing remote data before missing auth.
- Live tests must surface authorization, validation, schema and endpoint errors: never skip from a `catch` around a request, which `tests/ArchitectureTest.php` rejects. Skip only for missing data as described above, or before the request when the account's plan excludes the endpoint. For a known trial account, set `BEXIO_TEST_ACCOUNT_PLAN=trial`: only payroll, legacy IBAN/QR writes, and purchase-order writes use `testFullAccountClient()` to skip unavailable access explicitly. Contract tests still run; these skips do not prove live compatibility.
- `tests/ArchitectureTest.php` bans debug helpers: `dd`, `dump`, `ray`, `sleep`.
