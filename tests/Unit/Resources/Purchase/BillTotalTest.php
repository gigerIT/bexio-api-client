<?php

use Bexio\Resources\Purchase\Bills\Bill;
use Bexio\Resources\Purchase\Bills\BillAddress;
use Bexio\Resources\Purchase\Bills\BillLineItem;
use Bexio\Resources\Purchase\Bills\Enums\BillStatus;

it('does not invent a bill total', function () {
    $bill = new Bill(
        supplier_id: 1,
        contact_partner_id: 1,
        address: new BillAddress(lastname_company: 'Test Supplier'),
        bill_date: '2026-04-27',
        due_date: '2026-05-27',
        line_items: [new BillLineItem(amount: 900)],
    );
    $listed = Bill::from([
        'id' => 'bill-uuid', 'status' => BillStatus::DRAFT->value, 'title' => 'Listed bill', 'currency_code' => 'CHF',
        'pending_amount' => 900, 'net' => 900, 'gross' => 900, 'bill_date' => '2026-04-27', 'due_date' => '2026-05-27',
        'overdue' => false, 'attachment_ids' => [],
    ]);

    expect($bill->toApiPayload()['amount_calc'])->toBeNull()
        ->and($bill->toApiPayload(updating: true)['amount_calc'])->toBeNull()
        ->and($listed->amount_calc)->toBeNull();
});
