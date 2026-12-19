<?php

declare(strict_types=1);

namespace Dgtlss\Atlas\Contracts;

use Dgtlss\Atlas\Support\AtlasContext;

interface CacheRevision
{
    /** Return null to skip caching this request. */
    public function revision(AtlasContext $context): ?string;
}
