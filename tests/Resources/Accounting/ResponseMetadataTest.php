<?php

use Bexio\Resources\Accounting\Accounts\Requests\GetAccountsRequest;
use Bexio\Resources\Accounting\CalendarYears\Requests\GetCalendarYearsRequest;
use Bexio\Resources\Accounting\Taxes\Requests\GetTaxesRequest;
use Bexio\Resources\Banking\BankAccounts\Requests\GetBankAccountsRequest;
use Bexio\Resources\Sales\DocumentTemplates\Requests\GetDocumentTemplatesRequest;
use Bexio\Resources\Sales\Deliveries\Requests\GetDeliveriesRequest;
use Bexio\Resources\Purchase\Bills\Requests\GetBillsRequest;

it('preserves documented metadata from live list responses', function (string $requestClass, array $fields) {
    $request = new $requestClass();
    if ($requestClass !== GetDocumentTemplatesRequest::class) {
        $request->query()->add('limit', 2);
    }
    $response = testClient()->send($request);
    $payload = $response->json('data') ?? $response->json();

    if (count($payload) === 0) {
        \PHPUnit\Framework\Assert::markTestSkipped('No records available for ' . $requestClass);
    }

    $resources = $request->createDtoFromResponse($response);

    foreach ($fields as $wireName => $property) {
        expect($payload[0])->toHaveKey($wireName);
        expect($resources[0]->{$property})->toEqual($payload[0][$wireName]);
    }
})->with([
    'account UUID' => [GetAccountsRequest::class, ['uuid' => 'uuid']],
    'calendar timestamps' => [GetCalendarYearsRequest::class, ['created_at' => 'created_at', 'updated_at' => 'updated_at']],
    'tax months' => [GetTaxesRequest::class, ['start_month' => 'start_month', 'end_month' => 'end_month']],
    'bank account UUID' => [GetBankAccountsRequest::class, ['uuid' => 'uuid']],
    'document template slug' => [GetDocumentTemplatesRequest::class, ['template_slug' => 'slug']],
    'delivery address type' => [GetDeliveriesRequest::class, ['delivery_address_type' => 'delivery_address_type']],
    'bill list metadata' => [GetBillsRequest::class, [
        'booking_account_ids' => 'booking_account_ids', 'gross' => 'gross', 'net' => 'net', 'vendor' => 'vendor',
    ]],
]);

it('preserves optional bank account identifiers', function (string $field) {
    $request = new GetBankAccountsRequest();
    $response = testClient()->send($request);
    $payload = $response->json();
    $resources = $request->createDtoFromResponse($response);

    foreach ($payload as $index => $row) {
        if (isset($row[$field])) {
            expect($resources[$index]->{$field})->toEqual($row[$field]);

            return;
        }
    }

    // Bexio leaves out fields without data. An undocumented field would mean that it renamed one.
    expect(array_values(array_diff(array_keys(array_merge([], ...$payload)), [
        'id', 'uuid', 'name', 'type', 'remarks', 'account_id', 'currency_id', 'invoice_mode', 'qr_invoice_iban',
        'owner', 'owner_address', 'owner_house_number', 'owner_zip', 'owner_city', 'owner_country_code',
        'bank_name', 'bank_nr', 'bank_account_nr', 'bc_nr', 'iban_nr',
        'is_esr', 'esr_besr_id', 'esr_post_account_nr', 'esr_payment_for_text', 'esr_in_favour_of_text',
    ])))->toBe([]);

    \PHPUnit\Framework\Assert::markTestSkipped("No bank account with {$field} available");
})->with(['owner_zip', 'bc_nr']);
