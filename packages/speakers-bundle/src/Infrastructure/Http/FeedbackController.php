<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Infrastructure\Http;

use Phil\SpeakersBundle\Application\Contract\AttendeeIdentity;
use Phil\SpeakersBundle\Application\Feedbacks;
use Phil\SpeakersBundle\Domain\Contract\TalkRepository;
use Phil\SpeakersBundle\Domain\Enum\Refusal;
use Phil\SpeakersBundle\Domain\Exception\InputRefused;
use Phil\SpeakersBundle\Domain\Model\Talk;
use Phil\SpeakersBundle\Infrastructure\RateLimiter\PageRateLimiter;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Twig\Environment;

/**
 * The page where an attendee says what they thought of a published talk, and changes it.
 */
final readonly class FeedbackController
{
    public const string CSRF = 'phil_speakers_feedback';

    public function __construct(
        private Feedbacks $feedback,
        private TalkRepository $talks,
        private AttendeeIdentity $identity,
        private ClockInterface $clock,
        private PageRateLimiter $limiter,
        private Environment $twig,
        private ?CsrfTokenManagerInterface $csrf = null,
        private string $layout = '@PhilSpeakers/layout.html.twig',
    ) {
    }

    public function feedback(Request $request, string $talk): Response
    {
        $about = $this->talks->get($talk);

        if (!$about instanceof Talk || !$about->isPublished()) {
            throw new NotFoundHttpException();
        }

        $person = $this->identity->current();
        $refused = null;
        $retryAfter = null;

        if ($request->isMethod('POST')) {
            try {
                // By person rather than by network: a whole audience shares the address of its venue.
                $retryAfter = $this->limiter->retryAfter(null === $person ? PageRateLimiter::network($request) : PageRateLimiter::person($person));

                if (null !== $retryAfter) {
                    throw InputRefused::because(Refusal::TooManyRequests);
                }

                $this->check($request);
                $this->feedback->give($about->id, $person ?? throw InputRefused::because(Refusal::NotAttendee), $request->request->getInt('rating'), $request->request->getString('comment'), $request->request->getString('signature'));

                return $this->secure(new RedirectResponse($request->getBaseUrl().$request->getPathInfo().'?saved=1', Response::HTTP_SEE_OTHER));
            } catch (InputRefused $refusal) {
                $refused = $refusal;
            }
        }

        $status = match (true) {
            null !== $retryAfter => Response::HTTP_TOO_MANY_REQUESTS,
            $refused instanceof InputRefused => Response::HTTP_UNPROCESSABLE_ENTITY,
            null === $person => Response::HTTP_FORBIDDEN,
            default => Response::HTTP_OK,
        };

        return $this->secure(new Response($this->twig->render('@PhilSpeakers/feedback.html.twig', [
            'layout' => $this->layout,
            'talk' => $about,
            'open' => $this->feedback->isOpen($about, $this->clock->now()),
            'known' => null !== $person,
            'given' => null === $person ? null : $this->feedback->of($about->id, $person),
            'csrf_token' => $this->csrf?->getToken(self::CSRF)->getValue(),
            'refusal' => $refused instanceof InputRefused ? ['key' => $refused->refusal->translationKey(), 'parameters' => $refused->parameters] : null,
            'posted' => $refused instanceof InputRefused ? SpaceForm::posted($request->request, $refused) : null,
            'saved' => $request->query->getBoolean('saved'),
        ]), $status, null === $retryAfter ? [] : ['Retry-After' => $retryAfter]));
    }

    /**
     * @throws InputRefused
     */
    private function check(Request $request): void
    {
        if ($this->csrf instanceof CsrfTokenManagerInterface && !$this->csrf->isTokenValid(new CsrfToken(self::CSRF, $request->request->getString('_token')))) {
            throw InputRefused::because(Refusal::Csrf);
        }

        SpaceForm::checkComplete($request->request);
    }

    private function secure(Response $response): Response
    {
        $response->headers->addCacheControlDirective('no-store');
        $response->headers->set('X-Robots-Tag', 'noindex');

        return $response;
    }
}
