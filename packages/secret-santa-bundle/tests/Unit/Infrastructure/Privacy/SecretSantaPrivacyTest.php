<?php

declare(strict_types=1);

namespace Phil\SecretSantaBundle\Tests\Unit\Infrastructure\Privacy;

use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Domain\Subject\ErasureReport;
use Phil\SecretSantaBundle\Application\GiftExchanges;
use Phil\SecretSantaBundle\Application\Sealer;
use Phil\SecretSantaBundle\Domain\Exchange\Delivery;
use Phil\SecretSantaBundle\Infrastructure\InMemory\InMemoryExchanges;
use Phil\SecretSantaBundle\Infrastructure\Privacy\SecretSantaPrivacy;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(SecretSantaPrivacy::class)]
final class SecretSantaPrivacyTest extends TestCase
{
    private InMemoryExchanges $store;

    private GiftExchanges $exchanges;

    private SecretSantaPrivacy $privacy;

    protected function setUp(): void
    {
        $this->store = new InMemoryExchanges();
        $this->exchanges = new GiftExchanges($this->store, new Sealer(str_repeat('s', 32)), new MockClock('2026-12-01 12:00:00 UTC'));
        $this->privacy = new SecretSantaPrivacy($this->exchanges);
    }

    public function testTheExportGivesTheAddressTheQuestionsAndTheAnswersWithoutNamingAnyone(): void
    {
        $this->exchanges->open('noel', 'olivia', ['ana', 'ben'], Delivery::ByPost);
        $this->exchanges->draw('noel', 'olivia');
        $this->exchanges->giveAddress('noel', 'ana', '1 rue du Nord');
        $this->exchanges->ask('noel', 'ana', 'Thé ou café ?');
        $this->exchanges->answer('noel', 'ana', $this->exchanges->ask('noel', 'ben', 'Quelle taille ?'), 'M');

        self::assertSame('secret_santa', $this->privacy->module()->value);
        self::assertSame(['exchanges' => [[
            'exchange' => 'noel',
            'organizer' => false,
            'participant' => true,
            'address' => '1 rue du Nord',
            'questions_asked' => [['question' => 'Thé ou café ?', 'answer' => null]],
            'questions_received' => [['question' => 'Quelle taille ?', 'answer' => 'M']],
        ]]], $this->privacy->export(DataSubject::fromString('ana')));
        self::assertSame([], $this->privacy->export(DataSubject::fromString('zoe')));
    }

    public function testTheErasureCanRunAgainAndSaysWhatStays(): void
    {
        $this->exchanges->open('noel', 'olivia', ['ana', 'ben'], Delivery::ByPost);
        $this->exchanges->draw('noel', 'olivia');
        $this->exchanges->giveAddress('noel', 'ana', '1 rue du Nord');

        $received = $this->exchanges->ask('noel', 'ben', 'Quelle taille ?');
        $this->exchanges->answer('noel', 'ana', $received, 'M');

        $expected = ErasureReport::of('secret_santa', [
            'phil_secret_santa_exchange' => ErasureEffect::Survives,
            'phil_secret_santa_participant' => ErasureEffect::Redacted,
            'phil_secret_santa_question' => ErasureEffect::Redacted,
        ]);

        self::assertEquals($expected, $this->privacy->erase(DataSubject::fromString('ana')));
        self::assertNull($this->store->address('noel', 'ana'));
        self::assertNull($this->store->question('noel', $received)?->sealedAnswer);
        self::assertEquals($expected, $this->privacy->erase(DataSubject::fromString('ana')));
    }
}
