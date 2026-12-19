<?php

declare(strict_types=1);

namespace Dgtlss\Atlas\Contracts;

interface PageProvider
{
    /** @return iterable<array{route:string, params:array, locale?:string, title?:string, published?:bool, full?:bool}> */
    public function pages(): iterable;
}
