<?php

declare(strict_types=1);

namespace Phil\MentoringBundle\Tests\Unit\Domain;

use DateTimeImmutable;
use Phil\MentoringBundle\Domain\Exception\InvalidMentoring;
use Phil\MentoringBundle\Domain\Model\Participant;
use Phil\MentoringBundle\Domain\Model\Program;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

#[CoversClass(Program::class)]
#[CoversClass(Participant::class)]
#[CoversClass(InvalidMentoring::class)]
final class ProgramAndParticipantTest extends TestCase
{
    public function testAProgramKeepsItsTrimmedTitleAndItsMoment(): void
    {
        $now = new DateTimeImmutable('2026-11-01 12:00 UTC');
        $program = Program::create('  Women in tech  ', $now);

        self::assertTrue(Uuid::isValid($program->id));
        self::assertSame('Women in tech', $program->title());
        self::assertSame($now, $program->createdAt());

        $program->rename(' Cohort 2027 ');
        self::assertSame('Cohort 2027', $program->title());
    }

    public function testATitleHasOneToTwoHundredCharacters(): void
    {
        $now = new DateTimeImmutable();
        self::assertSame(200, mb_strlen(Program::create(str_repeat('é', 200), $now)->title()));

        foreach (['   ', str_repeat('é', 201)] as $title) {
            try {
                Program::create($title, $now);
                self::fail('A title out of bounds is refused.');
            } catch (InvalidMentoring $invalid) {
                self::assertSame('A program title has 1 to 200 characters.', $invalid->getMessage());
            }
        }

        $program = Program::create('A', $now);
        $this->expectException(InvalidMentoring::class);
        $program->rename('');
    }

    public function testAParticipantIsAnIdentifierOfUpTo255Bytes(): void
    {
        self::assertSame('account-1', Participant::checked('account-1'));
        self::assertSame(str_repeat('a', 255), Participant::checked(str_repeat('a', 255)));
        self::assertSame('@handle', Participant::checked('@handle'));
        self::assertSame('a@localhost', Participant::checked('a@localhost'));
    }

    #[DataProvider('refusedParticipants')]
    public function testAParticipantIsRefused(string $participant, string $message): void
    {
        $this->expectExceptionObject(InvalidMentoring::because($message));
        Participant::checked($participant);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function refusedParticipants(): iterable
    {
        yield 'empty' => ['', 'A participant is an identifier of 1 to 255 bytes.'];
        yield 'too long' => [str_repeat('a', 256), 'A participant is an identifier of 1 to 255 bytes.'];
        yield 'too long in bytes' => [str_repeat('é', 128), 'A participant is an identifier of 1 to 255 bytes.'];
        yield 'an e-mail address' => ['ada@example.org', 'A participant is a stable identifier, never an e-mail address.'];
        yield 'an e-mail address with subdomains' => ['ada@mail.example.org', 'A participant is a stable identifier, never an e-mail address.'];
    }
}
