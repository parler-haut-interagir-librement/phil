<?php

declare(strict_types=1);

namespace Phil\EquipmentRentalBundle\Tests\Unit;

use Phil\EquipmentRentalBundle\Application\Contract\RenterRecords;
use Phil\EquipmentRentalBundle\Application\HolderErasure;
use Phil\EquipmentRentalBundle\Event\PhotosForgotten;
use Phil\EquipmentRentalBundle\Tests\Fixture\RecordingDispatcher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(HolderErasure::class)]
final class HolderErasureTest extends TestCase
{
    public function testMoreRentalsThanOneQueryReadsAreForgotten(): void
    {
        $events = new RecordingDispatcher();
        $erased = new HolderErasure($this->records(501, [501, 0]), $events)->erase('card-1');

        self::assertSame([501, 0], [$erased->erased, $erased->waiting]);
        self::assertCount(2, $events->of(PhotosForgotten::class));
    }

    public function testARentalClosedMeanwhileDoesNotCountBelowZero(): void
    {
        $erased = new HolderErasure($this->records(0, [1, 2]))->erase('card-1');

        self::assertSame([0, 2], [$erased->erased, $erased->waiting]);
    }

    public function testThePhotosAreForgottenWithNobodyToTell(): void
    {
        self::assertSame(2, new HolderErasure($this->records(2, []))->eraseWaiting());
    }

    /**
     * @param list<int> $waiting what each question answers
     */
    private function records(int $rentals, array $waiting): RenterRecords
    {
        $ready = array_fill(0, $rentals, 'rental');
        $records = self::createStub(RenterRecords::class);
        $records->method('ready')->willReturnCallback(static function (int $limit) use (&$ready): array {
            return array_splice($ready, 0, $limit);
        });
        $records->method('forget')->willReturn(['photo']);
        $records->method('waiting')->willReturnOnConsecutiveCalls(...$waiting);

        return $records;
    }
}
