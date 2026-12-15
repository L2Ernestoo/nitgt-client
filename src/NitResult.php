<?php

namespace Lc\Nit;

final readonly class NitResult
{
    public function __construct(
        public string $nit,
        public string $name,
        public ?string $verifiedAt,
    ) {}
}
