<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Infrastructure\Http;

use Phil\SpeakersBundle\Application\SpeakerLinks;
use Phil\SpeakersBundle\Domain\Enum\Refusal;
use Phil\SpeakersBundle\Domain\Exception\InputRefused;
use Phil\SpeakersBundle\Domain\Model\Speaker;
use Phil\SpeakersBundle\Infrastructure\RateLimiter\PageRateLimiter;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\Exception\ExceptionInterface;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Twig\Environment;

/**
 * The page where a speaker who lost their personal link has it sent again, to the address the organisers have. The
 * answer is the same whether the address is a speaker's or not, and so is the count of the requests.
 */
final readonly class LinkRequestController
{
    public const string CSRF = 'phil_speakers_link';

    public function __construct(
        private SpeakerLinks $links,
        private PageRateLimiter $networks,
        private PageRateLimiter $addresses,
        private Environment $twig,
        private ?CsrfTokenManagerInterface $csrf = null,
        private string $layout = '@PhilSpeakers/layout.html.twig',
        private ?LoggerInterface $logger = null,
    ) {
    }

    public function request(Request $request): Response
    {
        $refused = null;
        $retryAfter = null;

        if ($request->isMethod('POST')) {
            try {
                $retryAfter = $this->networks->retryAfter(PageRateLimiter::network($request));
                $address = null === $retryAfter ? $this->address($request) : '';
                $retryAfter ??= $this->addresses->retryAfter($address);

                if (null !== $retryAfter) {
                    throw InputRefused::because(Refusal::TooManyRequests);
                }

                $this->send($address);

                return $this->secure(new RedirectResponse($request->getBaseUrl().$request->getPathInfo().'?sent=1', Response::HTTP_SEE_OTHER));
            } catch (InputRefused $refusal) {
                $refused = $refusal;
            }
        }

        $status = match (true) {
            null !== $retryAfter => Response::HTTP_TOO_MANY_REQUESTS,
            $refused instanceof InputRefused => Response::HTTP_UNPROCESSABLE_ENTITY,
            default => Response::HTTP_OK,
        };

        return $this->secure(new Response($this->twig->render('@PhilSpeakers/link.html.twig', [
            'layout' => $this->layout,
            'csrf_token' => $this->csrf?->getToken(self::CSRF)->getValue(),
            'refusal' => $refused?->refusal->translationKey(),
            'email' => $request->request->getString('email'),
            'sent' => $request->query->getBoolean('sent'),
        ]), $status, null === $retryAfter ? [] : ['Retry-After' => $retryAfter]));
    }

    /**
     * @throws InputRefused
     */
    private function address(Request $request): string
    {
        if ($this->csrf instanceof CsrfTokenManagerInterface && !$this->csrf->isTokenValid(new CsrfToken(self::CSRF, $request->request->getString('_token')))) {
            throw InputRefused::because(Refusal::Csrf);
        }

        return Speaker::address($request->request->getString('email')) ?? throw InputRefused::because(Refusal::Email);
    }

    private function send(string $address): void
    {
        try {
            $this->links->request($address);
        } catch (ExceptionInterface $exception) {
            // Without a transport, the mail is sent here: a failure shown would tell that the address is a speaker's.
            $this->logger?->error("A speaker's link asked for on the page could not be sent.", ['exception' => $exception]);
        }
    }

    private function secure(Response $response): Response
    {
        $response->headers->addCacheControlDirective('no-store');
        $response->headers->set('X-Robots-Tag', 'noindex');

        return $response;
    }
}
