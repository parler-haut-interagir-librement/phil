<?php

declare(strict_types=1);

namespace Phil\MonitoringBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Doctrine\DBAL\DriverManager;
use League\Flysystem\Filesystem;
use League\Flysystem\InMemory\InMemoryFilesystemAdapter;
use Phil\MonitoringBundle\Application\Check\HeartbeatsCheck;
use Phil\MonitoringBundle\Application\Check\QueueWaitCheck;
use Phil\MonitoringBundle\Application\HealthChecker;
use Phil\MonitoringBundle\Application\Heartbeats;
use Phil\MonitoringBundle\Application\IncidentThresholds;
use Phil\MonitoringBundle\Application\Queue\QueueWait;
use Phil\MonitoringBundle\Application\Summaries;
use Phil\MonitoringBundle\Domain\Contract\HealthCheck;
use Phil\MonitoringBundle\Domain\ValueObject\CheckOutcome;
use Phil\MonitoringBundle\Domain\ValueObject\ExpectedTask;
use Phil\MonitoringBundle\Infrastructure\Check\CachePoolCheck;
use Phil\MonitoringBundle\Infrastructure\Check\DatabaseCheck;
use Phil\MonitoringBundle\Infrastructure\Check\FilesystemCheck;
use Phil\MonitoringBundle\Infrastructure\Check\FlysystemCheck;
use Phil\MonitoringBundle\Infrastructure\Check\MessengerTransportCheck;
use Phil\MonitoringBundle\Infrastructure\Store\CacheCheckStreakStore;
use Phil\MonitoringBundle\Tests\Unit\Support\FakeReceiver;
use Phil\MonitoringBundle\Tests\Unit\Support\FixedQueueWait;
use Phil\MonitoringBundle\Tests\Unit\Support\InMemoryHeartbeats;
use Phil\MonitoringBundle\Tests\Unit\Support\Pages;
use Phil\MonitoringBundle\Tests\Unit\Support\PlainReceiver;
use Phil\MonitoringBundle\Tests\Unit\Support\StubCheck;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use stdClass;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\NullAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Translation\IdentityTranslator;

#[CoversClass(Summaries::class)]
final class SummariesTest extends TestCase
{
    public function testEveryCheckIsSummedUpInTheLanguageOfTheSite(): void
    {
        $french = new Summaries(Pages::translator(), 'fr_CA');
        $clock = new MockClock('2026-11-08 10:00:00 UTC');
        $beats = new InMemoryHeartbeats();
        $heartbeats = new Heartbeats([new ExpectedTask('backup', 60), new ExpectedTask('report', 60)], $beats, $clock);
        $tasks = new HeartbeatsCheck($heartbeats, $french);
        $free = static fn (): float => 512.0 * 1_048_576;
        $receiver = new FakeReceiver([new Envelope(new stdClass()), new Envelope(new stdClass())]);

        self::assertSame('Répond.', $this->summary(new DatabaseCheck(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]), summaries: $french)));
        self::assertSame('Garde une valeur.', $this->summary(new CachePoolCheck(new ArrayAdapter(), 'cache', $french)));
        self::assertSame('Perd la valeur enregistrée.', $this->summary(new CachePoolCheck(new NullAdapter(), 'cache', $french)));
        self::assertSame('Garde un fichier.', $this->summary(new FlysystemCheck(new Filesystem(new InMemoryFilesystemAdapter()), 'media', $french)));
        self::assertSame('Accessible en écriture.', $this->summary(new FilesystemCheck(sys_get_temp_dir(), 'tmp', summaries: $french)));
        self::assertSame('Accessible en écriture, 512 Mo libres.', $this->summary(new FilesystemCheck(sys_get_temp_dir(), 'tmp', 512, $free, $french)));
        self::assertSame('Accessible en écriture, 512 Mo libres, sous le seuil de 513.', $this->summary(new FilesystemCheck(sys_get_temp_dir(), 'tmp', 513, $free, $french)));
        self::assertSame('Absent.', $this->summary(new FilesystemCheck(sys_get_temp_dir().'/phil-monitoring-missing', 'tmp', summaries: $french)));
        self::assertSame("Messages en attente\u{A0}: 2.", $this->summary(new MessengerTransportCheck($receiver, 'async', summaries: $french)));
        self::assertSame("Messages en attente\u{A0}: 2, au-delà de 1.", $this->summary(new MessengerTransportCheck($receiver, 'async', 1, $french)));
        self::assertSame('Ne sait pas compter ses messages.', $this->summary(new MessengerTransportCheck(new PlainReceiver(), 'async', summaries: $french)));
        self::assertSame('Aucun message dû.', $this->summary(new QueueWaitCheck(new FixedQueueWait(null), 'wait', summaries: $french)));
        self::assertSame('Plus ancien message envoyé il y a 90 s (plus de 60 s), plus grand retard de 30 s (plus de 20 s).', $this->summary(new QueueWaitCheck(new FixedQueueWait(new QueueWait(90, 30)), 'wait', 20, 60, $french)));
        self::assertSame("Tâches déclarées\u{A0}: 2, aucune en retard.", $this->summary($tasks));

        $beats->beat('backup', new DateTimeImmutable('2026-11-08 09:00:00 UTC'));
        $beats->beat('report', new DateTimeImmutable('2026-11-09 10:00:00 UTC'));
        self::assertSame("En retard\u{A0}: backup. En avance sur l’horloge\u{A0}: report.", $this->summary($tasks));
    }

    public function testTheIncidentAndTheFailureOfACheckAreInTheLanguageOfTheSiteToo(): void
    {
        $french = new Summaries(Pages::translator(), 'fr');
        $outcomes = [CheckOutcome::down('connexion refusée'), CheckOutcome::down(''), CheckOutcome::up('3 ms'), null];
        $check = new StubCheck('database', static function () use (&$outcomes): CheckOutcome {
            return array_shift($outcomes) ?? throw new RuntimeException('password=secret');
        });
        $checker = new HealthChecker([$check], new MockClock(), thresholds: new IncidentThresholds(new CacheCheckStreakStore(new ArrayAdapter()), 2, 2, summaries: $french), summaries: $french);
        $summaries = [];

        for ($round = 0; $round < 4; ++$round) {
            $summaries[] = $checker->report()->results[0]->outcome->summary;
        }

        self::assertSame(["En échec, 1 sur 2\u{A0}: connexion refusée", '', "Reprise, 1 sur 2\u{A0}: 3 ms", 'La vérification a échoué avec RuntimeException.'], $summaries);
    }

    public function testWithoutATranslationTheSummaryIsInEnglish(): void
    {
        foreach ([new Summaries(), new Summaries(new IdentityTranslator(), 'fr'), new Summaries(Pages::translator('de'), 'de')] as $summaries) {
            self::assertSame('Failing, 1 of 3', $summaries->say('incident.failing', ['%count%' => 1, '%threshold%' => 3]));
            self::assertSame('Answers.', $summaries->say('check.answers'));
        }
    }

    private function summary(HealthCheck $check): string
    {
        return $check->check()->summary;
    }
}
