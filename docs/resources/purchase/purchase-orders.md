# Purchase orders

Set `user_id` when you create a purchase order. Without it Bexio answers 403
`You are not allowed to access this resource.`, even when the account has access.
Group the line items by `required`, `optional` and `discount`:

```php
use Bexio\Resources\Purchase\PurchaseOrders\PurchaseOrder;

$order = (new PurchaseOrder(
    contact_id: $contactId,
    title: 'Office supplies',
    user_id: $userId,
    positions: [
        'required' => [[
            'type' => 'custom', 'text' => 'Paper', 'amount' => 2, 'unit_price' => 10,
            'tax_id' => $taxId, 'account_id' => $accountId,
        ]],
        'optional' => [],
        'discount' => [],
    ],
))->attachClient($client)->create();
```

Bexio replaces the whole purchase order on update. It blanks addresses, texts and
dates that are missing from the request and deletes missing line items. The
client therefore always sends every updatable field the instance holds, and
`only()` and `except()` do not limit the update. Fetch the purchase order first,
change it, then call `update()`:

```php
$order = PurchaseOrder::useClient($client)->find($orderId);
$order->title = 'Office supplies, January';
$order->update();
```

`update()` throws a `LogicException` before it sends anything when `positions` is
unset or null. This affects purchase orders from a list, which come without
`positions`, and new instances from `useClient()`. Set `positions` to an empty
array to delete every line item. The instances returned by `create()` and
`update()` contain the positions and can be updated again.

[Official contract](https://docs.bexio.com/#operation/v3PurchaseOrderUpdate),
checked against the live API on 2026-12-30. The live test creates its own
contact, project and purchase order, and deletes them again.
