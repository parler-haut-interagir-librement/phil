<?php

declare(strict_types=1);

namespace Phil\FraudSignals\Tests\Unit;

use Phil\FraudSignals\Exception\InvalidConfiguration;
use Phil\FraudSignals\Exception\InvalidList;
use Phil\FraudSignals\IpAddress;
use Phil\FraudSignals\IpRangeList;
use Phil\FraudSignals\Weight;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(IpRangeList::class)]
#[CoversClass(IpAddress::class)]
#[CoversClass(InvalidList::class)]
#[CoversClass(Weight::class)]
final class IpRangeListTest extends TestCase
{
    public function testAddressesAndNetworksOfBothFamilies(): void
    {
        $list = IpRangeList::fromText(<<<'TXT'
            # Exit nodes
            198.51.100.7
            203.0.113.0/24 ; a hosting provider
              2001:db8::/32   since 2026

            ; end
            TXT);

        self::assertSame(3, $list->count());
        self::assertTrue($list->contains('198.51.100.7'));
        self::assertFalse($list->contains('198.51.100.8'));
        self::assertFalse($list->contains('198.51.100.6'));
        self::assertTrue($list->contains('203.0.113.0'));
        self::assertTrue($list->contains('203.0.113.255'));
        self::assertFalse($list->contains('203.0.114.0'));
        self::assertFalse($list->contains('203.0.112.255'));
        self::assertTrue($list->contains('2001:db8:ffff::1'));
        self::assertFalse($list->contains('2001:db9::'));
        self::assertTrue($list->contains('::ffff:203.0.113.1'));
        self::assertFalse($list->contains('not an address'));
        self::assertFalse($list->contains("198.51.100.7\0"));
        self::assertFalse($list->contains('10.0.0.1'));
    }

    public function testAnEmptyListHoldsNothing(): void
    {
        $list = IpRangeList::fromText("# nothing yet\n\n");

        self::assertSame(0, $list->count());
        self::assertFalse($list->contains('203.0.113.1'));
        self::assertFalse($list->contains('2001:db8::1'));
    }

    public function testOverlappingNetworksAreMerged(): void
    {
        $list = IpRangeList::fromText(implode("\n", [
            '10.0.0.0/8',
            '10.1.0.0/16',
            '10.255.255.255',
            '10.0.0.0/9',
            '192.0.2.0/25',
            '192.0.2.64/26',
            '192.0.2.100/30',
            '192.0.2.120/25',
        ]));

        self::assertSame(2, $list->count());
        self::assertTrue($list->contains('10.200.0.1'));
        self::assertTrue($list->contains('192.0.2.127'));
        self::assertFalse($list->contains('192.0.2.128'));
    }

    public function testANetworkThatExtendsTheLastIsMerged(): void
    {
        $list = IpRangeList::fromText("192.0.2.0/30\n192.0.2.2/31\n192.0.2.3\n192.0.2.0/29\n");

        self::assertSame(1, $list->count());
        self::assertTrue($list->contains('192.0.2.7'));
        self::assertFalse($list->contains('192.0.2.8'));
    }

    public function testManyRangesAreSearchedInOrder(): void
    {
        $lines = [];

        for ($i = 250; $i >= 0; $i -= 2) {
            $lines[] = '198.51.'.$i.'.0/24';
        }

        $list = IpRangeList::fromText(implode("\n", $lines));

        self::assertSame(126, $list->count());

        for ($i = 0; $i <= 251; ++$i) {
            self::assertSame(0 === $i % 2, $list->contains('198.51.'.$i.'.9'), (string) $i);
        }
    }

    public function testAddressesThatLookLikeNumbersAreComparedAsBytes(): void
    {
        // 49.101.49.48 is the text "1e10", 57.57.57.57 the text "9999": compared as numbers, the first would come last.
        $list = IpRangeList::fromText("49.101.49.48\n57.57.57.57\n");

        self::assertTrue($list->contains('49.101.49.48'));
        self::assertTrue($list->contains('57.57.57.57'));
        self::assertFalse($list->contains('50.0.0.0'));
    }

    public function testTheHostBitsOfANetworkAreIgnored(): void
    {
        $list = IpRangeList::fromText("203.0.113.77/24\n2001:db8::1/127");

        self::assertTrue($list->contains('203.0.113.0'));
        self::assertTrue($list->contains('2001:db8::'));
        self::assertTrue($list->contains('2001:db8::1'));
        self::assertFalse($list->contains('2001:db8::2'));
    }

    public function testAnIpv4MappedNetworkIsReadAsIpv4(): void
    {
        $list = IpRangeList::fromText("::ffff:203.0.113.0/120\n::ffff:198.51.100.1\n::ffff:0.0.0.0/90");

        self::assertTrue($list->contains('203.0.113.200'));
        self::assertFalse($list->contains('203.0.112.255'));
        self::assertTrue($list->contains('198.51.100.1'));
        self::assertFalse($list->contains('198.51.100.2'));
        self::assertTrue($list->contains('::fffe:0:1'));
        self::assertSame(3, $list->count());
        self::assertTrue(IpRangeList::fromText('::ffff:0.0.0.0/96')->contains('192.0.2.1'));
        self::assertFalse(IpRangeList::fromText('::ffff:0.0.0.0/95')->contains('192.0.2.1'));
    }

