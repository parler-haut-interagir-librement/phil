<?php

declare(strict_types=1);

namespace Phil\Credits;

use Phil\Credits\Exception\InvalidCredits;
use Phil\Credits\Internal\RightsLine;
use Phil\Credits\Internal\Text;

/**
 * Under what terms a work may be reused, apart from how it is credited: the state of these terms, the holder and the
 * year, the licence, and conditions in words.
 */
final readonly class Rights
{
    public const int HOLDER = 300;

    public ?string $holder;

    /**
     * @throws InvalidCredits
     */
    private function __construct(
        public RightsStatus $status,
        ?string $holder,
        public ?int $year,
        public ?License $license = null,
        public ?LocalizedText $conditions = null,
    ) {
        if (null !== $year && ($year < 1 || $year > 9999)) {
            throw InvalidCredits::because('the year of the rights is not from 1 to 9999');
        }

        $this->holder = null === $holder ? null : Text::line($holder, 'rights holder', self::HOLDER);
    }

    /**
     * Rights nobody has checked, with what is already known of them.
     *
     * @throws InvalidCredits
     */
    public static function toConfirm(?string $holder = null, ?int $year = null, ?LocalizedText $conditions = null): self
    {
        return new self(RightsStatus::ToConfirm, $holder, $year, null, $conditions);
    }

    /**
     * @throws InvalidCredits
     */
    public static function reserved(string $holder, ?int $year = null, ?LocalizedText $conditions = null): self
    {
        return new self(RightsStatus::Reserved, $holder, $year, null, $conditions);
    }

    /**
     * @throws InvalidCredits
     */
    public static function licensed(License $license, ?string $holder = null, ?int $year = null, ?LocalizedText $conditions = null): self
    {
        return new self(RightsStatus::Licensed, $holder, $year, $license, $conditions);
    }

    /**
     * @throws InvalidCredits
     */
    public static function permission(?string $holder = null, ?int $year = null, ?LocalizedText $conditions = null): self
    {
        return new self(RightsStatus::Permission, $holder, $year, null, $conditions);
    }

    /**
     * @param License|null $dedication the text that puts the work in the public domain, such as `License::cc0()`
     */
    public static function publicDomain(?License $dedication = null, ?LocalizedText $conditions = null): self
    {
        return new self(RightsStatus::PublicDomain, null, null, $dedication, $conditions);
    }

    public function isToConfirm(): bool
    {
        return RightsStatus::ToConfirm === $this->status;
    }

    /**
     * « © 2027 Ann Writer », or `null` without a holder.
     */
    public function notice(): ?string
    {
        return null === $this->holder ? null : '© '.(null === $this->year ? '' : $this->year.' ').$this->holder;
    }

    /**
     * The rights in words, for `dc:rights` or a page of plain text.
     */
    public function text(Terms $terms): string
    {
        return implode(' ', array_column(RightsLine::segments($this, $terms), 'text'));
    }
}
