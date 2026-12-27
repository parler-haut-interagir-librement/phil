<?php

declare(strict_types=1);

namespace Phil\LivePreviewBundle\Application;

/**
 * One result of a check, as the panel lists it.
 */
final readonly class CheckResult
{
    /**
     * @param string  $message what was found, translated
     * @param ?string $detail  where, such as the opening tag of the element; shown as code
     * @param ?string $field   the full name of the form's field to correct, which the panel then links to
     */
    public function __construct(
        public CheckLevel $level,
        public string $message,
        public ?string $detail = null,
        public ?string $field = null,
    ) {
    }

    /**
     * @return array{level: string, message: string, detail: ?string, field: ?string}
     */
    public function toArray(): array
    {
        return ['level' => $this->level->value, 'message' => $this->message, 'detail' => $this->detail, 'field' => $this->field];
    }
}
