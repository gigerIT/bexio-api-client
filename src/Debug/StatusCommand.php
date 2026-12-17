<?php

declare(strict_types=1);

namespace Bexio\Debug;

use Bexio\BexioClient;
use Bexio\Resources\Other\CompanyProfile\Requests\GetCompanyProfilesRequest;
use Composer\InstalledVersions;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'bexio:status')]
final class StatusCommand extends DebugCommand
{
    protected $signature = 'bexio:status {--check : Request company profiles}'.self::OUTPUT;
    protected $description = 'Inspect Bexio configuration and connectivity';
    protected $help = 'php artisan bexio:status --check --json';

    protected function runDebug(): int
    {
        $client = app(BexioClient::class);
        $info = [
            'version' => InstalledVersions::getPrettyVersion('gigerit/bexio-api-client'),
            'environment' => app()->environment(),
            'client' => $client::class,
            'base_url' => $client->resolveBaseUrl(),
            'authenticator_configured' => $client->getAuthenticator() !== null,
        ];

        if ($this->option('check')) {
            return $this->send(new GetCompanyProfilesRequest(), context: ['client_info' => $info]);
        }

        $this->writeJson(['ok' => true, 'data' => $info], !$this->option('json'));
        return 0;
    }
}
