# Purchase

Rules for bills, expenses and purchase orders. They add to the repository's root `AGENTS.md`.

## Purchase write payloads

- Bill writes distinguish create/update child rows: preserve line-item/discount IDs on update, omit them on create, and never write calculated line `tax_calc`. Use `Bill::toApiPayload()` for JSON bodies.
- Live bill writes reject a null or missing `amount_calc` with HTTP 400 when `manual_amount` is false, and accept it when it is true. Bexio does not compare the total with the line items, so never default it. Bill index rows omit `amount_calc`.
- Bills and purchase orders can be reused from hydrated DTOs that include response-only fields. Create/update requests should use resource `toApi()` helpers instead of raw `toArray()`, and unit tests should assert hydrated write bodies omit IDs, document numbers, status, totals, timestamps, and embedded response objects.
