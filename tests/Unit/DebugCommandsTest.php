<?php

use Bexio\BexioClient;
use Illuminate\Support\Facades\Artisan;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;

function debugMock(mixed $body, int $status = 200): MockClient
{
    $mock = new MockClient([MockResponse::make($body, $status, ['X-Total-Count' => '15'])]);
    app()->instance(BexioClient::class, (new BexioClient('cli-test-secret'))->withMockClient($mock));
    return $mock;
}

function runDebugJson(string $command, array $args = [], int $exit = 0): array
{
    $code = Artisan::call("bexio:$command", ['--json' => true] + $args);
    $output = Artisan::output();
    expect($code)->toBe($exit, $output);
    return json_decode($output, true, flags: JSON_THROW_ON_ERROR);
}

it('discovers commands and offline schemas without resolving a client', function () {
    app()->bind(BexioClient::class, fn () => throw new LogicException('Unexpected client'));
    foreach (['api', 'endpoints', 'status', 'get', 'list'] as $command) {
        expect(Artisan::call('help', ['command_name' => "bexio:$command"]))->toBe(0);
        expect(Artisan::output())->toContain("php artisan bexio:$command");
    }
    $result = runDebugJson('endpoints', ['term' => '/2.0/kb_invoice/search', '--describe' => true]);
    expect($result['data'][0]['operation']['requestBody'])->toBeArray()
        ->and($result['data'][0]['live_note'])->toContain('is_valid_from');
    expect(count(runDebugJson('endpoints')['data']))->toBeGreaterThan(300);
});

it('sends exact method, query, headers and body through the bound client', function (string $method) {
    $mock = debugMock(['a' => ['b' => 3], 'unused' => 5]);
    $json = '[{"a":{},"b":[]}]';
    $data = runDebugJson('api', [
        'method' => $method, 'path' => '/4.0/example', '--query' => ['limit=2', 'offset=3'],
        '--header' => ['X-Debug: abc'], '--fields' => 'a.b', '--meta' => true,
    ] + (in_array($method, ['POST', 'PATCH', 'PUT']) ? ['--body' => $json] : []));
    $request = $mock->getLastResponse()->getPsrRequest();
    expect($request->getMethod())->toBe($method)
        ->and((string) $request->getUri())->toBe('https://api.bexio.com/4.0/example?limit=2&offset=3')
        ->and($request->getHeaderLine('X-Debug'))->toBe('abc')
        ->and($request->getHeaderLine('Authorization'))->toContain('cli-test-secret')
        ->and($data['data'])->toBe(['a.b' => 3])
        ->and($data['meta']['headers']['X-Total-Count'])->toBe('15');
    if (in_array($method, ['POST', 'PATCH', 'PUT'])) {
        expect((string) $request->getBody())->toBe($json);
    }
})->with(['GET', 'POST', 'PUT', 'PATCH', 'DELETE']);

it('keeps local diagnostics and previews offline', function () {
    $mock = debugMock([]);
    expect(runDebugJson('status')['data']['authenticator_configured'])->toBeTrue();
    expect(Artisan::output())->not->toContain('cli-test-secret');
    $params = ['method' => 'POST', 'path' => '/2.0/contact'];
    expect(runDebugJson('api', $params + ['--dry-run' => true, '--body' => '{}'])['request']['method'])->toBe('POST');
    runDebugJson('api', $params + ['--body' => '{'], 2);
    runDebugJson('api', ['method' => 'GET', 'path' => '//other.example'], 2);
    runDebugJson('list', ['resource' => 'invoice-payments'], 2);
    runDebugJson('list', ['resource' => 'orders', '--status' => 'paid'], 2);
    $mock->assertSentCount(0);
});

it('reports API errors without losing details', function (int $status) {
    debugMock(['reason' => 'problem'], $status);
    $result = runDebugJson('api', ['method' => 'GET', 'path' => '/2.0/contact'], 1);
    expect($result['status'])->toBe($status)->and($result['error']['reason'])->toBe('problem');
})->with([401, 403, 404, 422, 429, 500]);

it('supports multipart files and form fields', function () {
    $mock = debugMock('', 204);
    $result = runDebugJson('api', ['method' => 'POST', 'path' => '/3.0/files',
        '--file' => ['file='.__FILE__], '--form' => ['title=sample']]);
    $request = $mock->getLastResponse()->getPsrRequest();
    expect($request->getHeaderLine('Content-Type'))->toContain('multipart/form-data')
        ->and((string) $request->getBody())->toContain('name="title"', 'filename="DebugCommandsTest.php"')
        ->and($result['data'])->toBeNull();
});

it('builds sales searches with enum values and pagination', function () {
    $mock = debugMock([]);
    runDebugJson('list', ['resource' => 'invoices', '--status' => 'paid', '--where' => ['document_nr=ABC'], '--limit' => '3']);
    $request = $mock->getLastResponse()->getPsrRequest();
    expect($request->getUri()->getPath())->toBe('/2.0/kb_invoice/search')
        ->and($request->getUri()->getQuery())->toContain('limit=3')
        ->and(json_decode((string) $request->getBody(), true))->toBe([
            ['field' => 'document_nr', 'criteria' => '=', 'value' => 'ABC'],
            ['field' => 'kb_item_status_id', 'criteria' => '=', 'value' => 9],
        ]);
});

