<?php

declare(strict_types=1);

namespace Phil\SecretSanta\Exception;

use RuntimeException;

/**
 * No draw, or no repair of a draw, satisfies the rules: a participant whom every rule keeps from giving or from
 * receiving, rules that leave no complete draw, a single loop required and not found, a withdrawal or a late arrival
 * that no small change absorbs.
 *
 * `participant` names the person the organizer should look at, when there is one.
 */
final class NoValidDraw extends RuntimeException implements SecretSantaException
{
    public function __construct(
        string $message,
        public readonly ?string $participant = null,
    ) {
        parent::__construct($message);
    }

    public static function nobodyToGiveTo(string $participant): self
    {
        return new self('The rules leave no receiver for one participant.', $participant);
    }

    public static function nobodyToReceiveFrom(string $participant): self
    {
        return new self('The rules leave no giver for one participant.', $participant);
    }

    public static function noDraw(): self
    {
        return new self('No draw gives every participant one gift under these rules.');
    }

    public static function searchExhausted(): self
    {
        return new self('No single loop was found under these rules: loosen them, or allow several loops.');
    }

    public static function noRepair(string $participant): self
    {
        return new self('No small change of the draw absorbs this participant; draw again.', $participant);
    }
}
