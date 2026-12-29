# VAT periods

```php
use Bexio\BexioClient;
use Bexio\Resources\Accounting\VatPeriods\VatPeriod;

$periods = VatPeriod::useClient(app(BexioClient::class))->query()->limit(10)->get();

foreach ($periods as $period) {
    // API fields start/end map to the existing public date_from/date_to properties.
    $from = $period->date_from;
    $to = $period->date_to;
    $type = $period->type; // quarter, semester, or annual
    $closedAt = $period->closed_at;
}
```

These fields are read-only. The existing `status` property represents `open`,
`closed`, or `closed_with_message`. The DTO accepts a null `closed_at`.

Contract checked 2026-10-02 against the official
[VAT period schema](https://docs.bexio.com/#operation/ShowVatPeriod).

Verified live on 2026-12-29 with one closed quarter, the only period in the test
account. List and show return `start`, `end`, `type`, `status` and `closed_at`, and
the client maps them unchanged: `start` to `date_from`, `end` to `date_to`. All
three dates have the format `YYYY-MM-DD`. The response contains no `uuid`, so that
property stays null.

Not seen live: the types `semester` and `annual`, the statuses `open` and
`closed_with_message`, and a null `closed_at`. A settled quarter is what made the
list return a period; before that it was empty.
