<?php

declare(strict_types=1);

namespace App\Application\Classification;

use App\Domain\ValueObject\TicketContent;

/**
 * Port for the external LLM. The adapter owns the HTTP protocol and returns
 * the raw text; validating that text is the pipeline's job.
 */
interface LlmClient
{
    /**
     * @param string|null $validationError the error of the previous answer, for a re-prompt
     *
     * @throws TransientLlmError when the provider may succeed on a retry
     * @throws PermanentLlmError when retrying cannot help (configuration, bad request)
     */
    public function classify(TicketContent $content, ?string $validationError = null): RawLlmOutput;
}
