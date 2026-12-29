<?php

use Bexio\Resources\Purchase\Expenses\Expense;
use Bexio\Resources\Purchase\Expenses\Requests\CreateExpenseRequest;
use Bexio\Resources\Purchase\Expenses\Requests\UpdateExpenseRequest;

it('sends only the expense fields that Bexio accepts on write', function (string $requestClass) {
    $values = [
        'paid_on' => '2026-12-29',
        'currency_code' => 'CHF',
        'amount' => 1.25,
        'attachment_ids' => ['file-uuid'],
        'title' => 'Expense',
        'supplier_id' => 1,
        'bank_account_id' => 2,
        'booking_account_id' => 3,
        'exchange_rate' => 1.0,
        'base_currency_amount' => 1.25,
        'tax_id' => 4,
        'address' => ['lastname_company' => 'Supplier', 'type' => 'COMPANY'],
    ];
    $expense = Expense::from([
        ...$values,
        'id' => 'expense-uuid', 'document_no' => 'EX-1', 'status' => 'DRAFT', 'firstname_suffix' => 'A',
        'lastname_company' => 'Supplier', 'vendor' => 'Supplier', 'base_currency_code' => 'CHF', 'net' => 1.0,
        'gross' => 1.25, 'tax_man' => 0.1, 'tax_calc' => 0.1, 'project_id' => 'project-uuid',
        'chargeable_contact_id' => 5, 'transaction_id' => 'transaction-uuid', 'invoice_id' => 'invoice-uuid',
        'created_at' => '2026-12-29T10:00:00+0000', 'vendor_ref' => 'Reference',
    ]);

    expect((new $requestClass($expense))->body()->all())->toEqual($values)
        ->and($expense->chargeable_contact_id)->toBe(5)
        ->and($expense->vendor_ref)->toBe('Reference');
})->with([
    'create' => [CreateExpenseRequest::class],
    'update' => [UpdateExpenseRequest::class],
]);
