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
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\ValidationException;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;

class InputNamesModel extends Model
{
    protected $guarded = [];
}

/** A consumer's DTO with nested resources. */
class InputNamesParent extends Data
{
    public function __construct(
        public ?AccountGroup $accountGroup = null,
        #[DataCollectionOf(AccountGroup::class)] public ?array $accountGroups = null,
        public ?Account $account = null,
        #[DataCollectionOf(Account::class)] public ?array $accounts = null,
        public ?BusinessYear $businessYear = null,
        #[DataCollectionOf(BusinessYear::class)] public ?array $businessYears = null,
        public ?CalendarYear $calendarYear = null,
        #[DataCollectionOf(CalendarYear::class)] public ?array $calendarYears = null,
        public ?VatPeriod $vatPeriod = null,
        #[DataCollectionOf(VatPeriod::class)] public ?array $vatPeriods = null,
        public ?Contact $contact = null,
        #[DataCollectionOf(Contact::class)] public ?array $contacts = null,
        public ?Country $country = null,
        #[DataCollectionOf(Country::class)] public ?array $countrys = null,
        public ?Note $note = null,
        #[DataCollectionOf(Note::class)] public ?array $notes = null,
        public ?Task $task = null,
        #[DataCollectionOf(Task::class)] public ?array $tasks = null,
        public ?Milestone $milestone = null,
        #[DataCollectionOf(Milestone::class)] public ?array $milestones = null,
        public ?DocumentTemplate $documentTemplate = null,
        #[DataCollectionOf(DocumentTemplate::class)] public ?array $documentTemplates = null,
    ) {
    }
}

dataset('mapped fields', [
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
    'document template slug' => [DocumentTemplate::class, 'slug', 'template_slug', 'default', []],
]);

dataset('paths for both names', [
    'array' => [fn (string $resource, array $payload) => $resource::from($payload)],
    'request' => [fn (string $resource, array $payload) => $resource::from(Request::create('/', 'POST', $payload))],
    'collect' => [fn (string $resource, array $payload) => $resource::collect([$payload])[0]],
    'paginated list' => [fn (string $resource, array $payload) => $resource::collect(new LengthAwarePaginator([$payload], 1, 10))->items()[0]],
    'validateAndCreate' => [fn (string $resource, array $payload) => $resource::validateAndCreate($payload)],
    'nested' => [fn (string $resource, array $payload) => InputNamesParent::from([nestedKey($resource) => $payload])->{nestedKey($resource)}],
    'nested collection' => [fn (string $resource, array $payload) => InputNamesParent::from([nestedKey($resource).'s' => [$payload]])->{nestedKey($resource).'s'}[0]],
]);

dataset('paths for the Bexio name', [
    'model' => [fn (string $resource, array $payload) => $resource::from((new InputNamesModel)->forceFill($payload))],
    'collected models' => [fn (string $resource, array $payload) => $resource::collect([(new InputNamesModel)->forceFill($payload)])[0]],
    'validate' => [fn (string $resource, array $payload) => $resource::from($resource::validate($payload))],
    'validated nested' => [fn (string $resource, array $payload) => InputNamesParent::validateAndCreate([nestedKey($resource) => $payload])->{nestedKey($resource)}],
    'validated nested collection' => [fn (string $resource, array $payload) => InputNamesParent::validateAndCreate([nestedKey($resource).'s' => [$payload]])->{nestedKey($resource).'s'}[0]],
]);

function nestedKey(string $resource): string
{
    return lcfirst(class_basename($resource));
}

it('reads the property name and the Bexio name', function (
    string $resource,
    string $property,
    string $bexioName,
    mixed $value,
    array $required,
    Closure $create,
) {
    expect($create($resource, [...$required, $property => $value])->{$property})->toBe($value)
        ->and($create($resource, [...$required, $bexioName => $value])->{$property})->toBe($value)
        // A null under the Bexio name does not clear the value.
        ->and($create($resource, [...$required, $property => $value, $bexioName => null])->{$property})->toBe($value);
})->with('mapped fields')->with('paths for both names');

it('reads the Bexio name where laravel-data knows only that one', function (
    string $resource,
    string $property,
    string $bexioName,
    mixed $value,
    array $required,
    Closure $create,
) {
    expect($create($resource, [...$required, $bexioName => $value])->{$property})->toBe($value);
})->with('mapped fields')->with('paths for the Bexio name');

it('reads both parent names of a milestone', function (Closure $create) {
    expect($create(Milestone::class, ['pr_parent_milestone_id' => 5])->pr_parent_milestone_id)->toBe(5)
        ->and($create(Milestone::class, ['parent_milestone_id' => 5])->pr_parent_milestone_id)->toBe(5)
        ->and($create(Milestone::class, ['pr_parent_milestone_id' => 5, 'parent_milestone_id' => null])->pr_parent_milestone_id)->toBe(5);
})->with('paths for both names');

it('reads the property name of a milestone parent on the other paths', function (Closure $create) {
    expect($create(Milestone::class, ['pr_parent_milestone_id' => 5])->pr_parent_milestone_id)->toBe(5);
})->with('paths for the Bexio name');

it('prefers the Bexio name when a payload has both names', function () {
    $payload = ['project_id' => 1, 'pr_project_id' => 2];

    expect(Note::from($payload)->project_id)->toBe(2)
        ->and(Note::validateAndCreate($payload)->project_id)->toBe(2);
});

it('prefers the property name of a milestone parent when a payload has both names', function () {
    $payload = ['pr_parent_milestone_id' => 1, 'parent_milestone_id' => 2];

    expect(Milestone::from($payload)->pr_parent_milestone_id)->toBe(1)
        ->and(Milestone::validateAndCreate($payload)->pr_parent_milestone_id)->toBe(1);
});

it('reports an invalid Bexio field of a nested resource', function () {
    InputNamesParent::validateAndCreate(['note' => ['pr_project_id' => 'abc']]);
})->throws(ValidationException::class);

it('keeps the property name of a nested resource on validated input', function () {
    $parent = InputNamesParent::validateAndCreate(['note' => ['project_id' => 5], 'notes' => [['project_id' => 6]]]);

    expect($parent->note->project_id)->toBe(5)
        ->and($parent->notes[0]->project_id)->toBe(6);
});
