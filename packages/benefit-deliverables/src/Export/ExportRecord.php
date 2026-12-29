<?php

declare(strict_types=1);

namespace Phil\BenefitDeliverables\Export;

use DateTimeImmutable;
use Phil\BenefitDeliverables\Exception\InvalidDeliverable;
use Phil\BenefitDeliverables\Period;

/**
 * The trace of one shipping export: who asked for it and when, which period and benefit, where it stands, how many rows
 * it holds, how many members were left out for want of an address and how many rows have an incomplete one, until when its file is kept, and when the file was
 * erased.
 */
final readonly class ExportRecord
{
    /** An identifier: a lower-case UUID, or the 32 lower-case hexadecimal digits of an export made before 0.1.1. */
    public const string ID = '(?:[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}|[0-9a-f]{32})';

    /**
     * @param string $id                  a lower-case UUID, or 32 lower-case hexadecimal digits
     * @param string $requestedBy         the identifier of the person on the team who asked for it
     * @param int    $incompleteAddresses the rows whose address lacks a field its country needs, or a name, or has a
     *                                    postal code that is not its country's
     */
    public function __construct(
        public string $id,
        public Period $period,
        public string $benefit,
        public string $requestedBy,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $expiresAt,
        public int $rows,
        public int $withoutAddress,
        public ?DateTimeImmutable $fileErasedAt = null,
        public ExportStatus $status = ExportStatus::Written,
        public int $incompleteAddresses = 0,
    ) {
        if (!self::isId($id)) {
            throw InvalidDeliverable::because('An export is identified by a lower-case UUID, or 32 lower-case hexadecimal digits.');
        }

        if ('' === trim($requestedBy) || \strlen($requestedBy) > 255) {
            throw InvalidDeliverable::because('Who asked for an export is named by 1 to 255 characters.');
        }

        if ($rows < 0 || $withoutAddress < 0 || $incompleteAddresses < 0) {
            throw InvalidDeliverable::because('An export counts zero rows or more.');
        }

        if ($expiresAt <= $createdAt) {
            throw InvalidDeliverable::because('An export expires after it was made.');
        }

        if (ExportStatus::Written !== $status && (0 !== $rows || 0 !== $withoutAddress || 0 !== $incompleteAddresses)) {
            throw InvalidDeliverable::because('Only a written export counts its rows.');
        }

        if (ExportStatus::Refused === $status && !$fileErasedAt instanceof DateTimeImmutable) {
            throw InvalidDeliverable::because('A refused export has its file erased.');
        }
    }

    public static function isId(string $id): bool
    {
        return 1 === preg_match('/^'.self::ID.'$/D', $id);
    }

    public function isAvailable(DateTimeImmutable $at): bool
    {
        return ExportStatus::Written === $this->status && !$this->fileErasedAt instanceof DateTimeImmutable && $at < $this->expiresAt;
    }

    public function withFileErasedAt(DateTimeImmutable $at): self
    {
        if ($this->fileErasedAt instanceof DateTimeImmutable) {
            return $this;
        }

        return new self($this->id, $this->period, $this->benefit, $this->requestedBy, $this->createdAt, $this->expiresAt, $this->rows, $this->withoutAddress, $at, $this->status, $this->incompleteAddresses);
    }

    /**
     * The reservation of an export stopped while its file was written, its file noted erased at `$at`.
     */
    public function refused(DateTimeImmutable $at): self
    {
        return new self($this->id, $this->period, $this->benefit, $this->requestedBy, $this->createdAt, $this->expiresAt, 0, 0, $this->fileErasedAt ?? $at, ExportStatus::Refused);
    }
}
