<?php

declare(strict_types=1);

namespace Phil\CouponsBundle\Infrastructure\Notifications;

use Override;
use Phil\CouponsBundle\Domain\Code;
use Phil\CouponsBundle\Domain\Contract\CouponStore;
use Phil\CouponsBundle\Domain\Coupon;
use Phil\NotificationsBundle\Application\Contract\SubjectResolver;
use Phil\NotificationsBundle\Application\ResolvedSubject;
use Phil\NotificationsBundle\Domain\ValueObject\SubjectReference;
use Symfony\Component\Routing\Exception\ExceptionInterface as RoutingException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Says what a notified coupon stands for: its code, and the shop's page with the code applied when a route is
 * configured. A code unknown or withdrawn since has no label, and the notification shows none.
 */
final readonly class CouponSubjects implements SubjectResolver
{
    public const string SUBJECT = 'coupon';

    /**
     * @param string|null $route     the route of the page a link opens, which CouponLinkListener reads the code from
     * @param string|null $parameter the query parameter of such a link
     */
    public function __construct(
        private CouponStore $store,
        private ?UrlGeneratorInterface $urls = null,
        private ?string $route = null,
        private ?string $parameter = null,
    ) {
    }

    #[Override]
    public function resolve(SubjectReference $subject, ?string $locale): ?ResolvedSubject
    {
        $code = self::SUBJECT === $subject->type ? Code::tryFrom($subject->id) : null;
        $coupon = $code instanceof Code ? $this->store->find($code) : null;

        if (!$coupon instanceof Coupon || $coupon->archived) {
            return null;
        }

        return new ResolvedSubject($coupon->code->value, $this->url($coupon->code));
    }

    private function url(Code $code): ?string
    {
        if (!$this->urls instanceof UrlGeneratorInterface || null === $this->route || null === $this->parameter) {
            return null;
        }

        try {
            return $this->urls->generate($this->route, [$this->parameter => $code->value], UrlGeneratorInterface::ABSOLUTE_URL);
        } catch (RoutingException) {
            return null;
        }
    }
}
