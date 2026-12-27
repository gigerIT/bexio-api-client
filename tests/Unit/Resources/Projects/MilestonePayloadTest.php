<?php

use Bexio\BexioClient;
use Bexio\Resources\Projects\Milestones\Milestone;
use Bexio\Resources\Projects\Milestones\Requests\CreateMilestoneRequest;
use Bexio\Resources\Projects\Milestones\Requests\GetMilestoneRequest;
use Bexio\Resources\Projects\Milestones\Requests\GetMilestonesRequest;
use Bexio\Resources\Projects\Milestones\Requests\UpdateMilestoneRequest;
use Illuminate\Http\Request;
use Saloon\Enums\Method;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;

it('updates milestones with the live PATCH contract and retains project context', function () {
    $mock = new MockClient([
        UpdateMilestoneRequest::class => MockResponse::make(['id' => 17, 'name' => 'Updated milestone']),
    ]);
    $client = (new BexioClient('mock-token'))->withMockClient($mock);
    $milestone = new Milestone(project_id: 42, name: 'Updated milestone', id: 17, end_date: '2026-12-31');

    $updated = $milestone->attachClient($client)->update();

    expect($updated->project_id)->toBe(42)->and($updated->id)->toBe(17);
    $mock->assertSent(fn (UpdateMilestoneRequest $request): bool =>
        $request->getMethod() === Method::PATCH
        && $request->resolveEndpoint() === '/3.0/projects/42/milestones/17'
        && $request->body()->all() === [
            'name' => 'Updated milestone', 'end_date' => '2026-12-31',
            'comment' => null, 'parent_milestone_id' => null,
        ]
    );
});

it('reads the milestone parent under its current and former response name', function (string $field) {
    $payload = ['id' => 17, 'name' => 'Child', $field => 5];
    $client = (new BexioClient('mock-token'))->withMockClient(new MockClient([
        GetMilestoneRequest::class => MockResponse::make($payload),
        GetMilestonesRequest::class => MockResponse::make([$payload]),
    ]));

    $found = Milestone::useClient($client)->forProject(42)->find(17);
    $listed = Milestone::useClient($client)->query()->forProject(42)->get();

    expect($found->pr_parent_milestone_id)->toBe(5)
        ->and($listed[0]->pr_parent_milestone_id)->toBe(5)
        ->and($found->toArray())->toHaveKey('pr_parent_milestone_id', 5);
})->with(['parent_milestone_id', 'pr_parent_milestone_id']);

it('writes the milestone parent under the name Bexio accepts', function (string $requestClass) {
    $milestone = new Milestone(project_id: 42, name: 'Child', id: 17, end_date: '2026-12-31', pr_parent_milestone_id: 5);

    expect((new $requestClass($milestone))->body()->all())->toBe([
        'name' => 'Child', 'end_date' => '2026-12-31', 'comment' => null, 'parent_milestone_id' => 5,
    ]);
})->with([[CreateMilestoneRequest::class], [UpdateMilestoneRequest::class]]);

it('accepts both parent names on every creation path', function (string $field, Closure $create) {
    expect($create(['name' => 'Child', $field => 5])->pr_parent_milestone_id)->toBe(5);
})->with(['parent_milestone_id', 'pr_parent_milestone_id'])->with([
    'from' => [fn (array $payload) => Milestone::from($payload)],
    'validateAndCreate' => [fn (array $payload) => Milestone::validateAndCreate($payload)],
    'collect' => [fn (array $payload) => Milestone::collect([$payload])[0]],
    'request' => [fn (array $payload) => Milestone::from(Request::create('/', 'POST', $payload))],
]);

it('sends only the selected milestone fields', function (string $requestClass) {
    $milestone = fn () => new Milestone(project_id: 42, name: 'Child', id: 17, end_date: '2026-12-31', pr_parent_milestone_id: 5);
    $body = fn (Milestone $milestone): array => (new $requestClass($milestone))->body()->all();

    expect($body($milestone()->only('name')))->toBe(['name' => 'Child'])
        ->and($body($milestone()->only('pr_parent_milestone_id')))->toBe(['parent_milestone_id' => 5])
        ->and($body($milestone()->except('comment', 'pr_parent_milestone_id')))->toBe(['name' => 'Child', 'end_date' => '2026-12-31']);
})->with([[CreateMilestoneRequest::class], [UpdateMilestoneRequest::class]]);

it('sends only the fields set on a milestone from useClient', function (string $operation, string $requestClass) {
    $mock = new MockClient([$requestClass => MockResponse::make(['id' => 17, 'name' => 'Renamed'])]);
    $milestone = Milestone::useClient((new BexioClient('mock-token'))->withMockClient($mock))->forProject(42);
    $milestone->id = 17;
    $milestone->name = 'Renamed';

    $milestone->{$operation}();

    expect($mock->getLastPendingRequest()->body()->all())->toBe(['name' => 'Renamed']);
})->with([['create', CreateMilestoneRequest::class], ['update', UpdateMilestoneRequest::class]]);
