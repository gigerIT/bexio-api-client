<?php

declare(strict_types=1);

namespace Bexio\Debug;

use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'bexio:get')]
final class GetCommand extends DebugCommand
{
    protected $signature = 'bexio:get {resource : '.self::RESOURCES.'} {id} {--invoice= : Parent invoice ID}'.self::OUTPUT;
    protected $description = 'Retrieve one Bexio resource';
    protected $help = 'php artisan bexio:get invoices 123 --fields=id,total --json';

    protected function runDebug(): int
    {
        return $this->send(ResourceRequests::make($this->argument('resource'), $this->options(), $this->argument('id')), true);
    }
}
