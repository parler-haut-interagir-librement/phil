<?php

declare(strict_types=1);

namespace Phil\DigitalDownloadsBundle\Infrastructure\Http;

use Closure;
use Override;
use Symfony\Contracts\Service\ResetInterface;
use Throwable;

/**
 * The work kept until the response is sent, run at `kernel.terminate`, and at the reset of the services, so that a
 * worker serving the next request never leaves any behind. A form whose email leaves then answers in the same time
 * whether an email is sent or not.
 *
 * A work that throws does not stop the others; the first error is thrown again once all have run.
 */
final class AfterResponse implements ResetInterface
{
    /** @var list<Closure(): void> */
    private array $pending = [];

    /**
     * @param Closure(): void $work
     */
    public function defer(Closure $work): void
    {
        $this->pending[] = $work;
    }

    /**
     * @throws Throwable the first error of a work, once every work ran
     */
    public function run(): void
    {
        $failure = null;

        while (null !== $work = array_shift($this->pending)) {
            try {
                $work();
            } catch (Throwable $throwable) {
                $failure ??= $throwable;
            }
        }

        if ($failure instanceof Throwable) {
            throw $failure;
        }
    }

    #[Override]
    public function reset(): void
    {
        $this->run();
    }
}
