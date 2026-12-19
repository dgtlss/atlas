<?php

declare(strict_types=1);

namespace Dgtlss\Atlas\Contracts;

use Dgtlss\Atlas\AtlasDocument;
use Dgtlss\Atlas\Support\AtlasContext;

interface DocumentPresenter
{
    public function present(AtlasContext $context): AtlasDocument;
}
