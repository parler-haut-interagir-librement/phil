<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Tests\Functional;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Override;
use Phil\ContentBundle\Application\ContentManager;
use Phil\ContentBundle\Application\Publication\Publication;
use Phil\ContentBundle\Domain\ValueObject\ContentReference;
use Phil\ContentExpiry\Contract\ExpiryStore;
use Phil\ContentExpiry\ExpiryPlanner;
use Phil\ContentExpiry\Record\ExpiryRecord;
use Phil\ContentExpiry\Tests\Functional\App\Announcements;
use Phil\ContentExpiry\Tests\Functional\App\TestKernel;
use Phil\ScheduledTransitionsBundle\Application\RunReport;
use Phil\ScheduledTransitionsBundle\Application\Scheduler;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

abstract class ExpiryTestCase extends KernelTestCase
{
    #[Override]
    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    #[Override]
    protected function setUp(): void
    {
        $kernel = self::bootKernel();
        self::assertInstanceOf(TestKernel::class, $kernel);
        $kernel->resetDatabase();
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    protected function service(string $class, ?string $id = null): object
    {
        $service = self::getContainer()->get($id ?? $class);
        self::assertInstanceOf($class, $service);

        return $service;
    }

    protected function contents(): ContentManager
    {
        return $this->service(ContentManager::class);
    }

    protected function planner(): ExpiryPlanner
    {
        return $this->service(ExpiryPlanner::class);
    }

    protected function announcements(): Announcements
    {
        return $this->service(Announcements::class);
    }

    protected function clock(): MockClock
    {
        return $this->service(MockClock::class, 'clock');
    }

    protected function entityManager(): EntityManagerInterface
    {
        return $this->service(EntityManagerInterface::class);
    }

    protected function record(Publication $publication): ExpiryRecord
    {
        $record = $this->service(ExpiryStore::class)->find($publication);
        self::assertInstanceOf(ExpiryRecord::class, $record);

        return $record;
    }

    /**
     * Puts a record in the place of the one its publication opened.
     */
    protected function keep(ExpiryRecord $record): void
    {
        $store = $this->service(ExpiryStore::class);
        $connection = $this->entityManager()->getConnection();
        $connection->delete('phil_content_expiry', ['content_id' => $record->publication->reference->resourceId, 'locale' => $record->publication->locale->value]);

        $store->save($record);
    }

    /**
     * A content written in these languages, each titled and addressed after its own.
     */
    protected function written(string $kind, string ...$locales): ContentReference
    {
        $reference = $this->contents()->create($kind, $locales[0] ?? 'en', ['excerptTitle' => 'Secret '.($locales[0] ?? 'en'), 'slug' => 'secret']);

        foreach (\array_slice($locales, 1) as $locale) {
            $this->contents()->edit($reference, $locale, ['excerptTitle' => 'Secret '.$locale, 'slug' => 'secret']);
        }

        return $reference;
    }

    /**
     * The same content, online in every one of them.
     */
    protected function online(string $kind, string ...$locales): ContentReference
    {
        $reference = $this->written($kind, ...$locales);

        foreach ($locales as $locale) {
            $this->contents()->publish($reference, $locale);
        }

        return $reference;
    }

    /**
     * The scheduler of phil/scheduled-transitions-bundle runs, at this moment.
     */
    protected function runAt(string $moment): RunReport
    {
        $this->clock()->modify($moment);
        $this->entityManager()->clear();

        return $this->service(Scheduler::class)->runDue();
    }

    protected function request(string $path, string $language = 'en'): Response
    {
        $this->entityManager()->clear();
        self::assertNotNull(self::$kernel);

        return self::$kernel->handle(Request::create($path, server: ['HTTP_ACCEPT_LANGUAGE' => $language]));
    }

    protected static function at(string $moment): DateTimeImmutable
    {
        return new DateTimeImmutable($moment);
    }
}
