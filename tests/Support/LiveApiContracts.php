<?php

namespace Tests\Support;

use Bexio\Resources\Resource;
use LogicException;

class LiveApiContracts
{
    public static function assertUnsupportedShowOperation(
        Resource $resource,
        Resource $persistedResource,
        string $message,
    ): void {
        expect(fn () => $resource->find(1))
            ->toThrow(LogicException::class, $message);

        expect(fn () => $persistedResource->refresh())
            ->toThrow(LogicException::class, $message);
    }
}
