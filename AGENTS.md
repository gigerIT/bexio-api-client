# Bexio API Client

Laravel package for Bexio API. Uses `saloonphp/saloon` for HTTP connectors/requests, `spatie/laravel-data` for resource DTOs.

## Agent skills

### Upstream API synchronization

Use [sync-bexio-api](.agents/skills/sync-bexio-api/SKILL.md) to check official API
documentation updates and implement client changes. It extracts the embedded
OpenAPI contract and keeps incremental review checkpoints in `docs/api-sync/`.

### Test account setup

Use [setup-test-account](.agents/skills/setup-test-account/SKILL.md) when the
Bexio trial or its token has expired. It prepares a fresh trial company for the
live tests and stores the token as the `TEST_API_KEY` secret.

### Issue tracker

Issues are tracked in this repository's GitHub Issues. See `docs/agents/issue-tracker.md`.

### Triage labels

Triage uses the five canonical label names. See `docs/agents/triage-labels.md`.

### Domain docs

Domain documentation uses the single-context layout. See `docs/agents/domain.md`.

## API Docs

- The live API is the source of truth; every docs source below can disagree with live validation. Verify each assumption about fields, validation, endpoints, and behaviour with real requests against disposable records before relying on it, and record verified deviations as caveats in the closest `AGENTS.md`: the one in the resource's domain folder under `src/Resources/` where it exists, this file otherwise.
- Probe it from this repo with `php vendor/bin/testbench bexio:api GET /2.0/contact --query=limit=5 --json`, or `bexio:get`, `bexio:list` and `bexio:endpoints`. They use the `.env` token, and writes are live. Syntax: `docs/cli.md`. `testbench list` leaves a copy of `.env` at `vendor/orchestra/testbench-core/laravel/.env` that overrides the real one in tests; delete it when a renewed token still gets 401.
- Local: `docs/bexio-api-docs.md`
- `README.md` is source of truth for documented endpoint coverage. Its `## Available Resources` tables list each bundled-doc endpoint and implementation status. Check there first for endpoint gaps, new resource planning, or existing coverage.

## Core Architecture

### `BexioClient`

- Extends `Saloon\Http\Connector`.
- Accepts token string, Saloon `Authenticator`, or `null`.
- Uses `AcceptsJson` and `AlwaysThrowOnErrors`.
- `testAccount()` resolves credentials: `BEXIO_ACCESS_TOKEN`, then `TEST_API_KEY`, then `config('bexio.access_token')`.

### `BexioAuth`

- OAuth authorization-code connector.
- Uses Saloon `AuthorizationCodeGrant` trait for authorize, token, user endpoints.
- `revokeToken()` posts form data to `/revoke`, validates only client ID/secret, applies the configured OAuth request modifier, and throws on non-success responses.
- Keep revocation tests mock-only so the shared OAuth credentials/session are never invalidated; assert the exact form body and both access/refresh token hints.
- README has current redirect/callback example flow.

### `BexioServiceProvider`

- Merges `config/bexio.php`.
- Registers `BexioClient` singleton and aliases it to `bexio`.
- Auth resolution order:
  1. `config('bexio.access_token')`
  2. `config('bexio.oauth.access_token')`
  3. `null` when neither set
- Publishes config with `php artisan vendor:publish --tag=bexio-config`.

## Resource Model Pattern

All API DTOs extend `src/Resources/Resource.php`, which extends `Spatie\LaravelData\Data`.

### Base Resource Behavior

- `Resource::useClient($client)` creates instance without constructor, attaches client.
- `attachClient()` stores client for instance methods.
- Shared ops: `all()`, `find()`, `refresh()`, `create()`, `update()`, `save()`, `delete()`, `query()`.
- Resources declare request classes through constants: `INDEX_REQUEST`, `SHOW_REQUEST`, `CREATE_REQUEST`, `UPDATE_REQUEST`, `DELETE_REQUEST`; optional `QUERY_BUILDER`.
- Undeclared request constants keep the base `Request::class` default; `Resource` operations and `QueryBuilder::get()` treat that as unsupported and throw `RuntimeException` before sending.
- `update()` throws `LogicException` before sending when `hasResourceId()` is false, because most update routes without an id hit the create endpoint. Use `save()` for create-or-update.

