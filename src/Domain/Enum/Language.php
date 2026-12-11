<?php

declare(strict_types=1);

namespace App\Domain\Enum;

enum Language: string
{
    case French = 'fr';
    case English = 'en';
    case Arabic = 'ar';
}
