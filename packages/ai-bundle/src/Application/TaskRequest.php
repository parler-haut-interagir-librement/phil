<?php

declare(strict_types=1);

namespace Phil\AiBundle\Application;

use Phil\AiBundle\Domain\Exception\InvalidAiValue;
use Phil\AiBundle\Domain\ValueObject\Subject;
use Phil\AiBundle\Domain\ValueObject\TaskKind;

/**
 * One task to run: its kind, the subject it is charged to, the locale of its prompts, the values of their
 * placeholders, and the person it runs for, whose own key it may use.
 */
final readonly class TaskRequest
{
    public const int MAX_PARAMETERS = 100;

    /** The most the names and values of the parameters weigh together, in bytes. */
    public const int MAX_PARAMETER_BYTES = 1024 * 1024;

    public TaskKind $kind;

    public Subject $subject;

    /**
     * @param array<string, string> $parameters the placeholders of the prompts, by name
     * @param string|null           $owner      the person the task runs for, as `phil/user-secrets-bundle` names them;
     *                                          null for a task of the application itself
     *
     * @throws InvalidAiValue when a value is out of shape, or the parameters are too many or too large
     */
    public function __construct(
        string $kind,
        string $subject,
        public string $locale,
        public array $parameters = [],
        public ?string $owner = null,
    ) {
        $this->kind = TaskKind::fromString($kind);
        $this->subject = Subject::fromString($subject);

        if (\count($parameters) > self::MAX_PARAMETERS) {
            throw InvalidAiValue::because(\sprintf('A task takes %d parameters at most; got %d.', self::MAX_PARAMETERS, \count($parameters)));
        }

        $bytes = \strlen(implode('', array_keys($parameters))) + \strlen(implode('', $parameters));

        if ($bytes > self::MAX_PARAMETER_BYTES) {
            throw InvalidAiValue::because(\sprintf('The parameters of a task hold %d bytes at most, names included; got %d.', self::MAX_PARAMETER_BYTES, $bytes));
        }
    }
}