### Constructor and Payload Conventions

- Constructor-promoted public properties = create/update payload fields.
- Response-only fields usually normal public properties outside constructor.
- Create/update requests usually call `$resource->except(...)->toArray()` to strip response-only fields before JSON.
- To send a field under another name, rename its key in that array, as `Milestone::toApi()` does. A body built property by property ignores `only()`/`except()`, and throws on the unset properties of a `useClient()` instance unless it tests them with `isset()`.
- Where the caller's selection may limit the body, limit the writable fields with `except()`: a second `only()` adds to the caller's `only()` instead of narrowing it. Test single properties with `isset()`, because they can be unset.
- Let `only()` limit an update body only after a live check that Bexio keeps left-out fields. Fill every optional field first and compare a fresh GET after the PUT.
- To read a field under a second name, use `MapInputName`. `Resource::prepareForPipeline()` then copies a value given under the property name to the mapped name, because validation drops it otherwise, so an own `prepareForPipeline()` in such a resource must call the parent's. Models and static `validate()` still read only the mapped name, and a validated parent DTO passes a nested property name on without validating it. Adding the attribute to an existing property therefore breaks existing input, which is why `Milestone` maps its parent by hand.
- Preserve split. Do not put response-only API fields in constructor-promoted properties unless valid create/update payload fields.

### Request Class Pattern

- Requests live beside resource in `Requests/`.
- Common names: `GetXRequest`, `CreateXRequest`, `UpdateXRequest`, `DeleteXRequest`, `SearchXRequest`.
- Search naming varies: `SearchContactRequest`, `SearchItemsRequest`, `SearchBusinessActivitiesRequest`. Match local convention; do not normalize unrelated files.
- Search requests should extend `Bexio\Support\Requests\SearchRequest` for shared POST JSON `searchClauses` behavior. Keep per-request constructors only for route context, query parameters, validation, or response normalization.
- Each request owns `resolveEndpoint()` and `createDtoFromResponse()`.
- Type route-id constructor params like the documented path parameter (`int $id` for numeric ids). `Resource` passes ids through under `strict_types`, so a `string` param makes `find()`/`refresh()` throw on the hydrated integer `id`.
- JSON body requests implement `HasBody` and use `HasJsonBody`.

### Query Builder Pattern

- Base builders: `src/Support/QueryBuilder.php`, `src/Support/SearchableQueryBuilder.php`.
- Shared fluent methods: `limit()`, `offset()`, `forPage()`, `orderBy()`, `when()`, `get()`, `first()`.
- `SearchableQueryBuilder` also has `where()`, `whereIn()`, `whereNull()`, `whereNotNull()`, `whereBetween()`.
- Public collection retrieval is `get()` only. Older `search()` builder API removed in current major-version work.
- Searchable builders auto-switch from resource `INDEX_REQUEST` to dedicated `Search*Request` after any where-clause.
- Resource-specific builders stay thin: domain sugar or endpoint context only, e.g. `withArchived()`, `forContact()`, invoice status/date helpers.
- `QueryBuilder` still instantiates requests from constructor args. Resource-specific builders may override `indexRequestArguments()`, `searchRequestArguments()`, or `searchRequestQueryParameters()` when request constructor names or route context differ from fluent state.
- Unmatched builder parameters (not bound to request constructor args) are forwarded onto the Saloon request query string. Zero-constructor and partial-constructor index requests therefore still receive `limit`/`offset`/`order_by` and resource-specific filters such as Tax `scope`/`date`/`types`.
- v4 purchase list builders (`Bill`, `Expense`, `OutgoingPayment`) use `src/Resources/Purchase/Concerns/BuildsPageBasedListQueries.php`: `forPage()`/`orderBy()` emit `page`/`limit`/`order`/`sort`; `offset()` throws. Do not assume base `offset`/`order_by` on those resources.
- Banking `PaymentQueryBuilder` uses 0-based `page` + `perPage` (`per-page`); `limit()` remaps to `perPage()`, while `offset()`/`orderBy()` throw.

