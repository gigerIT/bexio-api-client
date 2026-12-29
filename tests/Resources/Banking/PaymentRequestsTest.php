<?php

use Bexio\Resources\Banking\Payments\Payment;
use Bexio\Resources\Banking\Payments\PaymentRecipient;

it('lists and gets a disposable Payment', function () {
    $client = testClient();
    $bank = testBankAccountWithIban($client);
    $payment = (new Payment(
        recipient: PaymentRecipient::from([
            'name' => 'API read test', 'iban' => 'CH8100700110005554634',
            'address' => ['street_name' => 'Teststrasse', 'house_number' => '1', 'zip' => '8000', 'city' => 'Zurich', 'country_code' => 'CH'],
        ]),
        amount: 1.25, currency: 'CHF', execution_date: nextPaymentExecutionDate(),
        allowance: 'fee_split', is_salary: false, type: 'iban', account_id: $bank->uuid,
        additional_information: 'API disposable payment',
        message: 'API read test', is_editing_restricted: false,
    ))->attachClient($client)->create();

    try {
        $payments = Payment::useClient($client)->query()->perPage(500)->get();
        $found = Payment::useClient($client)->find($payment->uuid);

        expect(array_column($payments, 'uuid'))->toContain($payment->uuid)
            ->and($found)->toBeInstanceOf(Payment::class)
            ->and($found->uuid)->toBe($payment->uuid);
    } finally {
        $payment->delete();
    }
});
