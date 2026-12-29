<?php

use Bexio\Resources\Purchase\PurchaseOrders\PurchaseOrder;

it('can create a Purchase Order', function () {
    $client = testFullAccountClient();
    $createdPurchaseOrder = null;
    $title = 'API purchase order ' . uniqid();

    try {
        $createdPurchaseOrder = (new PurchaseOrder(
            contact_id: testContact()->id,
            title: $title,
            is_valid_from: now()->toDateString(),
            is_valid_to: now()->addDays(14)->toDateString(),
        ))
            ->attachClient($client)
            ->create();

        expect($createdPurchaseOrder)->toBeInstanceOf(PurchaseOrder::class)
            ->and($createdPurchaseOrder->id)->toBeInt()
            ->and($createdPurchaseOrder->contact_id)->toBe(testContact()->id)
            ->and($createdPurchaseOrder->title)->toBe($title);

        $fetchedPurchaseOrder = PurchaseOrder::useClient($client)->find($createdPurchaseOrder->id);

        expect($fetchedPurchaseOrder)->toBeInstanceOf(PurchaseOrder::class)
            ->and($fetchedPurchaseOrder->id)->toBe($createdPurchaseOrder->id)
            ->and($fetchedPurchaseOrder->title)->toBe($title);

        $createdPurchaseOrder->title = $title . ' updated';
        $updatedPurchaseOrder = $createdPurchaseOrder->update();

        expect($updatedPurchaseOrder)->toBeInstanceOf(PurchaseOrder::class)
            ->and($updatedPurchaseOrder->id)->toBe($createdPurchaseOrder->id)
            ->and($updatedPurchaseOrder->title)->toBe($createdPurchaseOrder->title);
    } finally {
        if ($createdPurchaseOrder?->id !== null) {
            PurchaseOrder::useClient($client)->delete($createdPurchaseOrder->id);
        }
    }
});
