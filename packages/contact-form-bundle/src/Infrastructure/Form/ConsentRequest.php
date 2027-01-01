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

    /**
     * What the box sends once ticked: which text, in which version, the page showed.
     */
    public function fingerprint(): string
    {
        return hash('sha256', $this->version."\0".$this->text());
    }

    /**
     * What the form says when the box ticked carried another text than the one in force.
     */
    public function changed(): string
    {
        return $this->translator->trans('contact_form.consent_changed', [], 'phil_contact_form');
    }

    public function given(): ConsentProof
    {
        $request = $this->requests->getCurrentRequest();
        $page = $request instanceof Request ? $request->getSchemeAndHttpHost().$request->getBaseUrl().$request->getPathInfo() : null;

        return new ConsentProof($this->text(), $this->version, $page, $this->clock->now());
    }
}
