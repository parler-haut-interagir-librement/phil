<?php

declare(strict_types=1);

namespace Phil\CommerceStripeBundle\Tests\Fixture;

use Psr\Log\AbstractLogger;
use Stringable;

/**
 * A logger that keeps what it is told: the message as written, its context, and the message with its placeholders
 * replaced.
 */
final class RecordingLogger extends AbstractLogger
{
    /** @var list<array{level: mixed, template: string, context: array<array-key, mixed>, message: string}> */
    public array $records = [];

    /**
     * @param array<array-key, mixed> $context
     */
    public function log(mixed $level, string|Stringable $message, array $context = []): void
    {
        $replace = [];

        foreach ($context as $key => $value) {
            $replace['{'.$key.'}'] = \is_scalar($value) ? (string) $value : '';
        }

        $this->records[] = ['level' => $level, 'template' => (string) $message, 'context' => $context, 'message' => strtr((string) $message, $replace)];
    }
}
