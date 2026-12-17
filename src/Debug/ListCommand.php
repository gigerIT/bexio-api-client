<?php

declare(strict_types=1);

namespace Bexio\Debug;

use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'bexio:list')]
final class ListCommand extends DebugCommand
{
    protected $signature = 'bexio:list {resource : '.self::RESOURCES.'}
        {--invoice= : Parent invoice ID}
        {--where=* : field=value or field:operator:value}
        {--status= : Sales document status name}
        {--order-by= : API sort order, e.g. id_desc}
        {--limit= : Page size, default 10 where supported}
        {--offset= : Starting offset}'.self::OUTPUT;
    protected $description = 'List or search Bexio resources';
    protected $help = 'php artisan bexio:list invoices --status=paid --limit=5
php artisan bexio:list contacts --where=name_1:like:Example';

    protected function runDebug(): int
    {
        return $this->send(ResourceRequests::make($this->argument('resource'), $this->options()), true);
    }
}
