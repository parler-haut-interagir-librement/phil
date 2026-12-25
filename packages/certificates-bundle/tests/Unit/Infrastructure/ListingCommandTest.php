<?php

declare(strict_types=1);

namespace Phil\CertificatesBundle\Tests\Unit\Infrastructure;

use Override;
use Phil\CertificatesBundle\Application\Listing;
use Phil\CertificatesBundle\Infrastructure\Console\ListingCommand;
use Phil\CertificatesBundle\Tests\Unit\Support\Chain;
use Phil\CertificatesBundle\Tests\Unit\Support\InMemoryCertificates;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(ListingCommand::class)]
final class ListingCommandTest extends TestCase
{
    private InMemoryCertificates $certificates;

    private CommandTester $tester;

    #[Override]
    protected function setUp(): void
    {
        $this->certificates = new InMemoryCertificates();
        $this->tester = new CommandTester(new ListingCommand(new Listing($this->certificates)));
    }

    public function testACertificateAndItsRenewalAreTakenOffThenOnePutBack(): void
    {
        [$first, $second] = Chain::of(2, $this->certificates);

        self::assertSame(Command::SUCCESS, $this->tester->execute(['code' => 'aaaa-aaaa-aaa1']));
        self::assertSame("Took the certificate AAAA-AAAA-AAA1 off the list of its course.\nTook the certificate AAAA-AAAA-AAA2 off the list of its course.\n", $this->tester->getDisplay());

        self::assertSame(Command::SUCCESS, $this->tester->execute(['code' => 'aaaa-aaaa-aaa1']));
        self::assertSame("The certificate was not on the list of its course.\n", $this->tester->getDisplay());

        self::assertSame(Command::SUCCESS, $this->tester->execute(['code' => 'aaaa-aaaa-aaa1', '--restore' => true]));
        self::assertSame("The certificate AAAA-AAAA-AAA1 is on the list of its course.\n", $this->tester->getDisplay());
        self::assertSame([true, false], [$first->listed, $second->listed]);
    }

    public function testACodeThatIsUnknownOrUnreadableIsRefusedOnTheErrorOutput(): void
    {
        self::assertSame(Command::FAILURE, $this->tester->execute(['code' => '0000-0000-0000'], ['capture_stderr_separately' => true]));
        self::assertSame("There is no certificate 0000-0000-0000.\n", $this->tester->getErrorOutput());
        self::assertSame('', $this->tester->getDisplay());

        self::assertSame(Command::INVALID, $this->tester->execute(['code' => 'nope', '--restore' => true]));
        self::assertSame("\"nope\" is not a verification code: twelve letters and digits.\n", $this->tester->getDisplay());
    }
}