### Search DTOs

- Shared operator enum: `src/Support/Data/SearchCriteria.php`.
- Shared base clause DTO: `src/Support/Data/SearchWhereClause.php`.
- Many resources have resource-specific clause classes: `ContactSearchWhereClause`, `ItemSearchWhereClause`, `ProjectSearchWhereClause`.
- Pattern varies: some extend shared `SearchWhereClause`, some define own `Data`. Follow resource-local pattern.

### Enum Usage

- Prefer package enums over raw API IDs or strings whenever an enum exists, especially for statuses and typed values in consuming projects.
- Use sales status enums such as `InvoiceStatus`, `OrderStatus`, and `QuoteStatus` with query-builder `status()`/`statusIn()` helpers instead of numeric `kb_item_status_id` values.
- Use purchase/status and typed-value enums such as `BillStatus`, `PurchaseOrderStatus`, `ContactType`, `ItemPositionType`, and `SearchCriteria` instead of memorized API constants.
- Fall back to raw IDs or strings only when the package has no enum for that API value yet or the method explicitly supports custom values.

## Important Resource-Specific Caveats

Before you read or change anything in one of these folders or its tests, read its `AGENTS.md`:

- `src/Resources/Accounting/AGENTS.md`: the search endpoint, field mapping and missing show endpoint rules.
- `src/Resources/Banking/AGENTS.md`: the v4 payment payload and payment lookup rules.
- `src/Resources/Other/AGENTS.md`: the task reminder and country code payload rules.
- `src/Resources/Purchase/AGENTS.md`: the write payload rules.
- `src/Resources/Sales/AGENTS.md`: the write payload, query and live API rules for invoices, orders, quotes, deliveries and item positions.

### Contact salutations

- Live `GET /2.0/contact/{id}` and contact search return `salutation_id: 0` for a contact without a salutation, while create and update responses return `null`. Writes reject 0 with HTTP 422, and `null` removes a salutation. `Contact` therefore reads 0 as `null`. Title, country and language come back as `null`.

### Additional addresses need contact context

- `src/Resources/Contacts/AdditionalAddresses/AdditionalAddress.php` overrides `find()` and `delete()` because endpoint needs both `contact_id` and address id.
- `src/Resources/Contacts/AdditionalAddresses/AdditionalAddressQueryBuilder.php` adds `forContact(int $contactId)` and custom request instantiation.
- Do not assume base `Resource::find()` works for nested/contact-scoped resources.

### Office deep links

- `src/Support/Concerns/HasOfficeLink.php` builds Office URLs from `SHOW_URL` and `Resource::OFFICE_BASE_URL`.
- Resources using trait must provide matching `SHOW_URL` constant.

### Item write payloads

- Live `/2.0/article` create/update rejects `article_type_id` in write bodies even though bundled docs list it. Omit `article_type_id` and route `id` from item write payloads; keep live create/update/delete coverage because read responses may still hydrate `article_type_id` and can return it as `null`.

### Endpoint versions are mixed

- Codebase uses `/2.0/...`, `/3.0/...`, `/4.0/...` by resource.
- Do not assume one version package-wide; check neighboring request classes.
- Milestone updates use `PATCH /3.0/projects/{project_id}/milestones/{milestone_id}`. The former POST route returns 404. The parent field is `parent_milestone_id`: live create ignores the former `pr_parent_milestone_id` without an error, and its response has only the new name. `Milestone::$pr_parent_milestone_id` keeps its public name, reads both names, and `toApi()` writes the new one.

