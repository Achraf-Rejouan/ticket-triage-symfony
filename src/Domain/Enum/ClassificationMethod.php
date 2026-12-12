<?php

declare(strict_types=1);

namespace App\Domain\Enum;

enum ClassificationMethod: string
{
    case Llm = 'llm';
    case Rules = 'rules';
}
