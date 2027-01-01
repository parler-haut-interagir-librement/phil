<?php

declare(strict_types=1);

namespace Phil\AuditBundle\Tests\Unit\Infrastructure\Privacy;

use Override;
use Phil\AuditBundle\Application\AuditTrail;
use Phil\AuditBundle\Application\TrailVerification;
use Phil\AuditBundle\Domain\Chain\Facts;
use Phil\AuditBundle\Domain\Chain\Subject;
use Phil\AuditBundle\Infrastructure\Privacy\AuditPrivacy;
use Phil\AuditBundle\Infrastructure\Scan\ScanningAuditLogReader;
use Phil\AuditBundle\Tests\Unit\Fixture\ForgottenAccounts;
use Phil\AuditBundle\Tests\Unit\Fixture\InMemoryAuditRows;
use Phil\AuditBundle\Tests\Unit\Fixture\JsonSerializer;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(AuditPrivacy::class)]
final class AuditPrivacyTest extends TestCase
{
    private InMemoryAuditRows $rows;

    private AuditTrail $trail;

    private MockClock $clock;

    #[Override]
    protected function setUp(): void
    {
        $this->rows = new InMemoryAuditRows();
        $this->clock = new MockClock('2027-01-01 09:00 UTC');
        $this->trail = new AuditTrail($this->rows, new JsonSerializer(), $this->clock);
    }

    public function testTheExportGivesWhatThePersonDidAndWhatWasDoneToTheirAccountOnEverySite(): void
    {
        $this->trail->record('orders', ['email' => 'ann@example.org'], Facts::of('order.paid', 'ann', Subject::of('order', '42'), 'shop-a'));
        $this->clock->sleep(1);
        $this->trail->record('security', [], Facts::of('login.success', 'ann', null, 'shop-b'));
        $this->clock->sleep(1);
        $this->trail->record('security', ['reason' => 'asked by bob'], Facts::of('account.locked', 'bob', Subject::of('account', 'ann'), 'shop-b'));
        $this->trail->record('security', [], Facts::of('account.locked', 'bob', Subject::of('account', 'Ann')));
        $this->trail->record('orders', [], Facts::of('order.paid', 'Ann', Subject::of('order', 'ann')));

        $export = $this->privacy()->export(DataSubject::fromString('ann'));

        self::assertSame([
            'acts' => [
                ['recorded_at' => '2027-01-01T09:00:00.000000Z', 'action' => 'order.paid', 'subject_type' => 'order', 'subject_id' => '42'],
                ['recorded_at' => '2027-01-01T09:00:01.000000Z', 'action' => 'login.success', 'subject_type' => null, 'subject_id' => null],
            ],
            'about' => [
                ['recorded_at' => '2027-01-01T09:00:02.000000Z', 'action' => 'account.locked'],
            ],
        ], $export);
    }

    public function testALongHistoryIsExportedWhole(): void
    {
        foreach (range(1, 501) as $order) {
            $this->trail->record('orders', [], Facts::of('order.paid', 'ann', Subject::of('order', (string) $order)));
        }

        $export = $this->privacy()->export(DataSubject::fromString('ann'));

        self::assertSame(['acts'], array_keys($export));
        self::assertIsArray($export['acts']);
        self::assertSame(array_map(strval(...), range(1, 501)), array_column($export['acts'], 'subject_id'));
    }

    public function testTheAccountsOfAnotherTypeAreFoundUnderIt(): void
    {
        $this->trail->record('members', [], Facts::of('member.renamed', 'bob', Subject::of('member', 'ann')));

        self::assertSame([], $this->privacy()->export(DataSubject::fromString('ann')));
        self::assertSame(['about'], array_keys(new AuditPrivacy(new ScanningAuditLogReader($this->rows), 'member')->export(DataSubject::fromString('ann'))));
    }

    public function testAPersonNoRowCanNameHasNothingInTheTrail(): void
    {
        self::assertSame([], $this->privacy()->export(DataSubject::fromString(str_repeat('a', 200))));
    }

    public function testTheErasureCallsTheApplicationAndLeavesTheChainIntact(): void
    {
        $this->trail->record('orders', [], Facts::of('order.paid', 'ann'));
        $before = $this->rows->head('orders')?->hash;
        $values = new ForgottenAccounts();
        $privacy = new AuditPrivacy(new ScanningAuditLogReader($this->rows), 'account', $values);

        $first = $privacy->erase(DataSubject::fromString('ann'));
        $second = $privacy->erase(DataSubject::fromString('ann'));

        self::assertSame(['phil_audit_row' => ErasureEffect::Redacted], $first->effects);
        self::assertEquals($first, $second);
        self::assertSame('audit', $first->module->value);
        self::assertSame(['ann', 'ann'], $values->forgotten);
        self::assertSame($before, $this->rows->head('orders')?->hash);
        self::assertSame(['orders' => []], new TrailVerification($this->rows)->verify());
    }

    public function testWithoutAnEraserTheReportSaysThatTheRowsSurvive(): void
    {
        self::assertSame(['phil_audit_row' => ErasureEffect::Survives], $this->privacy()->erase(DataSubject::fromString('ann'))->effects);
        self::assertSame(AuditPrivacy::MODULE, $this->privacy()->module()->value);
    }

    private function privacy(): AuditPrivacy
    {
        return new AuditPrivacy(new ScanningAuditLogReader($this->rows), 'account');
    }
}
