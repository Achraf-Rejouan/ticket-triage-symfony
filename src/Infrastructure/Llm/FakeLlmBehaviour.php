<?php

declare(strict_types=1);

namespace App\Infrastructure\Llm;

enum FakeLlmBehaviour: string
{
    case Valid = 'valid';
    case FencedValid = 'fenced_valid';
    case InvalidJson = 'invalid_json';
    case OutOfSchema = 'out_of_schema';
    case Timeout = 'timeout';
    case RateLimited = 'rate_limited';
    case ServerError = 'server_error';
}
