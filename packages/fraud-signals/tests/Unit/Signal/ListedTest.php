<?php

declare(strict_types=1);

namespace Phil\FraudSignals\Tests\Unit\Signal;

use Phil\FraudSignals\DomainList;
use Phil\FraudSignals\Exception\InvalidConfiguration;
use Phil\FraudSignals\Finding;
use Phil\FraudSignals\IpRangeList;
use Phil\FraudSignals\Signal\ListedEmailDomain;
use Phil\FraudSignals\Signal\ListedIp;
use Phil\FraudSignals\Submission;
use Phil\FraudSignals\Weight;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ListedIp::class)]
#[CoversClass(ListedEmailDomain::class)]
#[CoversClass(Finding::class)]
#[CoversClass(Weight::class)]
final class ListedTest extends TestCase
{
    public function testAListedIp(): void
    {
        $signal = new ListedIp('tor', IpRangeList::fromText('198.51.100.7'), 10);

        self::assertSame('ip.tor', $signal->name());
        self::assertNull($signal->inspect(Submission::signUp(ip: '198.51.100.8')));
        self::assertNull($signal->inspect(Submission::signUp()));

        $finding = $signal->inspect(Submission::signUp(ip: '198.51.100.7'));

        self::assertNotNull($finding);
        self::assertSame('ip.tor', $finding->signal);
        self::assertSame('ip.listed', $finding->reason);
        self::assertSame('The IP address is on the list tor.', $finding->message);
        self::assertSame(['list' => 'tor'], $finding->parameters);
        self::assertSame(10, $finding->weight);
    }

    public function testAListedEmailDomain(): void
    {
        $signal = new ListedEmailDomain('disposable', DomainList::fromText('mailinator.com'), 35);

        self::assertSame('email.disposable', $signal->name());
        self::assertNull($signal->inspect(Submission::signUp(email: 'ana@example.org')));
        self::assertNull($signal->inspect(Submission::signUp()));

        $finding = $signal->inspect(Submission::signUp(email: 'ana@mailinator.com'));

        self::assertNotNull($finding);
        self::assertSame('email.disposable', $finding->signal);
        self::assertSame('email.domain-listed', $finding->reason);
        self::assertSame('The domain of the email address is on the list disposable.', $finding->message);
        self::assertSame(['list' => 'disposable'], $finding->parameters);
        self::assertSame(35, $finding->weight);
    }

    public function testTheNamesAndWeightsOfTheLists(): void
    {
        $ips = IpRangeList::fromText('');
        $domains = DomainList::fromText('');
        new ListedIp('a', $ips, 1);
        new ListedIp(str_repeat('a', 32), $ips, 100);
        new ListedEmailDomain('0-hosting', $domains, 1);
        new ListedEmailDomain(str_repeat('b', 32), $domains, 100);

        foreach (['', 'Tor', '-tor', 'tor.exit', str_repeat('a', 33), "tor\n"] as $name) {
            foreach ([static fn (): ListedIp => new ListedIp($name, $ips, 10), static fn (): ListedEmailDomain => new ListedEmailDomain($name, $domains, 10)] as $build) {
                try {
                    $build();
                    self::fail('The name was accepted.');
                } catch (InvalidConfiguration $exception) {
                    self::assertSame('The name of a list is 1 to 32 lowercase letters, digits and hyphens.', $exception->getMessage());
                }
            }
        }

        foreach ([0, 101] as $weight) {
            foreach ([static fn (): ListedIp => new ListedIp('tor', $ips, $weight), static fn (): ListedEmailDomain => new ListedEmailDomain('tor', $domains, $weight)] as $build) {
                try {
                    $build();
                    self::fail('The weight was accepted.');
                } catch (InvalidConfiguration $exception) {
                    self::assertSame('The weight of a signal is 1 to 100.', $exception->getMessage());
                }
            }
        }
    }
}
