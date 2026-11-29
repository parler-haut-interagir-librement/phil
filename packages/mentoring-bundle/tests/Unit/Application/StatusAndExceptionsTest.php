<?php

declare(strict_types=1);

namespace Phil\MentoringBundle\Tests\Unit\Application;

use Phil\MentoringBundle\Application\Exception\MentoringRefused;
use Phil\MentoringBundle\Application\Exception\NotFound;
use Phil\MentoringBundle\Domain\Status\RefusalReason;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(MentoringRefused::class)]
#[CoversClass(NotFound::class)]
#[CoversClass(RefusalReason::class)]
final class StatusAndExceptionsTest extends TestCase
{
    public function testEachRefusalCarriesItsReasonAndMessage(): void
    {
        $messages = [];

        foreach (RefusalReason::cases() as $reason) {
            $refused = new MentoringRefused($reason);
            self::assertSame($reason, $refused->reason);
            self::assertSame($reason->message(), $refused->getMessage());
            $messages[$reason->value] = $reason->message();
        }

        self::assertSame([
            'not_a_participant' => 'Only the mentor or the mentee does this.',
            'no_mentor_profile' => 'The mentor has no mentor profile in this program.',
            'no_mentee_profile' => 'The mentee has no mentee profile in this program.',
            'mentor_closed' => 'The mentor takes no new mentorship.',
            'mentor_full' => 'The mentor holds as many mentorships as they take.',
            'mentee_taken' => 'The mentee already has a mentorship in this program.',
        ], $messages);
    }

    public function testNotFoundQuotesAShortenedIdentifier(): void
    {
        $long = str_repeat('é', 70);
        $quoted = str_repeat('é', 64);
        $digits = implode('', array_map(static fn (int $n): string => (string) ($n % 10), range(0, 69)));
        $shortened = substr($digits, 0, 64);

        self::assertSame('No program "'.$quoted.'".', NotFound::program($long)->getMessage());
        self::assertSame('No profile "p".', NotFound::profile('p')->getMessage());
        self::assertSame('No mentorship "'.$quoted.'".', NotFound::mentorship($long)->getMessage());
        self::assertSame('No program "'.$shortened.'".', NotFound::program($digits)->getMessage());
        self::assertSame('No profile "'.$quoted.'".', NotFound::profile($long)->getMessage());
        self::assertSame('No profile "'.$shortened.'".', NotFound::profile($digits)->getMessage());
        self::assertSame('No mentorship "'.$shortened.'".', NotFound::mentorship($digits)->getMessage());
        self::assertSame('No profile "'.str_repeat('é', 64).'".', NotFound::profile(str_repeat('é', 64))->getMessage());
    }
}
