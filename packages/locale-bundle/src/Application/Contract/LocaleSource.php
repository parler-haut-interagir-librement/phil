<?php

declare(strict_types=1);

namespace Phil\LocaleBundle\Application\Contract;

use Symfony\Component\HttpFoundation\Request;

/**
 * One place a request may say its language: its address, a cookie, an account, a header.
 *
 * A source only reports what was asked, as locales or language tags; the resolver finds the closest served locale and
 * goes to the next source when there is none.
 */
interface LocaleSource
{
    /**
     * The name the resolved locale gives as its origin.
     */
    public function name(): string;

    /**
     * @return list<string> the locales or language tags asked for, the preferred one first
     */
    public function requested(Request $request): array;

    /**
     * The request headers the answer depends on, for `Vary`; none for what the address says.
     *
     * @return list<string>
     */
    public function vary(): array;

    /**
     * Whether the source needs the firewall to have run: it is then skipped in the first pass of a request, and asked
     * once the visitor is known.
     */
    public function needsAuthentication(): bool;
}
