<?php

use Bexio\BexioClient;
use Bexio\Resources\Contacts\Contacts\Contact;
use Illuminate\Support\Facades\Artisan;

it('finds a disposable contact through the CLI and compares typed and upstream data', function () {
    $client = testClient();
    app()->instance(BexioClient::class, $client);
    $name = 'CLI-'.bin2hex(random_bytes(8));
    $contact = (new Contact(name_1: $name))->attachClient($client)->create();

    try {
        foreach ([
            ['api', ['method' => 'GET', 'path' => '/2.0/contact/'.$contact->id]],
            ['get', ['resource' => 'contacts', 'id' => (string) $contact->id]],
            ['list', ['resource' => 'contacts', '--where' => ["name_1=$name"]]],
        ] as [$command, $args]) {
            $code = Artisan::call("bexio:$command", $args + ['--json' => true, '--fields' => 'id,name_1']);
            $output = Artisan::output();
            expect($code)->toBe(0, $output);
            $data = json_decode($output, true, flags: JSON_THROW_ON_ERROR)['data'];
            if ($command === 'list') {
                expect($data)->toHaveCount(1);
                $data = $data[0];
            }
            expect($data)->toBe(['id' => $contact->id, 'name_1' => $name]);
        }
    } finally {
        expect($contact->delete())->toBeTrue();
    }
});

it('searches a disposable draft by document number and inspects nested payments', function () {
    $client = testClient();
    app()->instance(BexioClient::class, $client);
    $invoice = new \Bexio\Resources\Sales\Invoices\Invoice(
        title: 'CLI-'.bin2hex(random_bytes(8)),
        contact_id: testContact()->id,
        is_valid_from: date('Y-m-d'),
        is_valid_to: date('Y-m-d', strtotime('+14 days')),
    );
    $invoice->positions->add(new \Bexio\Resources\Sales\ItemPositions\ItemPositionCustom(
        tax_id: testSaleTaxId(), account_id: testSalesAccount()->id,
        amount: '1', text: 'CLI test', unit_price: '10',
    ));
    $draft = $invoice->attachClient($client)->create();
    try {
        $code = Artisan::call('bexio:list', [
            'resource' => 'invoices', '--where' => ['document_nr='.$draft->document_nr],
            '--status' => 'draft', '--fields' => 'id', '--json' => true,
        ]);
        $output = Artisan::output();
        expect($code)->toBe(0, $output);
        expect(json_decode($output, true, flags: JSON_THROW_ON_ERROR)['data'])->toContain(['id' => $draft->id]);

        $code = Artisan::call('bexio:list', [
            'resource' => 'invoice-payments', '--invoice' => (string) $draft->id, '--json' => true,
        ]);
        $output = Artisan::output();
        expect($code)->toBe(0, $output);
        expect(json_decode($output, true, flags: JSON_THROW_ON_ERROR)['data'])->toBe([]);
    } finally {
        expect($draft->delete())->toBeTrue();
    }
});
