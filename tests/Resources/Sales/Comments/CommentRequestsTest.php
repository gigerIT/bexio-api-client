<?php

use Bexio\Resources\Sales\Comments\Comment;

it('creates and retrieves comments on a disposable invoice', function () {
    $testInvoice = new \Bexio\Resources\Sales\Invoices\Invoice(
        title: 'Test Invoice',
        contact_id: testContact()->id,
    );
    $salesAccount = testSalesAccount();

    $testInvoice->positions->add(
        new \Bexio\Resources\Sales\ItemPositions\ItemPositionCustom(
            tax_id: testSaleTaxId(),
            account_id: $salesAccount->id,
            amount: '10',
            text: 'Test Position',
            unit_price: '100',
        )
    );

    $client = testClient();
    $testInvoice = $testInvoice->attachClient($client)->create();

    try {
        $direct = (new Comment(text: 'Direct comment'))->attachClient($client)->createFor($testInvoice);
        expect($direct->text)->toBe('Direct comment')
            ->and($direct->id)->toBeInt();

        $created = $testInvoice->addComment(new Comment(text: 'Document comment'));
        $fetched = $testInvoice->comment($created->id);

        expect($fetched->id)->toBe($created->id)
            ->and($fetched->text)->toBe('Document comment');
    } finally {
        $testInvoice->delete();
    }
});
