<?php

declare(strict_types=1);

namespace App\Application\Classification;

final readonly class Prompt
{
    public function __construct(
        public string $system,
        public string $user,
    ) {
    }
}
