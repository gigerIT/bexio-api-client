<?php

use Bexio\BexioClient;
use Bexio\Resources\Banking\Payments\Payment;
use Bexio\Resources\Banking\Payments\PaymentRecipient;
use Bexio\Resources\Banking\Payments\PaymentRecipientAddress;
use Bexio\Resources\Files\File;
use Bexio\Resources\Other\Notes\Note;
use Bexio\Resources\Other\Tasks\Task;
use Bexio\Resources\Projects\Projects\Project;
use Bexio\Resources\Purchase\OutgoingPayments\OutgoingPayment;
use Bexio\Resources\Purchase\PurchaseOrders\PurchaseOrder;
use Bexio\Resources\Purchase\PurchaseOrders\Requests\UpdatePurchaseOrderRequest;
use Bexio\Resources\Resource;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;

function requestBody(Resource $resource, string $operation): array
{
    $request = constant($resource::class . "::{$operation}_REQUEST");

    return (new $request($resource))->body()->all();
}

function fullNote(): Note
{
    return new Note(10, 1, '2026-01-01 08:00:00', 'Review', 'Info', 2, 3, 4, 5);
}

function fullTask(): Task
{
    return new Task(11, 1, '2026-01-01 08:00:00', 'Review', 9, 'Info', 2, 3, 4, 5, 6, 7, 8, true, 1, 2, 3);
}

function fullFile(): File
{
    return File::from(['id' => 12, 'name' => 'Scan', 'is_archived' => false, 'source_type' => 'web', 'user_id' => 1, 'extension' => 'pdf']);
}

it('sends every writable field of a fully built resource', function (string $operation, Closure $resource, array $body) {
    expect(requestBody($resource(), $operation))->toEqual($body);
})->with(['CREATE', 'UPDATE'])->with([
    'note' => [fullNote(...), [
        'user_id' => 1, 'event_start' => '2026-01-01 08:00:00', 'subject' => 'Review', 'info' => 'Info',
        'contact_id' => 2, 'pr_project_id' => 3, 'entry_id' => 4, 'module_id' => 5,
    ]],
    'note with nulls' => [fn () => new Note(id: 10, subject: 'Review'), [
        'user_id' => null, 'event_start' => null, 'subject' => 'Review', 'info' => null,
        'contact_id' => null, 'pr_project_id' => null, 'entry_id' => null, 'module_id' => null,
    ]],
    'task' => [fullTask(...), [
        'user_id' => 1, 'finish_date' => '2026-01-01 08:00:00', 'subject' => 'Review', 'info' => 'Info', 'contact_id' => 2,
        'sub_contact_id' => 3, 'pr_project_id' => 4, 'entry_id' => 5, 'module_id' => 6, 'todo_status_id' => 7, 'todo_priority_id' => 8,
        'have_remember' => true, 'remember_type_id' => 1, 'remember_time_id' => 2, 'communication_kind_id' => 3,
    ]],
    'task with nulls' => [fn () => new Task(id: 11, subject: 'Review'), ['subject' => 'Review']],
]);

it('sends every updatable field of a fully built resource', function (Closure $resource, array $body) {
    expect(requestBody($resource(), 'UPDATE'))->toEqual($body);
})->with([
    'file' => [fullFile(...), ['name' => 'Scan', 'is_archived' => false, 'source_type' => 'web']],
]);

it('sends only the selected fields', function (Closure $resource, array $body) {
    expect(requestBody($resource(), 'UPDATE'))->toEqual($body);
})->with([
    'note only' => [fn () => fullNote()->only('subject', 'project_id'), ['subject' => 'Review', 'pr_project_id' => 3]],
    'note except' => [fn () => fullNote()->except('info', 'contact_id', 'project_id', 'entry_id', 'module_id'), [
        'user_id' => 1, 'event_start' => '2026-01-01 08:00:00', 'subject' => 'Review',
    ]],
    'task only' => [fn () => fullTask()->only('subject', 'project_id'), ['subject' => 'Review', 'pr_project_id' => 4]],
    'task reminder' => [fn () => fullTask()->only('has_reminder', 'remember_type_id', 'remember_time_id'), [
        'have_remember' => true, 'remember_type_id' => 1, 'remember_time_id' => 2,
    ]],
    'file only' => [fn () => fullFile()->only('name'), ['name' => 'Scan']],
]);

