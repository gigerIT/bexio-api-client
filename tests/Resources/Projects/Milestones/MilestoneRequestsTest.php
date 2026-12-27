<?php

namespace Bexio\Resources\Projects\Milestones\Requests;

use Bexio\Resources\Projects\Milestones\Milestone;
use Bexio\Resources\Projects\Projects\Project;
use Saloon\Http\Response;

it('builds milestone requests with project context', function () {
    $milestone = new Milestone(
        project_id: 123,
        name: 'Planning',
        id: 456,
        end_date: '2026-05-31',
        comment: 'Initial planning',
        pr_parent_milestone_id: 789,
    );

    expect((new GetMilestonesRequest(123, 20, 5))->resolveEndpoint())
        ->toBe('/3.0/projects/123/milestones')
        ->and((new GetMilestoneRequest(123, 456))->resolveEndpoint())
        ->toBe('/3.0/projects/123/milestones/456')
        ->and((new CreateMilestoneRequest($milestone))->resolveEndpoint())
        ->toBe('/3.0/projects/123/milestones')
        ->and((new UpdateMilestoneRequest($milestone))->resolveEndpoint())
        ->toBe('/3.0/projects/123/milestones/456')
        ->and((new DeleteMilestoneRequest(123, 456))->resolveEndpoint())
        ->toBe('/3.0/projects/123/milestones/456');

    $body = new \ReflectionMethod(CreateMilestoneRequest::class, 'defaultBody');
    $body->setAccessible(true);

    expect($body->invoke(new CreateMilestoneRequest($milestone)))
        ->toMatchArray([
            'name' => 'Planning',
            'end_date' => '2026-05-31',
            'comment' => 'Initial planning',
            'pr_parent_milestone_id' => 789,
        ])
        ->not->toHaveKeys(['id', 'project_id']);
});

it('can create update fetch and delete a disposable milestone', function () {
    withTestProject(function (Project $project): void {
        $milestone = (new Milestone(
            project_id: $project->id,
            name: 'API milestone ' . uniqid(),
            end_date: '2026-12-31',
            comment: 'Created by endpoint completion tests',
        ))
            ->attachClient(testClient())
            ->create();

        try {
            $milestone->name .= ' updated';
            $updated = $milestone->update();
            $found = Milestone::useClient(testClient())
                ->forProject($project->id)
                ->find($milestone->id);
            $listed = Milestone::useClient(testClient())->query()->forProject($project->id)->get();

            expect($updated)->toBeInstanceOf(Milestone::class)
                ->and($updated->name)->toBe($milestone->name)
                ->and($found)->toBeInstanceOf(Milestone::class)
                ->and($found->id)->toBe($milestone->id)
                ->and(array_column($listed, 'id'))->toContain($milestone->id);
        } finally {
            Milestone::useClient(testClient())
                ->forProject($project->id)
                ->delete($milestone->id);
        }
    });
});

it('keeps the parent of a disposable milestone', function () {
    withTestProject(function (Project $project): void {
        $client = testClient();
        $response = null;
        $client->middleware()->onResponse(function (Response $received) use (&$response): void {
            $response = $received;
        });
        $create = fn (string $name, ?int $parentId = null): Milestone => (new Milestone(
            project_id: $project->id,
            name: $name . ' ' . uniqid(),
            end_date: '2026-12-31',
            pr_parent_milestone_id: $parentId,
        ))->attachClient($client)->create();
        $fetch = fn (int $id): Milestone => Milestone::useClient($client)->forProject($project->id)->find($id);
        // CI logs are public: report key names and the parent values only.
        $expectParent = function (string $step, Milestone $milestone, int $parentId) use (&$response): void {
            $payload = $response->json();

            expect($milestone->pr_parent_milestone_id)->toBe($parentId, sprintf(
                '%s: expected parent %d, response has pr_parent_milestone_id %s, parent_milestone_id %s, keys: %s',
                $step,
                $parentId,
                json_encode($payload['pr_parent_milestone_id'] ?? null),
                json_encode($payload['parent_milestone_id'] ?? null),
                implode(', ', array_keys($payload)),
            ));
        };
        $created = [];

        try {
            $parent = $created[] = $create('API parent');
            $otherParent = $created[] = $create('API other parent');
            $child = $created[] = $create('API child', $parent->id);
            $expectParent('Create', $child, $parent->id);

            $child = $fetch($child->id);
            $expectParent('Fetch after create', $child, $parent->id);

            $child->name .= ' updated';
            $child->update();
            $child = $fetch($child->id);
            $expectParent('Fetch after renaming', $child, $parent->id);

            // Tells an accepted parent field from one that updates ignore.
            $child->pr_parent_milestone_id = $otherParent->id;
            $child->update();
            $expectParent('Fetch after changing the parent', $fetch($child->id), $otherParent->id);
        } finally {
            foreach (array_reverse($created) as $milestone) {
                $milestone->delete();
            }
        }
    });
});
