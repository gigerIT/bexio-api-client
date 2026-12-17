<?php

declare(strict_types=1);

namespace Bexio\Debug;

use Saloon\Enums\Method;
use Saloon\Http\Request;

class ApiRequest extends Request
{
    public function __construct(Method $method, private string $path)
    {
        $this->method = $method;
    }

    public function resolveEndpoint(): string
    {
        return $this->path;
    }
}
