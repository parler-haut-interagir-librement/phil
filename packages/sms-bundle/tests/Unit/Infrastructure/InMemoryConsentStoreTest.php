<?php

declare(strict_types=1);

namespace Phil\SmsBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Phil\SmsBundle\Domain\ConsentRecord;
use Phil\SmsBundle\Domain\ConsentSource;
use Phil\SmsBundle\Domain\ConsentStatus;
use Phil\SmsBundle\Infrastructure\Memory\InMemoryConsentStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(InMemoryConsentStore::class)]
final class InMemoryConsentStoreTest extends TestCase
{
    public function testTheRecordsOfEachNumberInOrder(): void
    {
        $store = new InMemoryConsentStore();
        $first = $this->record('+33612345678', ConsentStatus::OptedOut);
        $other = $this->record('+15145550100', ConsentStatus::OptedOut);
        $second = $this->record('+33612345678', ConsentStatus::OptedIn);
        $store->add($first);
        $store->add($other);
        $store->add($second);

        self::assertSame([$first, $second], $store->history('+33612345678'));
        self::assertSame($second, $store->latest('+33612345678'));
        self::assertSame($other, $store->latest('+15145550100'));
        self::assertNull($store->latest('+33700000000'));
        self::assertSame([], $store->history('+33700000000'));

        $store->reset();

        self::assertNull($store->latest('+33612345678'));
        self::assertSame([], $store->history('+15145550100'));
    }

    public function testAMessageIsFoundByItsDigest(): void
    {
        $store = new InMemoryConsentStore();
        $digest = hash('sha256', 'SM1');
        self::assertFalse($store->holds('+33612345678', $digest));
        $store->add(new ConsentRecord('+33612345678', ConsentStatus::OptedOut, new DateTimeImmutable('2026-12-04 10:00:00'), ConsentSource::Keyword, 'STOP', $digest));
        self::assertTrue($store->holds('+33612345678', $digest));
        self::assertFalse($store->holds('+33612345678', hash('sha256', 'SM2')));
        self::assertFalse($store->holds('+15145550100', $digest));
    }

    private function record(string $phone, ConsentStatus $status): ConsentRecord
    {
        return new ConsentRecord($phone, $status, new DateTimeImmutable(), ConsentSource::Application, '');
    }
}
