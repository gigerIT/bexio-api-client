<?php

use Bexio\Resources\Projects\Projects\Project;
use Bexio\Resources\Purchase\PurchaseOrders\PurchaseOrder;

it('keeps every value of a fetched Purchase Order when only its title changes', function () {
    withTestProject(function (Project $project): void {
        $client = testClient();
        $title = 'API purchase order ' . uniqid();
        $position = ['type' => 'custom', 'amount' => 2, 'unit_price' => 10, 'text' => 'API line', 'tax_id' => testSaleTax()->id, 'account_id' => testSalesAccount()->id];

        $created = (new PurchaseOrder(
            contact_id: $project->contact_id,
            title: $title,
            user_id: testUserId(),
            project_id: $project->id,
            header: 'API header',
            is_valid_from: now()->toDateString(),
            is_valid_to: now()->addDays(14)->toDateString(),
            delivery_address_type: 'manual',
            contact_address_manual: "Manual recipient\nTeststrasse 1",
            delivery_address_manual: "Manual warehouse\nTeststrasse 2",
            positions: ['required' => [$position], 'optional' => [], 'discount' => []],
        ))->attachClient($client)->create();

        try {
            $fetched = PurchaseOrder::useClient($client)->find($created->id);

            expect($fetched->title)->toBe($title)
                ->and($fetched->project_id)->toBe($project->id)
                ->and($fetched->contact_address_manual)->toContain('Manual recipient')
                ->and($fetched->delivery_address_manual)->toContain('Manual warehouse')
                ->and($fetched->positions['required'])->toHaveCount(1);

            $before = $fetched->toArray();
            $fetched->title = $title . ' updated';
            $updated = $fetched->only('title')->update();
            $after = PurchaseOrder::useClient($client)->find($created->id)->toArray();

            expect($after['title'])->toBe($title . ' updated')
                ->and(array_diff_key($after, ['title' => 1, 'updated_at' => 1]))
                ->toEqual(array_diff_key($before, ['title' => 1, 'updated_at' => 1]))
                // Both write responses carry the positions, so the returned instances can be updated again.
                ->and($created->positions)->toEqual($before['positions'])
                ->and($updated->positions)->toEqual($before['positions'])
                ->and($updated->update()->positions)->toEqual($before['positions']);
        } finally {
            PurchaseOrder::useClient($client)->delete($created->id);
        }
    });
});
