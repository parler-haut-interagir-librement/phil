<?php

declare(strict_types=1);

namespace Phil\AccessibilityInfoBundle\Infrastructure\Http;

use Phil\AccessibilityInfoBundle\Application\AccessNeedsVault;
use Phil\AccessibilityInfoBundle\Application\OrganizerReport;
use Phil\AccessibilityInfoBundle\Domain\Contract\InfoStore;
use Phil\AccessibilityInfoBundle\Domain\ValueObject\InfoKey;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Twig\Environment;

/**
 * The page of the organisers: the gaps of the information, and the access needs the participants declared, opened
 * only once Symfony Security grants the configured attribute on the key. Without Symfony Security, nobody is granted.
 */
final readonly class OrganizerController
{
    public const string ROUTE = 'phil_accessibility_info_organizer';

    public const string TEMPLATE = '@PhilAccessibilityInfo/organizer.html.twig';

    public function __construct(
        private InfoStore $infos,
        private ?AccessNeedsVault $vault,
        private Environment $twig,
        private string $layout,
        private string $attribute,
        private ?AuthorizationCheckerInterface $authorization,
    ) {
    }

    public function __invoke(string $key): Response
    {
        $infoKey = InfoKey::of($key);

        if (!$this->authorization instanceof AuthorizationCheckerInterface) {
            throw new AccessDeniedHttpException('The organiser page needs Symfony Security.');
        }

        // Checked before the information is looked up: a refusal does not tell whether the key exists.
        if (!$this->authorization->isGranted($this->attribute, $infoKey->value)) {
            throw new AccessDeniedException();
        }

        $info = $this->infos->find($infoKey) ?? throw new NotFoundHttpException('No accessibility information has this key.');

        $html = $this->twig->render(self::TEMPLATE, [
            'layout' => $this->layout,
            'info' => $info,
            'needs_enabled' => $this->vault instanceof AccessNeedsVault,
            'report' => OrganizerReport::of($info, $this->vault?->all($infoKey) ?? []),
        ]);

        // The declared needs are personal data: no cache keeps them.
        return new Response($html, Response::HTTP_OK, ['Cache-Control' => 'no-store, private']);
    }
}
