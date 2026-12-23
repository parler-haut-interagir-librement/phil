<?php

declare(strict_types=1);

namespace Phil\ContactFormBundle\Infrastructure\Form;

use Phil\ContactFormBundle\Application\ConsentProof;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The consent the form asks for: the text of its box, a message of the application in the visitor's language, and the
 * proof of it once ticked, whose text is the one the page showed.
 */
final readonly class ConsentRequest
{
    public function __construct(
        private string $text,
        private string $version,
        private TranslatorInterface $translator,
        private RequestStack $requests,
        private ClockInterface $clock,
    ) {
    }

    public function text(): string
    {
        return $this->translator->trans($this->text);
    }

    public function given(): ConsentProof
    {
        $request = $this->requests->getCurrentRequest();
        $page = $request instanceof Request ? $request->getSchemeAndHttpHost().$request->getBaseUrl().$request->getPathInfo() : null;

        return new ConsentProof($this->text(), $this->version, $page, $this->clock->now());
    }
}
