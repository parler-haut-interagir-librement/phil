<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Infrastructure\Http;

use Phil\AccessLinks\LinkFormat;
use Phil\SpeakersBundle\Application\SpeakerSpace;
use Phil\SpeakersBundle\Application\TalkSlides;
use Phil\SpeakersBundle\Application\View\SpaceView;
use Phil\SpeakersBundle\Domain\Enum\Refusal;
use Phil\SpeakersBundle\Domain\Enum\SlidesAudience;
use Phil\SpeakersBundle\Domain\Exception\InputRefused;
use Phil\SpeakersBundle\Domain\Exception\NotFound;
use Phil\SpeakersBundle\Domain\Text;
use Symfony\Component\HttpFoundation\Exception\BadRequestException;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Twig\Environment;

/**
 * The space of a speaker, opened by their personal link. Each form of the page posts back to that link and says in
 * `action` what it does; opening the page changes nothing.
 *
 * Every response goes with `Referrer-Policy: no-referrer`, so that no link out of the page carries the token,
 * `Cache-Control: private, no-store` and `X-Robots-Tag: noindex`.
 */
final readonly class SpeakerSpaceController
{
    public const string CSRF = 'phil_speakers_space';

    private const array HEADERS = [
        'Cache-Control' => 'no-store, private',
        'Referrer-Policy' => 'no-referrer',
        'X-Robots-Tag' => 'noindex',
    ];

    public function __construct(
        private SpeakerSpace $space,
        private TalkSlides $files,
        private LinkFormat $links,
        private Environment $twig,
        private ?CsrfTokenManagerInterface $csrf = null,
        private string $layout = '@PhilSpeakers/layout.html.twig',
    ) {
    }

    public function space(Request $request): Response
    {
        $token = $request->query->getString($this->links->parameter);
        $view = $this->space->view($token);

        if (!$view instanceof SpaceView) {
            return $this->page(['space' => null], Response::HTTP_NOT_FOUND);
        }

        if (!$request->isMethod('POST')) {
            return $this->page($this->context($view, $token, $request->query->getString('saved')), Response::HTTP_OK);
        }

        try {
            $action = $request->request->getString('action');
            $this->check($request);
            $this->act($action, $token, $view, $request);

            return $this->secure(new RedirectResponse($this->links->for($token)->toString().'&saved='.$action, Response::HTTP_SEE_OTHER));
        } catch (NotFound) {
            throw $this->notFound();
        } catch (BadRequestException $malformed) {
            throw new BadRequestHttpException(previous: $malformed, headers: self::HEADERS);
        } catch (InputRefused $refused) {
            // Read again: another request may have changed what the refusal is about.
            return $this->page([
                ...$this->context($this->space->view($token) ?? $view, $token),
                'refusal' => ['action' => $action, 'talk' => $request->request->getString('talk'), 'key' => $refused->refusal->translationKey(), 'parameters' => $refused->parameters],
                'posted' => SpaceForm::posted($request->request, $refused),
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    /**
     * The file of slides of one of the speaker's talks.
     */
    public function slides(Request $request, string $slides): Response
    {
        try {
            return $this->secure(SlidesResponse::of($this->files, $this->space->slides($request->query->getString($this->links->parameter), $slides)));
        } catch (NotFound|NotFoundHttpException) {
            throw $this->notFound();
        }
    }

    /**
     * @throws NotFound
     * @throws InputRefused
     */
    private function act(string $action, string $token, SpaceView $view, Request $request): void
    {
        $fields = $request->request;
        $talk = $fields->getString('talk');

        match ($action) {
            'profile' => $this->space->saveProfile($token, SpaceForm::profile($fields), $fields->getString('event_biography'), $fields->getBoolean('published')),
            'availability' => $this->space->giveAvailability($token, SpaceForm::availability($fields, Text::timezone($view->timezone), $view->availability)),
            'talk' => $this->space->rewriteTalk($token, $talk, $fields->getString('title'), $fields->getString('description'), $fields->getInt('revision')),
            'slides' => $this->addSlides($token, $talk, $request),
            'remove_slides' => $this->space->removeSlides($token, $talk, $fields->getString('slides')),
            'message' => $this->space->messageAttendees($token, $talk, $fields->getString('subject'), $fields->getString('body')),
            default => throw new BadRequestException('The form names no action of the space.'),
        };
    }

    /**
     * @throws NotFound
     * @throws InputRefused
     */
    private function addSlides(string $token, string $talk, Request $request): void
    {
        $file = $request->files->get('file');
        $label = $request->request->getString('label');
        $audience = $request->request->getBoolean('everyone') ? SlidesAudience::Everyone : SlidesAudience::Speakers;

        if (!$file instanceof UploadedFile) {
            $this->space->addSlidesAddress($token, $talk, $label, $request->request->getString('url'), $audience);

            return;
        }

        if (!$file->isValid()) {
            throw InputRefused::because(Refusal::SlidesUpload);
        }

        $this->space->addSlidesFile($token, $talk, $label, $file->getPathname(), $audience);
    }

    /**
     * @throws InputRefused when the CSRF token is not the right one, or PHP dropped the body, or its end
     */
    private function check(Request $request): void
    {
        if (0 === $request->request->count() && 0 < (int) $request->headers->get('Content-Length')) {
            throw InputRefused::because(Refusal::SlidesUpload);
        }

        if ($this->csrf instanceof CsrfTokenManagerInterface && !$this->csrf->isTokenValid(new CsrfToken(self::CSRF, $request->request->getString('_token')))) {
            throw InputRefused::because(Refusal::Csrf);
        }

        SpaceForm::checkComplete($request->request);
    }

    /**
     * @return array<string, mixed>
     */
    private function context(SpaceView $view, string $token, string $saved = ''): array
    {
        return [
            'space' => $view,
            'link' => $this->links->for($token)->toString(),
            'token_parameter' => $this->links->parameter,
            'token' => $token,
            'csrf_token' => $this->csrf?->getToken(self::CSRF)->getValue(),
            'max_megabytes' => intdiv($this->files->maxBytes, 1048576),
            'max_slides' => $this->files->perTalk,
            'saved' => \in_array($saved, ['profile', 'availability', 'talk', 'slides', 'remove_slides', 'message'], true) ? $saved : null,
        ];
    }

    /**
     * @param array<string, mixed> $context
     */
    private function page(array $context, int $status): Response
    {
        return $this->secure(new Response($this->twig->render('@PhilSpeakers/space.html.twig', ['layout' => $this->layout, ...$context]), $status));
    }

    /**
     * The error page is the application's, at an address that carries the token all the same: it goes with these headers.
     */
    private function notFound(): NotFoundHttpException
    {
        return new NotFoundHttpException(headers: self::HEADERS);
    }

    private function secure(Response $response): Response
    {
        $response->headers->add(self::HEADERS);

        return $response;
    }
}
