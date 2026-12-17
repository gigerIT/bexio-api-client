<?php

declare(strict_types=1);

namespace Bexio\Debug;

use Bexio\BexioClient;
use InvalidArgumentException;
use Saloon\Contracts\Body\HasBody;
use Saloon\Enums\Method;
use Saloon\Traits\Body\HasMultipartBody;
use Saloon\Traits\Body\HasStringBody;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'bexio:api')]
final class ApiCommand extends DebugCommand
{
    protected $signature = 'bexio:api {method : GET, POST, PUT, PATCH or DELETE} {path : Relative versioned API path}
        {--query=* : key=value}
        {--header=* : Name: value}
        {--body= : JSON, @filename or - for stdin}
        {--form=* : Multipart key=value}
        {--file=* : Multipart key=filename}
        {--dry-run : Preview without sending}'.self::OUTPUT;

    protected $description = 'Execute a Bexio API request';
    protected $help = 'php artisan bexio:api GET /2.0/contact --query=limit=5 --json
php artisan bexio:api POST /2.0/contact/search --body=@search.json --dry-run';

    protected function runDebug(): int
    {
        $method = Method::tryFrom(strtoupper($this->argument('method')));
        $path = $this->argument('path');
        if (!in_array($method, [Method::GET, Method::POST, Method::PUT, Method::PATCH, Method::DELETE], true)
            || !preg_match('~^/(?!/)[^?#\s\\\\]+$~D', $path)) {
            throw new InvalidArgumentException('Use a supported method and /version/path with separate --query options.');
        }

        $request = new ApiRequest($method, $path);
        $preview = ['method' => $method->value];
        $body = $this->option('body');
        if ($this->option('form') || $this->option('file')) {
            if ($body !== null) {
                throw new InvalidArgumentException('Choose either JSON or multipart input.');
            }
            $request = new class($method, $path) extends ApiRequest implements HasBody {
                use HasMultipartBody;
            };
            foreach ($this->option('form') as $pair) {
                [$key, $value] = $this->pair($pair);
                $request->body()->add($key, $value);
                $preview['form'][] = $pair;
            }
            foreach ($this->option('file') as $pair) {
                [$key, $file] = $this->pair($pair);
                if (!is_file($file) || !($stream = @fopen($file, 'rb'))) {
                    throw new InvalidArgumentException('Cannot read upload file.');
                }
                $request->body()->add($key, $stream, basename($file));
                $preview['files'][] = $pair;
            }
        } elseif ($body !== null) {
            if ($body === '-') {
                $body = stream_get_contents(STDIN);
            } elseif (str_starts_with($body, '@')) {
                $file = substr($body, 1);
                $body = is_file($file) ? @file_get_contents($file) : false;
            }
            if ($body === false) {
                throw new InvalidArgumentException('Cannot read JSON input.');
            }
            $preview['body'] = json_decode($body, false, 512, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
            $request = new class($method, $path) extends ApiRequest implements HasBody {
                use HasStringBody;
            };
            $request->headers()->add('Content-Type', 'application/json');
            $request->body()->set($body);
        }

        foreach ($this->option('query') as $pair) {
            [$key, $value] = $this->pair($pair);
            $request->query()->add($key, $value);
            $preview['query'][$key] = $value;
        }
        foreach ($this->option('header') as $pair) {
            [$key, $value] = $this->pair($pair, ':');
            $request->headers()->add($key, trim($value));
            $preview['header_names'][] = $key;
        }

        if ($this->option('dry-run')) {
            $preview['url'] = rtrim(app(BexioClient::class)->resolveBaseUrl(), '/').$path;
            $this->writeJson(['ok' => true, 'request' => $preview], !$this->option('json'));
            return 0;
        }

        return $this->send($request);
    }

    private function pair(string $pair, string $separator = '='): array
    {
        $parts = explode($separator, $pair, 2);
        if (count($parts) !== 2 || trim($parts[0]) === '') {
            throw new InvalidArgumentException("Expected name{$separator}value.");
        }

        return $parts;
    }
}
