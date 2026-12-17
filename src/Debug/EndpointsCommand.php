<?php

declare(strict_types=1);

namespace Bexio\Debug;

use InvalidArgumentException;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'bexio:endpoints')]
final class EndpointsCommand extends DebugCommand
{
    protected $signature = 'bexio:endpoints {term? : Keyword or exact path template}
        {--method= : HTTP verb} {--describe : Include schemas and examples for an exact path} {--json}';
    protected $description = 'Discover documented Bexio API operations offline';
    protected $help = 'php artisan bexio:endpoints invoice
php artisan bexio:endpoints /2.0/kb_invoice/search --describe --method=POST';

    protected function runDebug(): int
    {
        $root = dirname(__DIR__, 2);
        $index = json_decode(file_get_contents($root.'/resources/bexio-endpoints.json'), true, flags: JSON_THROW_ON_ERROR);
        $term = strtolower($this->argument('term') ?? '');
        $method = strtoupper($this->option('method') ?? '');
        $details = $this->option('describe');
        $rows = [];
        foreach ($index['operations'] as [$verb, $path, $summary]) {
            if ($method && $method !== $verb) {
                continue;
            }
            if ($details ? strtolower($path) !== $term : !str_contains(strtolower("$path $summary"), $term)) {
                continue;
            }
            $row = ['method' => $verb, 'path' => $path, 'summary' => $summary];
            if ($details) {
                $spec ??= json_decode(gzdecode(file_get_contents(
                    $root.'/docs/api-sync/snapshots/'.$index['snapshot'].'.json.gz'
                )), true, flags: JSON_THROW_ON_ERROR);
                $entry = $spec['paths'][$path];
                $operation = $entry[strtolower($verb)];
                unset($operation['x-codeSamples']);
                $operation['parameters'] = array_merge($entry['parameters'] ?? [], $operation['parameters'] ?? []);
                $row['operation'] = $operation;
                $row['definitions'] = $this->definitions($operation, $spec);
            }
            $note = match ($path) {
                '/3.0/projects/{project_id}/milestones/{milestone_id}' => 'Live updates require PATCH despite documented POST.',
                '/2.0/kb_invoice/search' => 'Use is_valid_from instead of invoice_date.',
                '/2.0/kb_offer/search' => 'Use is_valid_until for quote validity.',
                '/2.0/article', '/2.0/article/{article_id}' => 'Omit article_type_id from writes.',
                default => null,
            };
            if ($note) {
                $row['live_note'] = $note;
            }
            $rows[] = $row;
        }
        if (!$rows && $details) {
            throw new InvalidArgumentException('Use an exact documented path template from bexio:endpoints.');
        }
        if ($this->option('json') || $details) {
            $this->writeJson(['ok' => true, 'snapshot' => $index['snapshot'], 'data' => $rows], !$this->option('json'));
        } else {
            foreach ($rows as $row) {
                $this->line(implode('  ', $row));
            }
        }

        return 0;
    }

    // Keep shared schemas separate to avoid duplicating nested or cyclic references.
    private function definitions(array $operation, array $spec): array
    {
        $found = [];
        $queue = [$operation];
        while ($node = array_pop($queue)) {
            array_walk_recursive($node, static function ($ref, $key) use (&$queue, &$found, $spec) {
                if ($key === '$ref' && str_starts_with($ref, '#/') && !isset($found[$ref])) {
                    $value = data_get($spec, explode('/', substr($ref, 2)));
                    if (is_array($value)) {
                        $found[$ref] = $value;
                        $queue[] = $value;
                    }
                }
            });
        }
        return $found;
    }
}
