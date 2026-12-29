<?php

namespace Bexio\Resources\Sales\Quotes\Requests;

use Bexio\Resources\Accounting\ManualEntries\ManualEntry;
use Bexio\Resources\Accounting\Accounts\Account;
use Tests\Support\LiveApiContracts;
use Bexio\Resources\Accounting\ManualEntries\Requests\UploadManualEntryFilesRequest;
use Bexio\Resources\Accounting\ManualEntries\Requests\GetManualEntryFilesRequest;
use Bexio\Resources\Accounting\ManualEntries\Requests\GetManualEntryFileRequest;
use Bexio\Resources\Accounting\ManualEntries\Requests\DeleteManualEntryFileRequest;
use Bexio\Resources\Files\File;

it('does not expose unsupported Manual Entry show operations', function () {
    LiveApiContracts::assertUnsupportedShowOperation(
        resource: ManualEntry::useClient(testClient()),
        persistedResource: (new ManualEntry(id: 1))->attachClient(testClient()),
        message: 'Manual entries do not support direct show requests.',
    );
});

it('can create list update and delete a disposable Manual Entry', function () {
    $client = testClient();
    $accounts = array_values(array_filter(
        Account::useClient($client)->all(),
        static fn (Account $account): bool => $account->is_active && ! $account->is_locked,
    ));

    $debitAccount = $accounts[0] ?? null;
    $creditAccount = $accounts[1] ?? null;

    if (! $debitAccount || ! $creditAccount) {
        \PHPUnit\Framework\Assert::markTestSkipped('No compatible active accounts available');
    }

    $manualEntry = new ManualEntry(
        type: 'manual_single_entry',
        date: date('Y-m-d'),
        reference_nr: 'API Manual Entry ' . uniqid(),
        entries: [[
            'debit_account_id' => $debitAccount->id,
            'credit_account_id' => $creditAccount->id,
            'description' => 'Bexio API client live test',
            'amount' => 1.00,
            'currency_id' => testCurrencyId('CHF'),
            'currency_factor' => 1,
        ]],
    );

    $createdEntry = null;
    $attachment = null;
    $uploadPath = sys_get_temp_dir() . '/manual-sync-' . uniqid() . '.png';
    file_put_contents($uploadPath, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aM1sAAAAASUVORK5CYII='));

    try {
        $createdEntry = $manualEntry->attachClient($client)->create();

        expect($createdEntry)->toBeInstanceOf(ManualEntry::class)
            ->and($createdEntry->id)->toBeInt()
            ->and($createdEntry->entries)->not->toBeEmpty()
            ->and(array_column(ManualEntry::useClient($client)->all(), 'id'))->toContain($createdEntry->id)
            // Another worker can own the first record, so only its type is known.
            ->and(ManualEntry::useClient($client)->query()->first())->toBeInstanceOf(ManualEntry::class);

        $createdEntry->reference_nr = 'Updated ' . $createdEntry->reference_nr;
        $updatedEntry = $createdEntry->attachClient($client)->update();

        expect($updatedEntry)->toBeInstanceOf(ManualEntry::class)
            ->and($updatedEntry->id)->toBe($createdEntry->id)
            ->and($updatedEntry->reference_nr)->toBe($createdEntry->reference_nr)
            ->and($updatedEntry->created_by_user_id)->toBeInt()
            ->and($updatedEntry->is_locked)->toBeFalse();

        $lineId = $updatedEntry->entries[0]['id'];
        $client->send(new UploadManualEntryFilesRequest($createdEntry->id, ['receipt' => $uploadPath], $lineId));
        $listRequest = new GetManualEntryFilesRequest($createdEntry->id, $lineId);
        $files = $listRequest->createDtoFromResponse($client->send($listRequest));
        expect($files)->toHaveCount(1);
        $attachment = $files[0];
        $showRequest = new GetManualEntryFileRequest($createdEntry->id, $attachment->id, $lineId);
        $shown = $showRequest->createDtoFromResponse($client->send($showRequest));
        expect($shown->extension)->toBe('png')
            ->and($shown->user_id)->toBeInt()
            ->and($shown->created_at)->toBeString();
    } finally {
        if ($attachment !== null) {
            $client->send(new DeleteManualEntryFileRequest($createdEntry->id, $attachment->id, $createdEntry->entries[0]['id']));
            File::useClient($client)->delete($attachment->id);
        }
        if ($createdEntry?->id !== null) {
            $createdEntry->attachClient($client)->delete();
        }
        unlink($uploadPath);
    }
});