it('sends only the fields set on a resource from useClient', function (string $class, array $set, string $operation, array $body) {
    $resource = $class::useClient(new BexioClient('mock-token'));
    foreach ($set as $property => $value) {
        $resource->{$property} = $value;
    }

    expect(requestBody($resource, $operation))->toEqual($body);
})->with([
    'note create' => [Note::class, ['subject' => 'New'], 'CREATE', ['subject' => 'New']],
    'note update' => [Note::class, ['id' => 10, 'subject' => 'New'], 'UPDATE', ['subject' => 'New']],
    'task create' => [Task::class, ['subject' => 'New'], 'CREATE', ['subject' => 'New']],
    'task update' => [Task::class, ['id' => 11, 'subject' => 'New'], 'UPDATE', ['subject' => 'New']],
    'project create' => [Project::class, ['name' => 'New'], 'CREATE', ['name' => 'New']],
    'project update' => [Project::class, ['id' => 13, 'name' => 'New'], 'UPDATE', ['name' => 'New']],
    'payment create' => [Payment::class, ['message' => 'New'], 'CREATE', ['message' => 'New']],
    'payment update' => [Payment::class, ['uuid' => 'uuid', 'message' => 'New'], 'UPDATE', ['message' => 'New']],
    'outgoing payment update' => [OutgoingPayment::class, ['id' => 'id', 'amount' => 1.25], 'UPDATE', ['payment_id' => 'id', 'amount' => 1.25]],
    'payment allowance without a type' => [Payment::class, ['allowance' => 'no_fee'], 'CREATE', ['allowance' => 'no_fee']],
    'purchase order create' => [PurchaseOrder::class, ['title' => 'New'], 'CREATE', ['title' => 'New']],
    'purchase order update' => [PurchaseOrder::class, ['id' => 14, 'title' => 'New', 'positions' => []], 'UPDATE', ['title' => 'New', 'positions' => []]],
]);

// Bexio replaces the purchase order on update: left-out addresses, texts and dates are blanked, left-out positions deleted.
it('sends the full purchase order on update, even with a selection', function (Closure $select) {
    $written = [
        'contact_id' => 14, 'user_id' => 1, 'title' => 'New', 'project_id' => null, 'header' => 'Header',
        'is_valid_from' => '2026-01-05', 'delivery_address_type' => 'manual',
        'contact_address_manual' => "Recipient\nStreet 1", 'delivery_address_manual' => "Warehouse\nStreet 2",
        'positions' => ['total' => 20, 'required' => [['id' => 5, 'type' => 'custom', 'text' => 'Line']], 'optional' => [], 'discount' => []],
    ];
    $order = PurchaseOrder::from([
        'id' => 14, 'document_nr' => 'B-1', 'kb_item_status_id' => 22, 'custom_translations' => ['total' => 'Total'],
        'date_format' => ['date_format_id' => 1, 'date_format' => 'd.m.Y'], ...$written,
    ]);

    $body = requestBody($select($order), 'UPDATE');

    expect(array_intersect_key($body, $written))->toEqual($written)
        ->and($body)->not->toHaveKeys(['id', 'document_nr', 'kb_item_status_id', 'custom_translations', 'date_format']);
})->with([
    'no selection' => [fn (PurchaseOrder $order) => $order],
    'only' => [fn (PurchaseOrder $order) => $order->only('title')],
    'except' => [fn (PurchaseOrder $order) => $order->except('positions', 'contact_address_manual')],
]);

it('refuses to update a purchase order without its positions', function (PurchaseOrder $order) {
    $mock = new MockClient([UpdatePurchaseOrderRequest::class => MockResponse::make([])]);
    $order->attachClient((new BexioClient('mock-token'))->withMockClient($mock));

    expect(fn () => $order->update())->toThrow(LogicException::class, 'find()');
    $mock->assertNothingSent();
})->with([
    'list row' => [fn () => PurchaseOrder::from(['id' => 14, 'contact_id' => 1, 'title' => 'New'])],
    'null positions' => [fn () => new PurchaseOrder(contact_id: 1, id: 14, positions: null)],
    'useClient instance' => [fn () => tap(PurchaseOrder::useClient(new BexioClient('mock-token')), function (PurchaseOrder $order) {
        $order->id = 14;
        $order->title = 'New';
    })],
]);

it('keeps the permanent selection of a purchase order after an update', function () {
    $order = (new PurchaseOrder(contact_id: 1, id: 14, title: 'New', positions: []))->onlyPermanently('title');

    expect(requestBody($order, 'UPDATE'))->toHaveKeys(['contact_id', 'positions'])
        ->and($order->toArray())->toBe(['title' => 'New']);
});

