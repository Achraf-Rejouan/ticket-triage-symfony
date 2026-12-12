<?php

declare(strict_types=1);

namespace App\Application\Classification;

/**
 * Retrying cannot help: missing configuration, a bad API key, an unknown model
 * or a 4xx that is not a rate limit. The pipeline goes straight to rules.
 */
final class PermanentLlmError extends \RuntimeException
{
}
