<?php

declare(strict_types=1);

namespace Phil\VerificationMarks\Tests\Unit;

use DateTimeImmutable;
use Phil\VerificationMarks\Kind;
use Phil\VerificationMarks\Mark;
use Phil\VerificationMarks\NamedVerifiers;
use Phil\VerificationMarks\SubjectRef;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Mark::class)]
#[CoversClass(NamedVerifiers::class)]
final class MarkTest extends TestCase
{
    public function testAMarkStandsUntilItIsRevoked(): void
    {
        $mark = $this->mark();
        $revoked = $mark->revoked(new DateTimeImmutable('2026-12-03 10:00:00+00:00'), 'mod', 'Wrong person.');

        self::assertTrue($mark->isStanding());
        self::assertFalse($revoked->isStanding());
        self::assertSame([
            'id' => '01JEXAMPKE0000000000000000',
            'subject' => 'author:ana',
            'kind' => 'granted',
            'claim' => 'Author of the book',
            'issuer' => 'verifier',
            'issued_at' => '2026-12-01T10:00:00+00:00',
            'checked_at' => '2026-12-02T10:00:00+00:00',
            'proof' => 'proof',
            'revoked_at' => '2026-12-03T10:00:00+00:00',
            'revoked_by' => 'mod',
            'revocation_reason' => 'Wrong person.',
        ], $revoked->toArray());
        self::assertNull($mark->toArray()['revoked_at']);
    }

    public function testACheckKeepsTheMarkAndChangesItsCheckAndProof(): void
    {
        $checked = $this->mark()->checked(new DateTimeImmutable('2026-12-05 10:00:00+00:00'), 'other');

        self::assertSame('2026-12-05T10:00:00+00:00', $checked->toArray()['checked_at']);
        self::assertSame('other', $checked->proof);
        self::assertSame('2026-12-01T10:00:00+00:00', $checked->toArray()['issued_at']);
        self::assertSame('verifier', $checked->issuer);
        self::assertTrue($checked->isStanding());
    }

    public function testAForgottenMemberLeavesTheMark(): void
    {
        $revoked = $this->mark()->revoked(new DateTimeImmutable('2026-12-03 10:00:00+00:00'), 'verifier', 'Mistake.');

        $issuerGone = $revoked->withoutMember('verifier');
        self::assertNull($issuerGone->issuer);
        self::assertNull($issuerGone->revokedBy);
        self::assertSame('Mistake.', $issuerGone->revocationReason);
        self::assertSame($revoked->toArray(), [...$issuerGone->toArray(), 'issuer' => 'verifier', 'revoked_by' => 'verifier']);

        $other = $revoked->withoutMember('someone');
        self::assertSame($revoked->toArray(), $other->toArray());
    }

    public function testNamedVerifiersGrantAndSpokespeopleRecognize(): void
    {
        $policy = new NamedVerifiers(['ver'], ['organization:city' => ['press']]);
        $city = new SubjectRef('organization', 'city');

        self::assertTrue($policy->mayGrant('ver', $city));
        self::assertFalse($policy->mayGrant('press', $city));
        self::assertTrue($policy->mayRecognize('press', $city));
        self::assertFalse($policy->mayRecognize('ver', $city));
        self::assertFalse($policy->mayRecognize('press', new SubjectRef('organization', 'town')));
        self::assertFalse(new NamedVerifiers()->mayGrant('ver', $city));
        self::assertFalse(new NamedVerifiers()->mayRecognize('press', $city));
    }

    private function mark(): Mark
    {
        return new Mark(
            '01JEXAMPKE0000000000000000',
            new SubjectRef('author', 'ana'),
            Kind::Granted,
            'Author of the book',
            'verifier',
            new DateTimeImmutable('2026-12-01 10:00:00+00:00'),
            new DateTimeImmutable('2026-12-02 10:00:00+00:00'),
            'proof',
        );
    }
}
