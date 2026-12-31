<?php

declare(strict_types=1);

namespace Phil\EmailPreview\Tests\Unit;

use Phil\EmailPreview\Sending;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Sending::class)]
final class SendingTest extends TestCase
{
    public function testASendingIsNotInBulkByDefault(): void
    {
        $sending = new Sending();

        self::assertFalse($sending->bulk);
        self::assertSame([], $sending->headers);
        self::assertSame([], $sending->recipientTokens);
        self::assertNull($sending->header('List-Unsubscribe'));
    }

    public function testHeadersAreFoundWhateverTheCaseOfTheirName(): void
    {
        $sending = Sending::bulk(['List-Unsubscribe' => '<https://a.test/>'], ['ana@a.test', '', '42']);

        self::assertTrue($sending->bulk);
        self::assertSame(['list-unsubscribe' => '<https://a.test/>'], $sending->headers);
        self::assertSame('<https://a.test/>', $sending->header('LIST-UNSUBSCRIBE'));
        self::assertSame(['ana@a.test', '42'], $sending->recipientTokens);
    }

    public function testTheValuesOfTheRecipientAreFoundHoweverTheyAreEncoded(): void
    {
        $sending = new Sending(recipientTokens: ['Ana+Club@a.test', 'user 42', "50% \xC3\xA9t\xC3\xA9"]);

        foreach (['ana+club@A.test', 'a%4Ea+club@a.test', 'ana%2bclub%40a.test', '%61na%2Bclub@a%2Etest', 'user 42', 'user+42', 'user%2042', '50%25%20%c3%a9t%C3%A9'] as $written) {
            self::assertTrue($sending->carriesRecipient('/i/'.$written.'.png'), $written);
            self::assertSame('/i/[recipient].png', $sending->redact('/i/'.$written.'.png'));
        }

        self::assertFalse($sending->carriesRecipient('/i/ana.png'));
        self::assertSame('/i/ana.png', $sending->redact('/i/ana.png'));
        self::assertFalse(new Sending()->carriesRecipient('/i/ana.png'));
        self::assertSame('/i/ana.png', new Sending()->redact('/i/ana.png'));
    }

    public function testTheLongestValueIsReplacedFirstAndOnce(): void
    {
        self::assertSame('[recipient] and [recipient]', new Sending(recipientTokens: ['ana', 'recipient', 'ana@a.test'])->redact('ana@a.test and Ana'));
    }

    public function testAThousandRecipientsAreReplaced(): void
    {
        $tokens = array_map(static fn (int $number): string => 'person'.$number.'@a.test', range(1, 1000));

        self::assertSame('[recipient], [recipient]', new Sending(recipientTokens: $tokens)->redact('person1@a.test, person1000%40a.test'));
    }
}
