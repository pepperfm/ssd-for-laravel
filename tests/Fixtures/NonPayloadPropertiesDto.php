<?php

declare(strict_types=1);

namespace Pepperfm\Ssd\Tests\Fixtures;

use Pepperfm\Ssd\Attributes\MapName;

class NonPayloadPropertiesDto extends ContractChildDto
{
    public static string $version = 'internal';

    #[MapName('internalName')]
    public string $displayName;

    public readonly string $readOnlyValue;

    public string $uninitializedValue;

    protected string $internalName = 'internal';

    private string $secret = 'internal';
}
