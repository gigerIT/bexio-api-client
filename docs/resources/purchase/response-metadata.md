# Purchase response metadata

Bills preserve list totals (`gross`, `net`), `vendor`, `booking_account_ids`,
`average_exchange_rate_enabled` and `base_currency_code`. These are response
fields and are excluded when reusing a fetched bill for create/update.
Bill line items retain `id` and calculated `tax_calc`; discounts retain `id`.
Updates preserve those child IDs, while creates omit them and calculated taxes.
`BillPayment` also accepts `account_no`. Use the request classes or
`Bill::toApiPayload()` for a write body.

Pass `amount_calc` when `manual_amount` is false and `amount_man` when it is
true. `amount_calc` has no default, and Bexio answers 400 when the required total
is missing. It does not compare the total with the line items. Listed bills do
not include `amount_calc`; fetch a bill with `find()` to read it.

Purchase orders likewise preserve `total_rounding_difference` without writing
it back. `date_format` is response metadata too: the API returns an array with
`date_format_id` and `date_format`, although the contract documents a string.
See [purchase orders](purchase-orders.md) for creating and updating them.

[Official bills contract](https://docs.bexio.com/#tag/Bills), reviewed 2026-10-02.
