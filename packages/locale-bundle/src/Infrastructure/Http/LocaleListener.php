<?php

declare(strict_types=1);

namespace Phil\LocaleBundle\Infrastructure\Http;

use Locale as PhpLocale;
use Override;
use Phil\LocaleBundle\Application\LocaleResolver;
use Phil\LocaleBundle\Application\ResolvedLocale;
use Phil\LocaleBundle\Application\ServedLocale;
use Phil\LocaleBundle\Application\SiteLocales;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Event\FinishRequestEvent;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\EventListener\LocaleAwareListener;
use Symfony\Component\HttpKernel\EventListener\LocaleListener as SymfonyLocaleListener;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Translation\LocaleSwitcher;

/**
 * Gives each request its language, in place of what Symfony read from the route or the header.
 *
 * The language is resolved between the two locale listeners of Symfony, so that the router and the translator follow it.
 * The account is only known once the firewall has run: when it ranks above what was found, the sources are asked again
 * then, and the translator is switched if the answer changed.
 */
final readonly class LocaleListener implements EventSubscriberInterface
{
    /** The request attribute that holds the {@see ResolvedLocale}. */
    public const string ATTRIBUTE = '_phil_locale';

    /**
     * @param bool $setsPhpLocale whether PHP's default locale becomes the one of the dates and numbers
     */
    public function __construct(
        private LocaleResolver $resolver,
        private SiteLocales $locales,
        private RequestStack $requests,
        private ?RequestContext $context,
        private ?LocaleSwitcher $switcher,
        private bool $setsPhpLocale,
    ) {
    }

    #[Override]
    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::REQUEST => [
                ['method' => 'resolve', 'priority' => 15, 'after' => SymfonyLocaleListener::class, 'before' => LocaleAwareListener::class],
                // The firewall listens at 8.
                ['method' => 'resolveAuthenticated', 'priority' => 7],
            ],
            KernelEvents::RESPONSE => [['vary', 0]],
            // Once Symfony gave its services the locale of the parent request back.
            KernelEvents::FINISH_REQUEST => [['restore', -32]],
        ];
    }

    public function resolve(RequestEvent $event): void
    {
        $request = $event->getRequest();
        $this->apply($request, $event->isMainRequest() ? $this->resolver->resolve($request, false) : $this->ofSubRequest($request));
    }

    public function resolveAuthenticated(RequestEvent $event): void
    {
        $request = $event->getRequest();
        $first = self::resolved($request);

        if (!$first instanceof ResolvedLocale) {
            return;
        }

        if ($event->isMainRequest() && $first->awaitsAuthentication) {
            $resolved = $this->resolver->resolve($request);
            $this->apply($request, $resolved);

            if (!$resolved->locale->equals($first->locale)) {
                $this->switcher?->setLocale($resolved->locale->value);
            }

            $first = $resolved;
        }

        $this->setPhpLocale($first);
    }

    public function vary(ResponseEvent $event): void
    {
        $resolved = self::resolved($event->getRequest());

        if ($event->isMainRequest() && $resolved instanceof ResolvedLocale && [] !== $resolved->vary) {
            $event->getResponse()->setVary($resolved->vary, false);
        }
    }

    public function restore(FinishRequestEvent $event): void
    {
        $parent = $this->requests->getParentRequest();
        $resolved = $parent instanceof Request ? self::resolved($parent) : null;

        if ($resolved instanceof ResolvedLocale) {
            $this->setPhpLocale($resolved);
        }
    }

    public static function resolved(Request $request): ?ResolvedLocale
    {
        $resolved = $request->attributes->get(self::ATTRIBUTE);

        return $resolved instanceof ResolvedLocale ? $resolved : null;
    }

    /**
     * A fragment or an error page speaks the language of the page around it, unless it was given a `_locale` of its own.
     */
    private function ofSubRequest(Request $request): ResolvedLocale
    {
        $parent = $this->requests->getParentRequest();

        if (!$parent instanceof Request) {
            return $this->resolver->resolve($request);
        }

        $resolved = self::resolved($parent);

        if (!$resolved instanceof ResolvedLocale) {
            // The router refused the address before its language was read: the error page needs it, and so do the `Vary`
            // and the switcher of the page around it.
            $resolved = $this->resolver->resolve($parent, false);
            $this->apply($parent, $resolved);
        }

        $own = $request->attributes->get('_locale');
        $served = \is_string($own) ? $this->locales->find($own) : null;

        return $served instanceof ServedLocale && !$served->locale->equals($resolved->locale)
            ? new ResolvedLocale($served->locale, $served->formats[0], 'route')
            : $resolved;
    }

    private function apply(Request $request, ResolvedLocale $resolved): void
    {
        $request->attributes->set(self::ATTRIBUTE, $resolved);
        $request->setLocale($resolved->locale->value);
        $this->context?->setParameter('_locale', $resolved->locale->value);
    }

    private function setPhpLocale(ResolvedLocale $resolved): void
    {
        if ($this->setsPhpLocale) {
            PhpLocale::setDefault($resolved->formatting->value);
        }
    }
}
