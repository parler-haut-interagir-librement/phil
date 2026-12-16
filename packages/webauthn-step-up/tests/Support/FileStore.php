<?php

declare(strict_types=1);

namespace Phil\WebauthnStepUp\Tests\Support;

use Override;
use Phil\WebauthnStepUp\Confirmation;
use Phil\WebauthnStepUp\Contract\ChallengeStore;
use Phil\WebauthnStepUp\Contract\ConfirmationStore;

/**
 * A store shared by processes, one file per entry, that reads then deletes: the store of a cache or a database without
 * a lock. Between the two, a reader waits for the others it is told to expect, so that two requests at once both read
 * the entry before either deletes it, however late the scheduler starts the second; a reader the lock keeps out never
 * comes, and the wait ends on its timeout.
 */
final readonly class FileStore implements ChallengeStore, ConfirmationStore
{
    public function __construct(
        private string $directory,
        private int $readers = 1,
        private int $waitMicroseconds = 0,
    ) {
    }

    #[Override]
    public function put(string $key, string $value): void
    {
        file_put_contents($this->path('challenge', $key), $value);
    }

    #[Override]
    public function take(string $key): ?string
    {
        return $this->readThenDelete($this->path('challenge', $key));
    }

    #[Override]
    public function save(Confirmation $confirmation): void
    {
        file_put_contents($this->path('confirmation', $confirmation->user.$confirmation->actionDigest), implode(' ', [base64_encode($confirmation->user), base64_encode($confirmation->actionDigest), $confirmation->confirmedAt, base64_encode($confirmation->credentialId), (int) $confirmation->backedUp]));
    }

    #[Override]
    public function find(string $user, string $actionDigest): ?Confirmation
    {
        $kept = @file_get_contents($this->path('confirmation', $user.$actionDigest));

        return false === $kept ? null : $this->confirmation($kept);
    }

    #[Override]
    public function consume(string $user, string $actionDigest): ?Confirmation
    {
        $kept = $this->readThenDelete($this->path('confirmation', $user.$actionDigest));

        return null === $kept ? null : $this->confirmation($kept);
    }

    private function readThenDelete(string $path): ?string
    {
        $kept = @file_get_contents($path);
        $this->meetTheOtherReaders($path);
        @unlink($path);

        return false === $kept ? null : $kept;
    }

    private function meetTheOtherReaders(string $path): void
    {
        $marks = $path.'.read-';
        touch($marks.getmypid());
        $giveUpAt = hrtime(true) + $this->waitMicroseconds * 1_000;

        $met = glob($marks.'*');

        while ((false === $met || \count($met) < $this->readers) && hrtime(true) < $giveUpAt) {
            usleep(1_000);
            $met = glob($marks.'*');
        }
    }

    private function confirmation(string $kept): Confirmation
    {
        [$user, $actionDigest, $confirmedAt, $credentialId, $backedUp] = explode(' ', $kept) + ['', '', '0', '', '0'];

        return new Confirmation((string) base64_decode($user, true), (string) base64_decode($actionDigest, true), (int) $confirmedAt, (string) base64_decode($credentialId, true), '1' === $backedUp);
    }

    private function path(string $kind, string $key): string
    {
        return $this->directory.'/'.$kind.'-'.hash('sha256', $key);
    }
}
