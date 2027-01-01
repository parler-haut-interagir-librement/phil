<?php

declare(strict_types=1);

namespace Phil\ContactFormBundle\Infrastructure\Http;

use Phil\ContactFormBundle\Application\ContactMessage;
use Phil\ContactFormBundle\Infrastructure\Form\ContactFormType;
use Phil\ContactFormBundle\Infrastructure\Mailer\ContactMailer;
use Psr\Log\LoggerInterface;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\RateLimiter\Exception\RateLimitExceededException;
use Twig\Environment;

/**
 * The contact page: the form, then — once the message is sent — a redirection to the page with `?sent=1`, so that
 * reloading sends nothing twice. A message the mail transport refuses leaves the form filled, with a message that
 * asks to try again, and is logged without its content nor the answer of the mail server, which may quote addresses. A
 * transport past the limit of its own rate limiter — the `rate_limiter` of a Mailer transport — answers the same, with a
 * `Retry-After` of the seconds until the limiter allows another message.
 */
final readonly class ContactFormController
{
    public function __construct(
        private FormFactoryInterface $forms,
        private ContactMailer $mailer,
        private Environment $twig,
        private LoggerInterface $logger,
        private string $template,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        $form = $this->forms->create(ContactFormType::class, new ContactMessage());
        $form->handleRequest($request);

        $failed = false;
        $headers = [];

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->mailer->send($form->getData(), $request->getLocale());

                return new RedirectResponse($request->getBaseUrl().$request->getPathInfo().'?sent=1', Response::HTTP_SEE_OTHER);
            } catch (TransportExceptionInterface $transportException) {
                $this->logger->error('A contact message could not be sent: {error}, code {code}.', ['error' => $transportException::class, 'code' => $transportException->getCode()]);
                $failed = true;
            } catch (RateLimitExceededException $rateLimitExceeded) {
                $this->logger->warning('A contact message could not be sent: the rate limit of the mail transport is exceeded.');
                $failed = true;
                $headers['Retry-After'] = (string) max(1, (int) ceil((float) $rateLimitExceeded->getRetryAfter()->format('U.u') - microtime(true)));
            }
        }

        return new Response(
            $this->twig->render($this->template, ['form' => $form->createView(), 'sent' => !$form->isSubmitted() && $request->query->getBoolean('sent'), 'failed' => $failed]),
            match (true) {
                $failed => Response::HTTP_SERVICE_UNAVAILABLE,
                $form->isSubmitted() => Response::HTTP_UNPROCESSABLE_ENTITY,
                default => Response::HTTP_OK,
            },
            $headers,
        );
    }
}
