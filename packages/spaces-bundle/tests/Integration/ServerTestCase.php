<?php

declare(strict_types=1);

namespace Phil\SpacesBundle\Tests\Integration;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;
use Override;
use Phil\Spaces\SpaceState;
use Phil\SpacesBundle\Tests\Unit\Fixture\StoreContract;
use Symfony\Component\Process\PhpExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * The store on a real server read from the environment: the contract SQLite keeps, and several processes at the same
 * instant, of which one changes the space.
 */
abstract class ServerTestCase extends StoreContract
{
    /**
     * The variable of the server's URL.
     */
    abstract protected function variable(): string;

    #[Override]
    protected function connect(): Connection
    {
        $url = getenv($this->variable());

        if (!\is_string($url) || '' === $url) {
            self::markTestSkipped(\sprintf('Set %s to run this test against a real server (phil-dev services up).', $this->variable()));
        }

        return DriverManager::getConnection(new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'postgres' => 'pdo_pgsql'])->parse($url));
    }

    public function testOneOfSeveralFirstChangesIsKept(): void
    {
        self::assertSame(['refused', 'refused', 'refused', 'saved'], $this->race(0));
        self::assertSame(1, $this->store->find($this->space)?->version);
    }

    public function testOneOfSeveralChangesIsKept(): void
    {
        $this->store->save(new SpaceState($this->space, 1), 0);
        self::assertSame(['refused', 'refused', 'refused', 'saved'], $this->race(1));
        self::assertSame(2, $this->store->find($this->space)?->version);
    }

    /**
     * One process for each, set off together, each on the version given.
     *
     * @return list<string> what each got, sorted
     */
    private function race(int $version): array
    {
        $php = new PhpExecutableFinder()->find(false);
        self::assertIsString($php);
        $barrier = sys_get_temp_dir().'/phil-spaces-race-'.bin2hex(random_bytes(8));
        $processes = [];

        foreach (range(1, 4) as $racer) {
            $process = new Process([$php, __DIR__.'/race.php', (string) getenv($this->variable()), (string) $version, 'racer_'.$racer, $barrier]);
            $process->start();
            $processes[] = $process;
        }

        // Every racer has had the time to connect; the file sets them off together.
        usleep(1_000_000);
        touch($barrier);
        $outcomes = [];

        foreach ($processes as $process) {
            $process->wait();
            self::assertTrue($process->isSuccessful(), $process->getErrorOutput().$process->getOutput());
            $outcomes[] = trim($process->getOutput());
        }

        unlink($barrier);
        sort($outcomes);

        return $outcomes;
    }
}
