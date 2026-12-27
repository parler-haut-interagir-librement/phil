<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Tests\Unit\Infrastructure\Doctrine;

use Override;
use Phil\SpeakersBundle\Domain\Enum\Refusal;
use Phil\SpeakersBundle\Domain\Exception\InputRefused;
use Phil\SpeakersBundle\Domain\Model\Talk;
use Phil\SpeakersBundle\Infrastructure\Doctrine\LockedRow;
use Phil\SpeakersBundle\Tests\Unit\Fixture\Refused;
use Phil\SpeakersBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Throwable;

#[CoversClass(LockedRow::class)]
final class LockedRowTest extends TestCase
{
    use Refused;

    private World $world;

    private LockedRow $rows;

    private Talk $talk;

    #[Override]
    protected function setUp(): void
    {
        $this->world = World::inMemory();
        $this->world->event();

        $this->talk = $this->world->talk();
        $this->rows = new LockedRow($this->world->entityManager);
    }

    public function testTheWorkIsWrittenAndItsResultGivenBack(): void
    {
        self::assertSame('done', $this->rows->with(Talk::class, $this->talk->id, 'talk', static function (Talk $talk): string {
            $talk->rewrite('Atlas', null);

            return 'done';
        }));
        $this->world->entityManager->clear();
        self::assertSame('Atlas', $this->world->talks->get($this->talk->id)->title());
    }

    /**
     * The entity in memory is read again under the lock: another process may have changed it since.
     */
    public function testTheRowIsReadAgain(): void
    {
        $this->world->connection->executeStatement("UPDATE phil_speakers_talk SET title = 'Elsewhere'");

        self::assertSame('Elsewhere', $this->rows->with(Talk::class, $this->talk->id, 'talk', static fn (Talk $talk): string => $talk->title()));
    }

    public function testARowDeletedMeanwhileIsNotFound(): void
    {
        $this->world->connection->executeStatement('DELETE FROM phil_speakers_talk');

        self::assertNotFound('talk', fn (): mixed => $this->rows->with(Talk::class, $this->talk->id, 'talk', static fn (): bool => true));
        self::assertNotFound('talk', fn (): mixed => $this->rows->with(Talk::class, $this->talk->id."\0", 'talk', static fn (): bool => true));
    }

    /**
     * What a refusal, or an error of the application, left half changed is not written by the next flush.
     */
    public function testAFailureWritesNothingNowNorLater(): void
    {
        foreach ([InputRefused::because(Refusal::Stale), new RuntimeException('Failed.')] as $failure) {
            try {
                $this->rows->with(Talk::class, $this->talk->id, 'talk', static function (Talk $talk) use ($failure): never {
                    $talk->rewrite('Half', null);

                    throw $failure;
                });
            } catch (Throwable $thrown) {
                self::assertSame($failure, $thrown);
            }

            self::assertTrue($this->world->entityManager->isOpen());
            $this->world->entityManager->flush();
            self::assertSame('Maps', $this->world->talks->get($this->talk->id)->title());
        }
    }

    public function testInsideATransactionOfTheApplication(): void
    {
        $this->world->connection->beginTransaction();
        $this->rows->with(Talk::class, $this->talk->id, 'talk', static fn (Talk $talk) => $talk->rewrite('Atlas', null));
        $this->world->connection->rollBack();

        self::assertSame('Maps', $this->world->talks->get($this->talk->id)->title());
    }
}
