<?php
declare(strict_types=1);

namespace Bexio\Resources\Sales\Concerns;

/**
 * Bexio returns a document's project as project_id but takes it as pr_project_id, and a null pr_project_id unlinks it.
 */
trait HydratesProjectLink
{
    public static function prepareForPipeline(array $properties): array
    {
        if (array_key_exists('project_id', $properties) && ! array_key_exists('pr_project_id', $properties)) {
            $properties['pr_project_id'] = $properties['project_id'];
        }

        return $properties;
    }
}
