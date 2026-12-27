<?php
declare(strict_types=1);

namespace Bexio\Resources\Other\Tasks;

use Bexio\BexioClient;
use Bexio\Resources\Other\Tasks\Requests\CreateTaskRequest;
use Bexio\Resources\Other\Tasks\Requests\DeleteTaskRequest;
use Bexio\Resources\Other\Tasks\Requests\GetTaskPrioritiesRequest;
use Bexio\Resources\Other\Tasks\Requests\GetTaskRequest;
use Bexio\Resources\Other\Tasks\Requests\GetTasksRequest;
use Bexio\Resources\Other\Tasks\Requests\GetTaskStatusesRequest;
use Bexio\Resources\Other\Tasks\Requests\UpdateTaskRequest;
use Bexio\Resources\Resource;

/**
 * @method TaskQueryBuilder query()
 */
class Task extends Resource
{
    public const INDEX_REQUEST = GetTasksRequest::class;
    public const QUERY_BUILDER = TaskQueryBuilder::class;
    public const SHOW_REQUEST = GetTaskRequest::class;
    public const CREATE_REQUEST = CreateTaskRequest::class;
    public const UPDATE_REQUEST = UpdateTaskRequest::class;
    public const DELETE_REQUEST = DeleteTaskRequest::class;
    public const INPUT_NAMES = [
        'pr_project_id' => 'project_id',
        'have_remember' => 'has_reminder',
    ];

    public function __construct(
        public ?int $id = null,
        public ?int $user_id = null,
        public ?string $finish_date = null,
        public ?string $subject = null,
        public ?int $place = null,
        public ?string $info = null,
        public ?int $contact_id = null,
        public ?int $sub_contact_id = null,
        public ?int $project_id = null,
        public ?int $entry_id = null,
        public ?int $module_id = null,
        public ?int $todo_status_id = null,
        public ?int $todo_priority_id = null,
        public ?bool $has_reminder = null,
        public ?int $remember_type_id = null,
        public ?int $remember_time_id = null,
        public ?int $communication_kind_id = null,
    ) {
    }

    public static function prepareForPipeline(array $properties): array
    {
        // Live responses use has_reminder with string booleans; the docs use have_remember.
        foreach (['has_reminder', 'have_remember'] as $field) {
            if (array_key_exists($field, $properties)) {
                $properties[$field] = match ($properties[$field]) {
                    'false' => false,
                    'true' => true,
                    default => $properties[$field],
                };
            }
        }

        return parent::prepareForPipeline($properties);
    }

    public function toApi(): array
    {
        return array_filter([
            'user_id' => $this->user_id,
            'finish_date' => $this->finish_date,
            'subject' => $this->subject,
            'info' => $this->info,
            'contact_id' => $this->contact_id,
            'sub_contact_id' => $this->sub_contact_id,
            'pr_project_id' => $this->project_id,
            'entry_id' => $this->entry_id,
            'module_id' => $this->module_id,
            'todo_status_id' => $this->todo_status_id,
            'todo_priority_id' => $this->todo_priority_id,
            'have_remember' => $this->has_reminder,
            'remember_type_id' => $this->remember_type_id,
            'remember_time_id' => $this->remember_time_id,
            'communication_kind_id' => $this->communication_kind_id,
        ], static fn (mixed $value): bool => $value !== null);
    }

    public static function priorities(BexioClient $client): array
    {
        $request = new GetTaskPrioritiesRequest();

        return $request->createDtoFromResponse($client->send($request));
    }

    public static function statuses(BexioClient $client): array
    {
        $request = new GetTaskStatusesRequest();

        return $request->createDtoFromResponse($client->send($request));
    }
}