    public function testTheLongestPrefixes(): void
    {
        $list = IpRangeList::fromText("198.51.100.7/32\n2001:db8::1/128\n::ffff:192.0.2.1/128");

        self::assertSame(3, $list->count());
        self::assertTrue($list->contains('198.51.100.7'));
        self::assertFalse($list->contains('198.51.100.6'));
        self::assertTrue($list->contains('2001:db8::1'));
        self::assertFalse($list->contains('2001:db8::2'));
        self::assertTrue($list->contains('192.0.2.1'));
        self::assertFalse($list->contains('192.0.2.0'));
    }

    public function testRangesInAnyOrderAreFoundAsByAScan(): void
    {
        $networks = [];
        $seed = 7;

        for ($i = 0; $i < 60; ++$i) {
            $seed = ($seed * 1_103_515_245 + 12_345) % 2_147_483_648;
            $prefix = 20 + $seed % 13;
            $start = (0xC6330000 | ($seed >> 8) & 0xFFFF) & ~((1 << (32 - $prefix)) - 1) & 0xFFFFFFFF;
            $networks[] = [$start, $start + (1 << (32 - $prefix)) - 1, long2ip($start).'/'.$prefix];
        }

        $list = IpRangeList::fromText(implode("\n", array_column($networks, 2)));

        for ($address = 0xC6330000; $address <= 0xC633FFFF; $address += 97) {
            $expected = false;

            foreach ($networks as [$first, $last]) {
                $expected = $expected || ($address >= $first && $address <= $last);
            }

            self::assertSame($expected, $list->contains(long2ip($address)), long2ip($address));
        }
    }

    public function testWholeFamilies(): void
    {
        $list = IpRangeList::fromText("0.0.0.0/0\n::/0");

        self::assertTrue($list->contains('255.255.255.255'));
        self::assertTrue($list->contains('ffff::1'));
    }

    /**
     * @return iterable<string, array{string, string, int}>
     */
    public static function unreadableLists(): iterable
    {
        yield 'not an address' => ["198.51.100.7\nExitAddress", 'Line 2 holds no IP address or network.', 2];
        yield 'a short address' => ['198.51.100', 'Line 1 holds no IP address or network.', 1];
        yield 'a null byte' => ["198.51\0.100.7", 'Line 1 holds no IP address or network.', 1];
        yield 'an IPv4 prefix too long' => ["# list\n203.0.113.0/33", 'Line 2 holds a network prefix out of 0 to 32.', 2];
        yield 'an IPv6 prefix too long' => ['2001:db8::/129', 'Line 1 holds a network prefix out of 0 to 128.', 1];
        yield 'an empty prefix' => ['203.0.113.0/', 'Line 1 holds a network prefix out of 0 to 32.', 1];
        yield 'a signed prefix' => ['203.0.113.0/-1', 'Line 1 holds a network prefix out of 0 to 32.', 1];
        yield 'a long prefix' => ['2001:db8::/0064', 'Line 1 holds a network prefix out of 0 to 128.', 1];
    }

    #[DataProvider('unreadableLists')]
    public function testAnUnreadableLineIsNamed(string $text, string $message, int $line): void
    {
        try {
            IpRangeList::fromText($text);
            self::fail('The list was read.');
        } catch (InvalidList $invalidList) {
            self::assertSame($message, $invalidList->getMessage());
            self::assertSame($line, $invalidList->listLine);
        }
    }

    public function testTheBoundsOfAList(): void
    {
        $exactly = str_repeat('#', IpRangeList::MAX_BYTES);
        self::assertSame(0, IpRangeList::fromText($exactly)->count());

        try {
            IpRangeList::fromText($exactly.'#');
            self::fail('The list was read.');
        } catch (InvalidList $invalidList) {
            self::assertSame('The list is longer than 4194304 bytes.', $invalidList->getMessage());
            self::assertSame(0, $invalidList->listLine);
        }

        self::assertSame(3, IpRangeList::fromText("198.51.100.7\n# a comment\n203.0.113.0/24\n2001:db8::1", 3)->count());
        self::assertSame(1, IpRangeList::fromText('198.51.100.7', 1)->count());

        try {
            IpRangeList::fromText("198.51.100.7\n198.51.100.8\n198.51.100.9\n2001:db8::1", 3);
            self::fail('The list was read.');
        } catch (InvalidList $invalidList) {
            self::assertSame('The list holds more than 3 ranges.', $invalidList->getMessage());
            self::assertSame(0, $invalidList->listLine);
        }

        foreach ([0, 200_001] as $bound) {
            try {
                IpRangeList::fromText('', $bound);
                self::fail('The bound was accepted.');
            } catch (InvalidConfiguration $invalidConfiguration) {
                self::assertSame('The bound of the ranges of a list is 1 to 200000.', $invalidConfiguration->getMessage());
            }
        }
    }
}
