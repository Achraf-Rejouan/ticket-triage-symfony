<?php

declare(strict_types=1);

namespace App\Application\Classification;

/**
 * The provider may answer differently on a retry: timeout, 429, 5xx.
 * Deliberately not RecoverableExceptionInterface, which would bypass the
 * configured max_retries and retry forever.
 */
final class TransientLlmError extends \RuntimeException
{
}
