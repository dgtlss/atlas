<?php

declare(strict_types=1);

namespace Dgtlss\Atlas\Contracts;

use Dgtlss\Atlas\AtlasDocument;

interface Renderer
{
    public function render(AtlasDocument $document): string;
}
