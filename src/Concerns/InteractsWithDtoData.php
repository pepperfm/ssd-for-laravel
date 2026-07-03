<?php

declare(strict_types=1);

namespace Pepperfm\Ssd\Concerns;

trait InteractsWithDtoData
{
    use BuildsDtoMetadata;
    use CastsDtoAttributes;
    use NormalizesDtoValues;
    use ResolvesDtoPropertyNames;
}