it('lists resources using existing requests', function ($resource, $path) {
    $mock = debugMock([]);
    runDebugJson('list', ['resource' => $resource] + (str_contains($resource, '-') ? ['--invoice' => '42'] : []));
    expect($mock->getLastRequest()->resolveEndpoint())->toBe('/2.0/'.$path);
})->with([
    ['invoices', 'kb_invoice'], ['orders', 'kb_order'], ['quotes', 'kb_offer'],
    ['contacts', 'contact'], ['items', 'article'], ['invoice-payments', 'kb_invoice/42/payment'],
    ['invoice-reminders', 'kb_invoice/42/kb_reminder'],
]);

it('hydrates nested data and allows bypassing DTOs', function () {
    debugMock(['id' => 3, 'value' => '12']);
    $args = ['resource' => 'invoice-payments', 'id' => '3', '--invoice' => '42'];
    expect(runDebugJson('get', $args)['data']['kb_invoice_id'])->toBe(42);
    $body = '{"unexpected":"<info>untouched</info>"}';
    debugMock($body);
    expect(Artisan::call('bexio:get', $args + ['--raw' => true]))->toBe(0);
    expect(Artisan::output())->toBe($body);
});

it('distinguishes client failures from HTTP errors', function () {
    app()->bind(BexioClient::class, fn () => throw new RuntimeException('secret'));
    runDebugJson('status', [], 3);
    expect(Artisan::output())->not->toContain('secret');
});

it('keeps unrelated commands independent from the Bexio client', function () {
    app()->bind(BexioClient::class, fn () => throw new LogicException('Unexpected client'));
    expect(Artisan::call('env'))->toBe(0);
    expect(Artisan::call('list', ['namespace' => 'bexio']))->toBe(0);
    expect(Artisan::output())->toContain('bexio:status', 'bexio:api', 'bexio:get', 'bexio:list', 'bexio:endpoints');
});

it('preserves binary downloads', function () {
    $path = tempnam(sys_get_temp_dir(), 'bexio');
    try {
        $bytes = "\0\1\xff\r\n";
        debugMock($bytes);
        runDebugJson('api', ['method' => 'GET', 'path' => '/3.0/files/123', '--output' => $path]);
        expect(file_get_contents($path))->toBe($bytes);
    } finally {
        unlink($path);
    }
});

it('returns the upstream body even when a resource cannot hydrate', function () {
    $mock = debugMock(['id' => 42, 'kb_item_status_id' => -99]);
    $result = runDebugJson('get', ['resource' => 'invoices', 'id' => '42'], 3);
    expect($result)->toHaveKey('hydration_error')->and($result['data']['id'])->toBe(42);
    $mock->assertSentCount(1);
});

it('keeps debug files out of a fresh web application', function () {
    $code = <<<'CODE'
require 'vendor/autoload.php';
$app = new class(getcwd()) extends Illuminate\Foundation\Application {
    public function runningInConsole(): bool { return false; }
};
$app->instance('config', new Illuminate\Config\Repository());
$app->register(Bexio\BexioServiceProvider::class)->boot();
$app->make(Bexio\BexioClient::class);
foreach (get_included_files() as $file) {
    if (str_contains($file, '/src/Debug/')) {
        throw new LogicException($file);
    }
}
CODE;
    $process = new Symfony\Component\Process\Process([PHP_BINARY, '-r', $code], dirname(__DIR__, 2));
    $process->run();
    expect($process->isSuccessful())->toBeTrue($process->getErrorOutput().$process->getOutput());
});

it('previews a file and preserves JSON object and array shapes', function () {
    $path = tempnam(sys_get_temp_dir(), 'bexio');
    try {
        file_put_contents($path, '{"object":{},"list":[]}');
        expect(Artisan::call('bexio:api', [
            'method' => 'POST', 'path' => '/2.0/contact', '--body' => '@'.$path,
            '--dry-run' => true, '--json' => true,
        ]))->toBe(0);
        expect(Artisan::output())->toContain('"object":{},"list":[]');
    } finally {
        unlink($path);
    }
});

it('checks connectivity only when requested and limits summaries without changing the query', function () {
    $mock = debugMock(array_fill(0, 12, ['id' => 42]));
    expect(Artisan::call('bexio:status', ['--check' => true, '--verbose' => true]))->toBe(0);
    $result = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
    expect($result['omitted'])->toBe(2)
        ->and($result['data'])->toHaveCount(10)
        ->and($result['request']['path'])->toBe('/2.0/company_profile')
        ->and($result['request']['query'])->toBe('')
        ->and(json_encode($result))->not->toContain('cli-test-secret');
    $mock->assertSentCount(1);
});

it('reads JSON from a pipe through the real console input parser', function () {
    $code = <<<'CODE'
require 'vendor/autoload.php';
$app = require 'vendor/orchestra/testbench-core/laravel/bootstrap/app.php';
$app->register(Bexio\BexioServiceProvider::class);
Saloon\Config::preventStrayRequests();
exit($app->make(Illuminate\Contracts\Console\Kernel::class)->handle(
    new Symfony\Component\Console\Input\ArgvInput(),
    new Symfony\Component\Console\Output\ConsoleOutput(),
));
CODE;
    $process = new Symfony\Component\Process\Process([
        PHP_BINARY, '-r', $code, '--', 'bexio:api', 'POST', '/2.0/contact/search',
        '--body=-', '--dry-run', '--json',
    ], dirname(__DIR__, 2));
    $process->setInput('[{"field":"id","criteria":"=","value":"42"}]');
    $process->mustRun();
    $result = json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
    expect($result['request']['body'][0]['value'])->toBe('42');
});
