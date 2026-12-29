<?php

use Bexio\BexioClient;
use Bexio\Resources\Accounting\Accounts\Account;
use Bexio\Resources\Accounting\Accounts\Requests\GetAccountsRequest;
use Bexio\Resources\Accounting\CalendarYears\CalendarYear;
use Bexio\Resources\Accounting\Currencies\Currency;
use Bexio\Resources\Accounting\Taxes\Requests\GetTaxesRequest;
use Bexio\Resources\Accounting\Taxes\Tax;
use Bexio\Resources\Banking\BankAccounts\BankAccount;
use Bexio\Resources\Contacts\Contacts\Contact;
use Bexio\Resources\Contacts\Contacts\Enums\ContactType;
use Bexio\Resources\Items\Items\Item;
use Bexio\Resources\Other\Users\User;
use Bexio\Resources\Projects\Projects\Project;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "uses()" function to bind a different classes or traits.
|
*/

uses(Tests\TestCase::class)
    ->beforeEach(fn() => MockClient::destroyGlobal())
    ->in(__DIR__);

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/


expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

//region Clients
function testClient(): BexioClient
{
    try {
        return BexioClient::testAccount();
    } catch (RuntimeException $exception) {
        \PHPUnit\Framework\Assert::markTestSkipped($exception->getMessage());
    }
}

function testClientDebug(): BexioClient
{
    return testClient()->debug();
}

function testFullAccountClient(): BexioClient
{
    if (env('BEXIO_TEST_ACCOUNT_PLAN') === 'trial') {
        \PHPUnit\Framework\Assert::markTestSkipped('This live flow requires access unavailable on the configured trial account');
    }

    return testClient();
}

function testMockClient(string $requestClass, string $fixture): BexioClient
{
    // For mock tests, we can use a dummy token since requests are mocked
    $client = new BexioClient('mock-token');

    return $client->withMockClient(new MockClient([
        $requestClass => MockResponse::fixture($fixture),
    ]));
}

//endregion

//region Helpers

function withTestProject(callable $callback): mixed
{
    $client = testClient();
    $user = User::useClient($client)->me();
    $states = Project::states($client);
    $types = Project::types($client);

    if ($states === [] || $types === []) {
        \PHPUnit\Framework\Assert::markTestSkipped('No compatible project configuration available');
    }

    $name = 'API sync ' . Str::uuid();
    $contact = (new Contact(name_1: $name))->attachClient($client)->create();
    try {
        $project = (new Project(
            name: $name,
            pr_state_id: $states[0]['id'],
            pr_project_type_id: $types[0]['id'],
            contact_id: $contact->id,
            user_id: $user->id,
        ))->attachClient($client)->create();
        try {
            return $callback($project);
        } finally {
            $project->delete();
        }
    } finally {
        $contact->delete();
    }
}

/** One disposable contact per test file. TestCase deletes it after the last test, also when a test failed. */
function testContact(): Contact
{
    return Tests\TestCase::$contact ??= (new Contact(
        contact_type_id: ContactType::COMPANY,
        name_1: 'API test ' . Str::uuid(),
    ))->attachClient(testClient())->create();
}

function testUserId(): int
{
    static $id;

    return $id ??= User::useClient(testClient())->me()->id;
}

function testCurrencyId(string $code): int
{
    static $ids;
    $ids ??= array_column(Currency::useClient(testClient())->all(), 'id', 'name');

    return $ids[$code];
}


function testSaleTax(): Tax
{
    static $tax;
    if ($tax === null) {
        $request = new GetTaxesRequest();
        $request->query()->add('types', 'sales_tax');
        $response = testClient()->send($request);
        $taxes = $request->createDtoFromResponse($response);
        $tax = $taxes[0];
    }
    return $tax;
}

function testSaleTaxId(): int
{
    return testSaleTax()->id;
}


/** An open revenue account that has a default tax. */
function testSalesAccount(): Account
{
    static $account;
    if ($account === null) {
        $request = new GetAccountsRequest();
        $response = testClient()->send($request);
        $accounts = Account::collect($response->json(), Collection::class);
        // Account type 1 is revenue.
        $account = $accounts->first(fn (Account $account): bool => $account->account_type === 1
            && $account->tax_id !== null && $account->is_active && ! $account->is_locked);
    }

    return $account;
}

function testAccountId(): int
{
    return testSalesAccount()->id;
}

function testBankAccountWithIban(BexioClient $client): BankAccount
{
    foreach (BankAccount::useClient($client)->all() as $account) {
        if (($account->iban_nr ?? '') !== '') {
            return $account;
        }
    }

    \PHPUnit\Framework\Assert::markTestSkipped('No bank account with IBAN available');
}

function testItemWithUnit(BexioClient $client): Item
{
    foreach (Item::useClient($client)->all() as $item) {
        if ($item->id !== null && $item->unit_id !== null) {
            return $item;
        }
    }

    \PHPUnit\Framework\Assert::markTestSkipped('No item with a unit available');
}

/** Bexio rejects payment execution dates on weekends. */
function nextPaymentExecutionDate(): string
{
    return now()->addWeekday()->toDateString();
}

/** Bexio answers 404 "There is no specified Calendar Year" for dates outside the account's calendar years. */
function skipWithoutCalendarYearFor(BexioClient $client, string $date): void
{
    foreach (CalendarYear::useClient($client)->all() as $year) {
        if (substr($year->date_start, 0, 10) <= $date && $date <= substr($year->date_end, 0, 10)) {
            return;
        }
    }

    \PHPUnit\Framework\Assert::markTestSkipped("The test account has no calendar year for {$date}");
}
