<?php

declare(strict_types=1);

namespace Phil\WebmentionBundle\Tests\Unit\Infrastructure;

use Phil\WebmentionBundle\Application\TrustedSources;
use Phil\WebmentionBundle\Application\Verifier;
use Phil\WebmentionBundle\Infrastructure\Console\VerifyCommand;
use Phil\WebmentionBundle\Infrastructure\Memory\InMemoryMentionStore;
use Phil\WebmentionBundle\Tests\Fixtures\Web;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpClient\Response\MockResponse;

#[CoversClass(VerifyCommand::class)]
final class VerifyCommandTest extends TestCase
{
    private function tester(InMemoryMentionStore $store): CommandTester
    {
        $client = Web::client(static fn (string $method, string $url): MockResponse => str_ends_with($url, '/gone') ? Web::html('', 410) : Web::html('<a href="https://example.com/post">x</a>'));
        $command = new Command('phil:webmention:verify');
        $command->setCode(new VerifyCommand(new Verifier($store, $client, new TrustedSources(['friend.example']), new MockClock(Web::at()))));

        return new CommandTester($command);
    }

    public function testTheMentionsDueAreVerifiedAndCounted(): void
    {
        $store = new InMemoryMentionStore();
        $store->save(Web::mention('https://source.example/1', id: str_repeat('a', 32), time: '2026-12-05 10:01:00'));
        $store->save(Web::mention('https://friend.example/1', id: str_repeat('b', 32), time: '2026-12-05 10:02:00'));
        $store->save(Web::mention('https://source.example/gone', id: str_repeat('c', 32), time: '2026-12-05 10:03:00'));
        $store->save(Web::mention('https://source.example/2', id: str_repeat('d', 32), time: '2026-12-05 10:04:00'));
        $store->save(Web::mention('https://source.example/3', id: str_repeat('e', 32), time: '2026-12-05 10:05:00'));

        $tester = $this->tester($store);

        self::assertSame(Command::SUCCESS, $tester->execute(['--limit' => '4']));
        self::assertStringContainsString('4 mentions verified, approved: 1, gone: 1, held: 2.', $this->flat($tester->getDisplay()));
        self::assertSame(1, $store->countDue());

        self::assertSame(Command::SUCCESS, $tester->execute(['--limit' => '1']));
        self::assertStringContainsString('1 mentions verified, held: 1.', $this->flat($tester->getDisplay()));
        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertStringContainsString('0 mentions verified.', $this->flat($tester->getDisplay()));
    }

    public function testFiftyMentionsAreVerifiedByDefault(): void
    {
        $store = new InMemoryMentionStore();

        for ($i = 0; $i < 51; ++$i) {
            $store->save(Web::mention('https://source.example/'.$i, id: str_pad(dechex($i), 32, '0', \STR_PAD_LEFT)));
        }

        $tester = $this->tester($store);

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertStringContainsString('50 mentions verified, held: 50.', $this->flat($tester->getDisplay()));
        self::assertSame(1, $store->countDue());
    }

    private function flat(string $text): string
    {
        return trim((string) preg_replace('/\s+/', ' ', $text));
    }

    public function testTheLimitIsPositive(): void
    {
        $store = new InMemoryMentionStore();
        $store->save(Web::mention());

        $tester = $this->tester($store);

        self::assertSame(Command::INVALID, $tester->execute(['--limit' => '0']));
        self::assertStringContainsString('The limit is a positive number.', $tester->getDisplay());
        self::assertSame(1, $store->countDue());
    }
}
