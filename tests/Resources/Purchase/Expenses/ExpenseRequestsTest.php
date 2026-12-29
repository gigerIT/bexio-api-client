<?php

use Bexio\Resources\Purchase\Expenses\Expense;
use Bexio\Resources\Purchase\Expenses\Requests\GetExpensesRequest;

it('can validate an Expense document number', function () {
    $documentNumber = 'EX-' . date('YmdHis') . '-' . random_int(1000, 9999);

    $validation = Expense::useClient(testClient())->validateDocumentNumber($documentNumber);

    expect($validation)->toBeArray()
        ->and($validation)->toHaveKey('valid')
        ->and($validation['valid'])->toBeBool();
});

it('creates lists gets updates and deletes a draft Expense', function () {
    $client = testClient();
    $title = 'API expense ' . uniqid();
    // Bexio does not delete a booked expense, so this one stays a draft.
    $expense = (new Expense(
        paid_on: date('Y-m-d'),
        currency_code: 'CHF',
        amount: 1.25,
        title: $title,
    ))->attachClient($client)->create();

    try {
        $list = new GetExpensesRequest(title: $title);
        $listed = $list->createDtoFromResponse($client->send($list));
        $found = Expense::useClient($client)->find($expense->id);

        expect(array_column($listed, 'id'))->toBe([$expense->id])
            ->and($found)->toBeInstanceOf(Expense::class)
            ->and($found->id)->toBe($expense->id)
            ->and($found->title)->toBe($title)
            ->and($found->status)->toBe('DRAFT');

        $found->title = $title . ' updated';
        expect($found->update()->title)->toBe($found->title);
    } finally {
        $expense->delete();
    }
});

it('limits live expense index queries', function () {
    $expenses = Expense::useClient(testClient())->query()->limit(1)->get();

    expect($expenses)->toBeArray()
        ->and(count($expenses))->toBeLessThanOrEqual(1);
});
