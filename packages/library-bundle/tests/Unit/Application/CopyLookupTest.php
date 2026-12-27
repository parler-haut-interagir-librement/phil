<?php

declare(strict_types=1);

namespace Phil\LibraryBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Phil\LibraryBundle\Application\CopyLookup;
use Phil\LibraryBundle\Domain\Contract\CopyRepository;
use Phil\LibraryBundle\Domain\Model\Copy;
use Phil\LibraryBundle\Domain\Model\Title;
use Phil\LibraryBundle\Domain\Status\TitleKind;
use Phil\LibraryBundle\Domain\ValueObject\Record;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(CopyLookup::class)]
final class CopyLookupTest extends TestCase
{
    public function testTheExactBarcodeThenTheOneInCapitals(): void
    {
        $copies = ['g-1' => $this->copy('g-1'), 'G-1' => $this->copy('G-1'), 'G-2' => $this->copy('G-2')];
        $exact = self::createStub(CopyRepository::class);
        $exact->method('byBarcode')->willReturnCallback(static fn (string $barcode): ?Copy => $copies[$barcode] ?? null);
        $lookup = new CopyLookup($exact);

        self::assertSame([$copies['g-1'], $copies['G-1'], $copies['G-2']], [$lookup->find('g-1'), $lookup->find('G-1'), $lookup->find('g-2')]);
        self::assertNull($lookup->find('g-3'));
    }

    public function testWhatACollationFoldsIsNotTheBarcode(): void
    {
        $copy = $this->copy('g-1');
        $folding = self::createStub(CopyRepository::class);
        $folding->method('byBarcode')->willReturn($copy);

        self::assertSame($copy, new CopyLookup($folding)->find('g-1'));
        self::assertNull(new CopyLookup($folding)->find('G-1'));
        self::assertNull(new CopyLookup($folding)->find('g-1 '));
    }

    private function copy(string $barcode): Copy
    {
        $now = new DateTimeImmutable('2026-12-01');

        return Copy::of(Title::catalogue(new Record(TitleKind::Game, 'Azul'), $now), $barcode, $now);
    }
}