## Authentication and Config

- Config: `config/bexio.php`.
- Auth modes:
  - Personal access token via `BEXIO_ACCESS_TOKEN`
  - OAuth credentials via `BEXIO_CLIENT_ID`, `BEXIO_CLIENT_SECRET`, `BEXIO_REDIRECT_URI`
- Config includes default OAuth scopes and optional stored OAuth access/refresh tokens.
- `.env.example` documents expected env vars.

## Testing Workflow

- The live token is a Bexio personal access token, in `.env` (`BEXIO_ACCESS_TOKEN`) locally and in the `TEST_API_KEY` secret in CI. It expires after 60 days. When every endpoint answers 401, ask the user to renew it in both places, or to run the `setup-test-account` skill for a new company.
- A renewed token can belong to a company with different data. When live tests fail without a code change, compare the update time in `gh secret list` with each run attempt (`gh run view <id> --attempt <n> --log`): `gh run list` shows a re-run under its original date.
- Main files: `tests/Pest.php`, `tests/TestCase.php`, `phpunit.xml`.
- Commands:
  - `composer test:offline`: the suite PR CI runs, without token or network, in seconds. For one file: `composer test:offline -- tests/Unit/ItemPositionCastTest.php`.
  - `composer test:types`: PHPStan. CI does not run it, so run it for every change in `src/`.
  - `composer test`: everything, including live writes to the shared Bexio account. For one live file: `php vendor/bin/pest tests/Resources/<path>`.

Before you write, change or run live tests, read `tests/AGENTS.md`. It holds the test helpers, the live API and shared-account rules, and the test environment behavior, including the trial account policy.

## CI and Release

Before you change anything in `.github/` or the `release-please` configuration, or need to know what CI covers, read `.github/AGENTS.md`.

## Documentation Drift To Watch

- `Contact` uses `titel_id` in `src/Resources/Contacts/Contacts/Contact.php`; some bundled Bexio docs may use `title_id`.
- Some Pest resource tests have copied namespace declarations unrelated to directory. Pest still executes them; do not treat namespaces as authoritative project structure.

## When Adding Or Updating Resources

- Mirror structure:
  1. Resource DTO in resource directory
  2. Request classes in `Requests/`
  3. Optional query builder and search where-clause DTO
  4. Integration/unit tests in matching `tests/Resources/...` or `tests/Unit/...`
- Reuse base `Resource` helpers unless endpoint needs route context, custom normalization, or custom request assembly.
- Match endpoint versioning and local naming in edited area.
- Keep `README.md` endpoint coverage synced with code changes. When adding/removing/renaming/changing API endpoint implementation, update relevant row in `## Available Resources` same task.
- Every new API-facing feature ships with real API tests in `tests/Resources/...`, following existing live-request style.
- If adding response-only fields, update outgoing payload filtering.

## Documentation Placement

- `docs/CONTACTS.md` is only a landing page for old links; contacts guides live in `docs/resources/contacts/`.
- Public package usage examples and resource-specific integration notes go in `docs/resources/<domain>/<resource>.md`.
- Keep the consumer Boost skill `resources/boost/skills/bexio-api-client-development/SKILL.md` in sync when a change helps agents integrating this package. Boost copies only that `SKILL.md` into the consuming app's skill folders, so point it at package files as `vendor/gigerit/bexio-api-client/<path>`; repo-relative paths such as `docs/...` resolve against the app root there.

## Debug CLI

- The provider registers five console-only commands. Keep constructors lightweight. Resolve clients, request builders and catalogs on use. Production API classes must remain independent of the debug namespace.
- Keep consumer instructions in `docs/cli.md`, README and the Boost skill in sync. After an OpenAPI snapshot refresh run `php scripts/bexio-catalog.php` to regenerate the offline index.
