<?php

declare(strict_types=1);

namespace Phil\PrivacyBundle\Infrastructure\Http;

use Phil\PrivacyBundle\Domain\Consent\ConsentChoice;
use Phil\PrivacyBundle\Domain\Consent\ConsentPolicy;
use Phil\PrivacyBundle\Domain\Cookie\CookieInventory;
use Phil\PrivacyBundle\Domain\Cookie\CookieStorage;
use Phil\PrivacyBundle\Domain\Cookie\DeclaredCookie;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * What a decision takes back: the cookies of the categories it refuses, expired in every variant the inventory declares
 * — each path, `/` always among them, with each domain and with the host alone —, so that withdrawing a consent is as
 * effective as giving it (art. 7(3) GDPR; Quebec's Law 25).
 *
 * A category is taken back when the previous choice granted it and this one does not; a cookie of a refused category
 * the browser sent anyway is expired as well. A family (`_pk_id.*`) is known only by the names the browser sent: those
 * are expired, in every variant. The cookies of a necessary category, the session's among them, and the consent's own
 * cookie are never touched.
 *
 * Local and session storage are out of the server's reach: `storage()` gives their names, which the Stimulus controller
 * removes in the browser.
 */
final readonly class WithdrawnCookies
{
    public function __construct(
        private CookieInventory $inventory,
        private ConsentPolicy $policy,
    ) {
    }

    /**
     * Expires, on the response, every variant of the cookies the decision takes back.
     *
     * @param list<string> $before the categories granted before the decision
     */
    public function expire(Request $request, Response $response, array $before, ConsentChoice $choice): void
    {
        $sent = array_map(strval(...), array_keys($request->cookies->all()));

        foreach ($this->refused($choice) as $cookie) {
            if (CookieStorage::Cookie !== $cookie->storage) {
                continue;
            }

            $withdrawn = \in_array($cookie->category, $before, true);
            $names = $cookie->isFamily() || !$withdrawn
                ? array_values(array_filter($sent, $cookie->matches(...)))
                : [$cookie->name];

            foreach ($names as $name) {
                foreach ($cookie->variants() as [$path, $domain]) {
                    $response->headers->clearCookie($name, $path, $domain, $request->isSecure() || str_starts_with($name, '__Secure-') || str_starts_with($name, '__Host-'), false);
                }
            }
        }
    }

    /**
     * The names in local and session storage of the categories the decision refuses, for the browser to remove; a name
     * that ends with `*` is a prefix.
     *
     * @return list<array{name: string, storage: string}>
     */
    public function storage(ConsentChoice $choice): array
    {
        $names = [];

        foreach ($this->refused($choice) as $cookie) {
            if (CookieStorage::Cookie !== $cookie->storage) {
                $names[] = ['name' => $cookie->name, 'storage' => $cookie->storage->value];
            }
        }

        return $names;
    }

    /**
     * @return list<DeclaredCookie>
     */
    private function refused(ConsentChoice $choice): array
    {
        return array_values(array_filter(
            $this->inventory->cookies,
            fn (DeclaredCookie $cookie): bool => null !== $cookie->category && !$this->policy->isNecessary($cookie->category) && !$choice->grants($cookie->category),
        ));
    }
}
