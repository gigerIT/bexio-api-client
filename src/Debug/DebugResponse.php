<?php

declare(strict_types=1);

namespace Bexio\Debug;

use Saloon\Http\Response;
use Throwable;

final class DebugResponse
{
    public function __construct(private Response $response, private float $milliseconds)
    {
    }

    public function format(bool $hydrate, ?string $fields, bool $compact, bool $meta, bool $verbose, array $context): array
    {
        $response = $this->response;
        $ok = $response->successful();
        $out = ['ok' => $ok, 'status' => $response->status()] + $context;
        $body = $ok && isset($out['file']) ? '' : $response->body();
        $data = json_decode($body, false, 512, JSON_BIGINT_AS_STRING);
        if (json_last_error() !== JSON_ERROR_NONE) {
            $data = match (true) {
                $body === '' => null,
                preg_match('//u', $body) && !str_contains($body, "\0") => $body,
                default => ['bytes' => strlen($body), 'hint' => 'Use --output or --raw for binary data.'],
            };
        }

        if ($ok && $hydrate && !isset($out['file']) && $body !== '') {
            try {
                $dto = $response->dtoOrFail();
                $data = is_array($dto) ? array_map(fn ($row) => $row->toArray(), $dto) : $dto->toArray();
            } catch (Throwable $e) {
                $out['ok'] = false;
                $out['hydration_error'] = $e::class.'. Showing upstream data. Use --raw for original bytes.';
            }
        }

        if ($ok && !isset($out['file'])) {
            $list = is_array($data) && array_is_list($data);
            if ($list && $compact && count($data) > 10) {
                $out['omitted'] = count($data) - 10;
                $data = array_slice($data, 0, 10);
            }
            if ($fields || $compact) {
                $project = fn ($row) => $this->project($row, $fields);
                $data = $list ? array_map($project, $data) : $project($data);
            }
        }
        if (!$ok || !isset($out['file'])) {
            $out[$ok ? 'data' : 'error'] = $data;
        }
        if ($meta) {
            $headers = [];
            foreach (['Content-Type', 'X-Total-Count', 'X-Limit', 'X-Offset', 'RateLimit-Limit',
                'RateLimit-Remaining', 'RateLimit-Reset', 'Retry-After'] as $name) {
                if (($value = $response->header($name)) !== null) {
                    $headers[$name] = $value;
                }
            }
            $out['meta'] = ['duration_ms' => round($this->milliseconds, 2), 'headers' => $headers];
        }
        if ($verbose) {
            $request = $response->getPsrRequest();
            $out['request'] = ['method' => $request->getMethod(), 'path' => $request->getUri()->getPath(),
                'query' => $request->getUri()->getQuery(), 'bytes' => $request->getBody()->getSize()];
        }

        return $out;
    }

    private function project(mixed $row, ?string $fields): mixed
    {
        if ($fields) {
            $selected = [];
            foreach (array_map('trim', explode(',', $fields)) as $field) {
                $selected[$field] = data_get($row, $field);
            }
            return $selected;
        }

        if (!is_object($row) && !is_array($row)) {
            return is_string($row) && mb_strlen($row) > 200 ? mb_substr($row, 0, 200).'…' : $row;
        }

        $values = (array) $row;
        $summary = [];
        foreach (array_unique(array_merge(['id', 'uuid', 'document_nr', 'name_1', 'title', 'kb_item_status_id',
            'contact_id', 'total', 'total_remaining_payments', 'date', 'value'], array_keys($values))) as $key) {
            if (isset($values[$key]) && is_scalar($values[$key])) {
                $summary[$key] = $this->project($values[$key], null);
            }
            if (count($summary) === 10) {
                break;
            }
        }
        if (count($summary) < count($values)) {
            $summary['_omitted_fields'] = count($values) - count($summary);
        }

        return $summary;
    }
}
