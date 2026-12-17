<?php

declare(strict_types=1);

namespace Bexio\Debug;

use Bexio\BexioClient;
use Illuminate\Console\Command;
use InvalidArgumentException;
use JsonException;
use Saloon\Exceptions\Request\RequestException;
use Saloon\Http\Request;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

abstract class DebugCommand extends Command
{
    protected const OUTPUT = '
        {--json : Emit a JSON envelope}
        {--raw : Write the exact response body}
        {--fields= : Comma-separated fields, including nested paths}
        {--meta : Include timing and response metadata}
        {--output= : Save the response body to a file}';

    protected const RESOURCES = 'contacts, items, invoices, orders, quotes, invoice-payments, invoice-reminders';

    abstract protected function runDebug(): int;

    public function handle(): int
    {
        try {
            if ($this->hasOption('raw') && $this->option('raw')
                && ($this->option('json') || $this->option('fields') || $this->option('meta') || $this->option('output'))) {
                throw new InvalidArgumentException('Use --raw alone without formatting or output options.');
            }

            $preview = ($this->hasOption('dry-run') && $this->option('dry-run'))
                || ($this->hasOption('check') && !$this->option('check'));
            if ($preview && ($this->option('raw') || $this->option('output') || $this->option('fields') || $this->option('meta'))) {
                throw new InvalidArgumentException('Response options require a live request.');
            }

            return $this->runDebug();
        } catch (InvalidArgumentException|JsonException $e) {
            return $this->failure($e->getMessage(), 2);
        } catch (Throwable $e) {
            return $this->failure('Client, transport or output failure ('.$e::class.'). Check bexio:status.', 3);
        }
    }

    protected function failure(string $message, int $code): int
    {
        if ($this->option('json')) {
            $this->writeJson(['ok' => false, 'error' => $message]);
        } else {
            $this->getOutput()->getErrorStyle()->writeln($message, OutputInterface::OUTPUT_RAW);
        }

        return $code;
    }

    protected function writeJson(mixed $value, bool $pretty = false): void
    {
        $this->output->writeln(json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES
            | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | ($pretty ? JSON_PRETTY_PRINT : 0)), OutputInterface::OUTPUT_RAW);
    }

    protected function send(Request $request, bool $hydrate = false, array $context = []): int
    {
        $client = app(BexioClient::class);
        $start = hrtime(true);
        try {
            $response = $client->send($request);
        } catch (RequestException $e) {
            $response = $e->getResponse();
        }

        $result = new DebugResponse($response, (hrtime(true) - $start) / 1e6);
        $exit = $response->successful() ? 0 : 1;

        if ($this->option('raw')) {
            $this->output->write($response->body(), false, OutputInterface::OUTPUT_RAW);
            return $exit;
        }

        if (($path = $this->option('output')) !== null) {
            if (@file_put_contents($path, $response->body()) === false) {
                return $this->failure('Cannot write output file.', 3);
            }
            $context['file'] = $path;
        }

        $verbose = $this->output->isVerbose();
        $envelope = $result->format($hydrate, $this->option('fields'), !$this->option('json'),
            $this->option('meta') || $verbose, $verbose, $context);
        $this->writeJson($envelope, !$this->option('json'));

        return isset($envelope['hydration_error']) ? 3 : $exit;
    }
}
