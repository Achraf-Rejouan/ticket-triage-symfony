<?php

declare(strict_types=1);

namespace App\Infrastructure\Messenger;

use App\Application\Message\ClassifyTicket;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Middleware\MiddlewareInterface;
use Symfony\Component\Messenger\Middleware\StackInterface;
use Symfony\Component\Messenger\Stamp\HandlerArgumentsStamp;
use Symfony\Component\Messenger\Stamp\RedeliveryStamp;

/**
 * Passes the number of previous deliveries to the handler. The RedeliveryStamp
 * is added by Messenger when it sends a failed message back to the transport.
 */
final class RetryCountMiddleware implements MiddlewareInterface
{
    public function handle(Envelope $envelope, StackInterface $stack): Envelope
    {
        if ($envelope->getMessage() instanceof ClassifyTicket) {
            $envelope = $envelope->with(new HandlerArgumentsStamp([
                RedeliveryStamp::getRetryCountFromEnvelope($envelope),
            ]));
        }

        return $stack->next()->handle($envelope, $stack);
    }
}
