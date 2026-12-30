# Purchase

Rules for bills, expenses, outgoing payments and purchase orders. They add to the repository's root `AGENTS.md`.

## Purchase write payloads

- Bill writes distinguish create/update child rows: preserve line-item/discount IDs on update, omit them on create, and never write calculated line `tax_calc`. Use `Bill::toApiPayload()` for JSON bodies.
- Live bill writes reject a null or missing `amount_calc` with HTTP 400 when `manual_amount` is false, and accept it when it is true. Bexio does not compare the total with the line items, so never default it. Bill index rows omit `amount_calc`.
- Live expense creation rejects an unlisted property with HTTP 400 `Unrecognized property: chargeable_contact_id`, even when its value is null, and names only the first one. The contract lists neither `chargeable_contact_id` nor `vendor_ref` for expense create or update, so `Expense::toApi()` omits both. Compare every key with the contract before adding a field. Bills do accept `vendor_ref`.
- Bills and purchase orders can be reused from hydrated DTOs that include response-only fields. Create/update requests should use resource `toApi()` helpers instead of raw `toArray()`, and unit tests should assert hydrated write bodies omit IDs, document numbers, status, totals, timestamps, and embedded response objects.
- `PUT /3.0/purchase_orders/{id}` replaces the purchase order. Leaving out a manual address, `header`, `footer`, `reference`, `api_reference` or a date blanks it, and leaving out `positions` deletes every line; only `project_id` is kept, and null unlinks it. `PurchaseOrder::toUpdateApi()` therefore ignores `only()` and `except()`, and null addresses must not be left out as on sales documents: the GET returns both `*_manual` fields.
- Purchase order list rows have no `positions`, so updating one deletes its lines. Fetch it with `find()` first.
- Creating a purchase order without `user_id` answers HTTP 403 `You are not allowed to access this resource.`, although the account has access.
- `PUT /4.0/purchase/outgoing-payments` replaces the payment. Leaving out `message` (IBAN), `reference_no` (QR) or `receiver_house_no` blanks it, although the contract calls the house number required. `OutgoingPayment::toUpdateApi()` therefore ignores `only()` and `except()` and always sends the full body.
- Live outgoing payment updates require `payment_id`, `execution_date`, `amount`, `is_salary_payment` and every other `receiver_*` field in the update contract, plus `fee_type` for IBAN.
