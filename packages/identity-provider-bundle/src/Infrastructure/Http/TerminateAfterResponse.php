<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Infrastructure\Http;

use Closure;
use Override;
use Phil\IdentityProviderBundle\Application\Contract\AfterResponse;
use Symfony\Contracts\Service\ResetInterface;
use Symfony\Contracts\Translation\LocaleAwareInterface;
use Throwable;

/**
 * The work kept until the response is sent, run at `kernel.terminate` — or `console.terminate` for a command — and at
 * the reset of the services, so that a worker serving the next request never leaves any behind.
 *
 * Each work runs in the locale of the request that kept it: `LocaleAwareListener` puts the default locale back when the
 * main request finishes, before `kernel.terminate`, and an email would leave in the wrong language.
 *
 * A work that throws does not stop the others; the first error is thrown again once all have run, for the error
 * handler of the application to log.
 */
final class TerminateAfterResponse implements AfterResponse, ResetInterface
{
    /** @var list<Closure(): void> */
    private array $pending = [];

    public function __construct(
        private readonly ?LocaleAwareInterface $locales = null,
    ) {
    }

    #[Override]
    public function defer(Closure $work): void
    {
        $locales = $this->locales;
        $this->pending[] = $locales instanceof LocaleAwareInterface ? $this->inLocale($locales, $locales->getLocale(), $work) : $work;
    }

    /**
     * Runs the work kept, and the work it keeps in turn.
     *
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

    /**
     * @param Closure(): void $work
     *
     * @return Closure(): void
     */
    private function inLocale(LocaleAwareInterface $locales, string $locale, Closure $work): Closure
    {
        return static function () use ($locales, $locale, $work): void {
            $previous = $locales->getLocale();
            $locales->setLocale($locale);

            try {
                $work();
            } finally {
                $locales->setLocale($previous);
            }
        };
    }
}
