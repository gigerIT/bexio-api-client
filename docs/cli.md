# Debugging Bexio with Artisan

Run these commands from the Laravel application directory. The package registers them automatically when Laravel runs in console mode. Use `php artisan list bexio` for discovery and append `--help` to any command for its options.

## Check the connection

```sh
php artisan bexio:status
php artisan bexio:status --check --json
```

The first command reports the package version, application environment, client class, API URL and presence of an authenticator without sending a request. The second calls the company profile endpoint. A permission error there may be specific to the profile scope.

Requests use the application's container binding for `BexioClient`. The default binding uses the configured personal token or stored OAuth access token. If an app normally creates clients inside an authenticated web request, bind the appropriate client for console use in the app. Artisan has no browser session. The application controls account selection, access and token refresh.

**Writes execute immediately with the configured client's permissions.** Use `--dry-run` to inspect a proposed API request locally. Avoid putting secrets in shell history or sharing sensitive response data.

## Investigate an invoice

```sh
php artisan bexio:list invoices --where='document_nr=RE-00123' --fields=id,document_nr --json
php artisan bexio:get invoices 123 --fields=total,total_received_payments,total_remaining_payments --json
php artisan bexio:list invoice-payments --invoice=123 --json
php artisan bexio:list invoice-reminders --invoice=123
php artisan bexio:get invoice-payments 78 --invoice=123
```

Use the returned numeric ID in subsequent commands. To investigate a VAT discrepancy, inspect the tax mode and compare the package's normalized values with the upstream record.

```sh
php artisan bexio:get invoices 123 --fields=mwst_type,mwst_is_net,total_net,total_taxes,total_gross,positions.0.tax_id --json
php artisan bexio:get invoices 123 --raw
```

Each invocation makes its own request. `--raw` bypasses DTO hydration. If hydration fails during a normal lookup, the result includes `hydration_error` and upstream data from the same response. Use `--json` for all fields.

## Search and page through records

```sh
php artisan bexio:list contacts --where='name_1:like:Example' --limit=5
php artisan bexio:list invoices --status=paid --where='is_valid_from:>=:2026-01-01' --order-by=id_desc
php artisan bexio:list items --limit=10 --offset=10
```

Both `get` and `list` support contacts, items, invoices, orders, quotes, invoice-payments and invoice-reminders. For other resources use `bexio:api`.

- Repeat `--where` to add search clauses. Use API field names and either `field=value` or `field:operator:value`. Operators include `=`, `!=`, `>`, `>=`, `<`, `<=`, `like`, `not_like`, `in`, `not_in`, `is_null` and `not_null`. Give lists as comma-separated values and leave null values empty, e.g. `field:is_null:`. Endpoint support varies.
- Sales documents accept enum case names in `--status`, ignoring case. For invoices use draft, pending, paid, partial, canceled or unpaid.
- Lists default to ten results and offset zero where supported. Invoice payments require `--invoice` and support pagination without filters. Reminders require `--invoice` and support filtering without pagination. Neither nested shortcut offers ordering.

## Discover and call endpoints

```sh
php artisan bexio:endpoints invoice --method=GET
php artisan bexio:endpoints /2.0/kb_invoice/search --describe --json
php artisan bexio:api GET /2.0/contact --query=limit=5 --query=offset=0 --meta
php artisan bexio:api POST /2.0/kb_invoice/search --body=- --json <<'JSON'
[{"field":"document_nr","criteria":"=","value":"RE-00123"}]
JSON
```

Discovery uses the installed package's offline OpenAPI snapshot. Use the exact path template from the results for `--describe`, quoting paths with braces. Look in `operation` for parameters, descriptions, examples and response schemas. Follow references through `definitions`. Known differences appear in `live_note`. For example, milestone updates use PATCH even though the snapshot says POST. The catalog never limits which API paths you can call.

Use GET, POST, PUT, PATCH or DELETE with a relative path on the client's API host. Pass query parameters separately. Repeat `--header='Name: value'` for custom headers. JSON input accepts inline text, `@filename` or `-` for standard input. Multipart requests use repeatable `--file=name=path` and `--form=name=value` instead of JSON.

```sh
php artisan bexio:api POST /2.0/contact --body='{"name_1":"Example","contact_type_id":1}' --dry-run
php artisan bexio:api POST /2.0/contact --body=@contact.json --dry-run
php artisan bexio:api POST /3.0/files --file=file=invoice.pdf --dry-run
```

Dry runs show the method, URL, query, user-supplied header names and body or multipart details before client middleware. They do not validate payloads against Bexio. For a rejected write, inspect the original HTTP status and error body before deciding whether to send a corrected request.

## Output and automation

| Option | Result |
| --- | --- |
| Default | Pretty JSON summary with up to ten records, ten scalar fields per record and omission counts |
| `--json` | One JSON object with `ok`, HTTP `status` when available and `data` or `error`. Returns all rows in the requested page |
| `--fields=id,positions.0.tax_id` | Select fields from each result. Dotted paths remain literal keys in the output |
| `--raw` | Original response bytes, including error bodies, without a trailing newline added by the CLI. Use alone |
| `--output=path` | Write original response bytes to a file, overwriting its contents, including for HTTP errors |
| `--meta` | Duration and selected pagination, rate-limit and content headers |
| `-v` or `--verbose` | Metadata plus the request method, path, query and body size |

Response options require a request. Use `--json` for scripts. Exit codes are 0 for success, 1 for API failure, 2 for invalid command input and 3 for client, transport, hydration or output failure. Artisan handles syntax errors before command execution.

## Updating the reference

After refreshing the package's OpenAPI snapshot, run `php scripts/bexio-catalog.php` and commit the updated index. CI verifies it with `php scripts/bexio-catalog.php --check`. Only detailed discovery reads the compressed snapshot and requires PHP zlib.
