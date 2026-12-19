<?php

declare(strict_types=1);

namespace Nowo\HttpLogBundle\Tests\Support;

use Nowo\HttpLogBundle\Privacy\HttpLogPersonalDataEraserInterface;

/** A host eraser written before 1.30: no actor port. */
final class NoActorPersonalDataEraser implements HttpLogPersonalDataEraserInterface
{
    public function countByUserIdentifier(string $userIdentifier): int
    {
        return 0;
    }

    public function deleteByUserIdentifier(string $userIdentifier): int
    {
        return 0;
    }

    public function countByClientIp(string $clientIp): int
    {
        return 0;
    }

    public function deleteByClientIp(string $clientIp): int
    {
        return 0;
    }
}
