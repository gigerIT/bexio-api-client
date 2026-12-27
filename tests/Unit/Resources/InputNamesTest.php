<?php

use Bexio\Resources\Accounting\AccountGroups\AccountGroup;
use Bexio\Resources\Accounting\Accounts\Account;
use Bexio\Resources\Accounting\BusinessYears\BusinessYear;
use Bexio\Resources\Accounting\CalendarYears\CalendarYear;
use Bexio\Resources\Accounting\VatPeriods\VatPeriod;
use Bexio\Resources\Contacts\Contacts\Contact;
use Bexio\Resources\Other\Countries\Country;
use Bexio\Resources\Other\Notes\Note;
use Bexio\Resources\Other\Tasks\Task;
use Bexio\Resources\Projects\Milestones\Milestone;
use Bexio\Resources\Sales\DocumentTemplates\DocumentTemplate;
use Illuminate\Http\Request;

it('accepts the property name and the Bexio name on every creation path', function (
    string $resource,
    string $property,
    string $bexioName,
    mixed $value,
    array $required,
    Closure $create,
) {
    expect($create($resource, [...$required, $property => $value])->{$property})->toBe($value)
        ->and($create($resource, [...$required, $bexioName => $value])->{$property})->toBe($value);
})->with([
    'account group' => [AccountGroup::class, 'parent_id', 'parent_fibu_account_group_id', 5, []],
    'account' => [Account::class, 'account_group_id', 'fibu_account_group_id', 5, [
        'id' => 1, 'account_no' => '1000', 'name' => 'Cash', 'account_type' => 1, 'tax_id' => null, 'is_active' => true, 'is_locked' => false,
    ]],
    'business year start' => [BusinessYear::class, 'date_start', 'start', '2026-01-01', []],
    'business year end' => [BusinessYear::class, 'date_end', 'end', '2026-12-31', []],
    'calendar year start' => [CalendarYear::class, 'date_start', 'start', '2026-01-01', []],
    'calendar year end' => [CalendarYear::class, 'date_end', 'end', '2026-12-31', []],
    'VAT period start' => [VatPeriod::class, 'date_from', 'start', '2026-01-01', []],
    'VAT period end' => [VatPeriod::class, 'date_to', 'end', '2026-03-31', []],
    'contact title' => [Contact::class, 'titel_id', 'title_id', 5, ['contact_type_id' => 1, 'user_id' => 1, 'owner_id' => 1]],
    'country code' => [Country::class, 'iso3166_alpha2', 'iso_3166_alpha2', 'KI', []],
    'note project' => [Note::class, 'project_id', 'pr_project_id', 5, []],
    'task project' => [Task::class, 'project_id', 'pr_project_id', 5, []],
    'task reminder' => [Task::class, 'has_reminder', 'have_remember', true, []],
    'milestone parent' => [Milestone::class, 'pr_parent_milestone_id', 'parent_milestone_id', 5, []],
    'document template slug' => [DocumentTemplate::class, 'slug', 'template_slug', 'default', []],
])->with([
    'from' => [fn (string $resource, array $payload) => $resource::from($payload)],
    'validateAndCreate' => [fn (string $resource, array $payload) => $resource::validateAndCreate($payload)],
    'collect' => [fn (string $resource, array $payload) => $resource::collect([$payload])[0]],
    'request' => [fn (string $resource, array $payload) => $resource::from(Request::create('/', 'POST', $payload))],
]);

it('prefers the Bexio name when a payload has both names', function () {
    expect(Note::from(['project_id' => 1, 'pr_project_id' => 2])->project_id)->toBe(2);
});