// Bexio replaces the payment on update: a left-out optional field is blanked, a left-out required field is rejected.
it('sends the full banking payment on update, even with a selection', function (string $type, array $typeFields, Closure $select) {
    $recipient = ['name' => 'API', 'iban' => 'CH00', 'address' => [
        'street_name' => 'Street', 'house_number' => '1', 'zip' => '3000', 'city' => 'Bern', 'country_code' => 'CH',
    ]];
    $payment = Payment::from([
        'id' => 15, 'uuid' => 'uuid', 'recipient' => $recipient, 'amount' => '1.250000', 'currency' => 'CHF',
        'execution_date' => '2026-01-05', 'is_salary' => false, 'type' => $type, 'is_editing_restricted' => true,
        'status' => 'open', ...$typeFields,
    ]);

    expect(requestBody($select($payment), 'UPDATE'))->toEqual([
        'recipient' => $recipient, 'amount' => 1.25, 'currency' => 'CHF', 'execution_date' => '2026-01-05',
        'is_salary' => false, 'type' => $type, 'is_editing_restricted' => true, 'message' => null, ...$typeFields,
    ]);
})->with([
    'IBAN' => ['iban', ['allowance' => 'no_fee', 'message' => 'Thanks']],
    'QR' => ['qr', ['qr_reference_number' => 'R1', 'additional_information' => 'Info']],
])->with([
    'no selection' => [fn (Payment $payment) => $payment],
    'only' => [fn (Payment $payment) => $payment->only('message')],
    'only a nested field' => [fn (Payment $payment) => $payment->only('recipient.name')],
    'except optional fields' => [fn (Payment $payment) => $payment->except('message', 'additional_information')],
    'except the type' => [fn (Payment $payment) => $payment->except('type')],
    'only on the recipient' => [fn (Payment $payment) => tap($payment, fn () => $payment->recipient->only('name'))],
    'permanent except on the recipient' => [fn (Payment $payment) => tap($payment, fn () => $payment->recipient->exceptPermanently('iban'))],
    'except on the address' => [fn (Payment $payment) => tap($payment, fn () => $payment->recipient->address->except('city'))],
]);

it('keeps the selections and wrap of the caller when it builds a banking payment update', function (Closure $configure) {
    $payment = new Payment(
        uuid: 'uuid', recipient: new PaymentRecipient('API', 'CH00', new PaymentRecipientAddress('Street', '1', '3000', 'Bern', 'CH')),
        amount: 1.25, type: 'iban', message: 'Thanks',
    );
    $configure($payment);
    $context = fn (): array => [
        $payment->getDataContext()->toSerializedArray(),
        $payment->recipient->getDataContext()->toSerializedArray(),
        $payment->recipient->address->getDataContext()->toSerializedArray(),
    ];
    $before = $context();

    requestBody($payment, 'UPDATE');

    expect($context())->toEqual($before);
})->with([
    'only' => [fn (Payment $payment) => $payment->onlyPermanently('message')],
    'except' => [fn (Payment $payment) => $payment->exceptPermanently('message')],
    'include' => [fn (Payment $payment) => $payment->includePermanently('recipient')],
    'exclude' => [fn (Payment $payment) => $payment->excludePermanently('recipient')],
    'wrap' => [fn (Payment $payment) => $payment->wrap('payment')],
    'recipient' => [fn (Payment $payment) => $payment->recipient->only('name')],
    'address' => [fn (Payment $payment) => $payment->recipient->address->exceptPermanently('city')],
]);

it('leaves unset recipient fields out of a banking payment update', function () {
    $client = new BexioClient('mock-token');
    $payment = Payment::useClient($client);
    $payment->uuid = 'uuid';
    $payment->recipient = PaymentRecipient::useClient($client);
    $payment->recipient->name = 'API';

    expect(requestBody($payment, 'UPDATE'))->toEqual(['recipient' => ['name' => 'API']]);
});

it('sends the full outgoing payment on update, even with a selection', function (Closure $select) {
    $payment = new OutgoingPayment(
        id: 'payment-id', bill_id: 'bill-id', payment_type: 'IBAN', execution_date: '2026-01-05', amount: 1.25,
        fee_type: 'NO_FEE', is_salary_payment: false, reference_no: 'R1', message: 'Thanks', receiver_iban: 'CH00', receiver_name: 'API',
        receiver_street: 'Street', receiver_house_no: '1', receiver_city: 'Bern', receiver_postcode: '3000', receiver_country_code: 'CH',
    );

    expect(requestBody($select($payment), 'UPDATE'))->toBe([
        'payment_id' => 'payment-id', 'execution_date' => '2026-01-05', 'amount' => 1.25, 'fee_type' => 'NO_FEE',
        'is_salary_payment' => false, 'reference_no' => 'R1', 'message' => 'Thanks', 'receiver_iban' => 'CH00', 'receiver_name' => 'API',
        'receiver_street' => 'Street', 'receiver_house_no' => '1', 'receiver_city' => 'Bern', 'receiver_postcode' => '3000',
        'receiver_country_code' => 'CH',
    ]);
})->with([
    'no selection' => [fn (OutgoingPayment $payment) => $payment],
    'only' => [fn (OutgoingPayment $payment) => $payment->only('amount')],
    'except' => [fn (OutgoingPayment $payment) => $payment->except('execution_date')],
]);
