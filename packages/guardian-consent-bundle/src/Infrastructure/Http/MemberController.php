<?php

declare(strict_types=1);

namespace Phil\GuardianConsentBundle\Infrastructure\Http;

use Phil\GuardianConsent\ConsentStatus;
use Phil\GuardianConsent\Exception\ConsentNotRequired;
use Phil\GuardianConsent\Exception\InvalidConsent;
use Phil\GuardianConsent\Feature;
use Phil\GuardianConsent\Guardian;
use Phil\GuardianConsent\GuardianConsent;
use Phil\GuardianConsent\MemberId;
use Phil\GuardianConsent\NoticeVersion;
use Phil\GuardianConsentBundle\Application\Contract\CurrentMember;
use Phil\GuardianConsentBundle\Application\Contract\GuardianIdentifiers;
use Phil\GuardianConsentBundle\Application\FeatureCatalog;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * The member's two pages, plain forms that work without JavaScript: below the age of consent, the request sent to the
 * holder of parental authority, by address, for the features chosen; from it, the member's own choices.
 *
 * The library decides every rule; a refusal is shown on the form, kept as it was typed. A visitor is sent to sign in
 * by Symfony Security.
 */
final readonly class MemberController
{
    public const string REQUEST_FORM = 'phil_guardian_consent_request';

    public const string REQUEST = 'phil_guardian_consent_request_send';

    public const string HANDOVER_FORM = 'phil_guardian_consent_handover';

    public const string HANDOVER = 'phil_guardian_consent_handover_save';

    public function __construct(
        private GuardianConsent $consent,
        private FeatureCatalog $catalog,
        private NoticeVersion $notice,
        private CurrentMember $members,
        private GuardianIdentifiers $guardians,
        private FormGuard $guard,
        private Pages $pages,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function requestForm(Request $request): Response
    {
        $member = $this->member();

        return $this->requestPage($member, $request->query->has('sent') ? 'request.sent' : null);
    }

    public function request(Request $request): Response
    {
        $member = $this->member();
        $email = trim($request->request->getString('guardian_email'));
        $chosen = TickedFeatures::of($request);

        if (!$this->guard->isTrusted($request->request->getString('_token'))) {
            return $this->requestPage($member, null, 'refused.untrusted', $email, $chosen);
        }

        try {
            $this->consent->request($member, new Guardian($this->guardians->of($email), $email), $this->catalog->pick($chosen), $this->notice);
        } catch (ConsentNotRequired) {
            return $this->requestPage($member, null, 'refused.not_required', $email, $chosen, Response::HTTP_CONFLICT);
        } catch (InvalidConsent) {
            return $this->requestPage($member, null, 'refused.request', $email, $chosen);
        }

        return new RedirectResponse($this->urls->generate(self::REQUEST_FORM, ['sent' => 1]), Response::HTTP_SEE_OTHER);
    }

    public function handoverForm(Request $request): Response
    {
        $member = $this->member();

        return $this->handoverPage($member, $request->query->has('saved') ? 'handover.saved' : null);
    }

    public function handOver(Request $request): Response
    {
        $member = $this->member();
        $chosen = TickedFeatures::of($request);

        if (!$this->guard->isTrusted($request->request->getString('_token'))) {
            return $this->handoverPage($member, null, 'refused.untrusted', $chosen);
        }

        // A template of the application's own may post no version: the choices are then taken as they come.
        if ($request->request->has('notice') && $this->notice->value !== ($request->request->all()['notice'] ?? null)) {
            return $this->handoverPage($member, null, 'refused.notice_changed', $chosen);
        }

        try {
            $this->consent->handOver($member, $this->catalog->pick($chosen), $this->notice);
        } catch (ConsentNotRequired) {
            return $this->handoverPage($member, null, 'refused.not_reached', $chosen, Response::HTTP_CONFLICT);
        } catch (InvalidConsent) {
            return $this->handoverPage($member, null, 'refused.handover', $chosen);
        }

        return new RedirectResponse($this->urls->generate(self::HANDOVER_FORM, ['saved' => 1]), Response::HTTP_SEE_OTHER);
    }

    /**
     * @throws AccessDeniedException when nobody is signed in
     */
    private function member(): MemberId
    {
        return $this->members->current() ?? throw new AccessDeniedException();
    }

    /**
     * @param list<string>|null $chosen the features ticked, as posted; null to show where each stands
     */
    private function requestPage(MemberId $member, ?string $done, ?string $refusal = null, string $email = '', ?array $chosen = null, int $status = Response::HTTP_UNPROCESSABLE_ENTITY): Response
    {
        return $this->pages->render('request', [
            'features' => $this->features($member, $chosen, ConsentStatus::Pending),
            'guardian_email' => $email,
            'done' => $done,
            'refusal' => $refusal,
            'notice' => $this->notice->value,
            'token' => $this->guard->token(),
        ], null === $refusal ? Response::HTTP_OK : $status);
    }

    /**
     * @param list<string>|null $chosen the features ticked, as posted; null to show where each stands
     */
    private function handoverPage(MemberId $member, ?string $done, ?string $refusal = null, ?array $chosen = null, int $status = Response::HTTP_UNPROCESSABLE_ENTITY): Response
    {
        return $this->pages->render('handover', [
            'features' => $this->features($member, $chosen, ConsentStatus::Granted),
            'done' => $done,
            'refusal' => $refusal,
            'notice' => $this->notice->value,
            'token' => $this->guard->token(),
        ], null === $refusal ? Response::HTTP_OK : $status);
    }

    /**
     * Each feature of the catalog, where it stands, and whether its box is ticked: as posted, or else when it stands
     * as `$ticked` says.
     *
     * @param list<string>|null $chosen
     *
     * @return list<array{name: string, label: string, status: string, checked: bool}>
     */
    private function features(MemberId $member, ?array $chosen, ConsentStatus $ticked): array
    {
        return array_map(function (Feature $feature) use ($member, $chosen, $ticked): array {
            $status = $this->consent->status($member, $feature);

            return [
                'name' => $feature->name,
                'label' => $this->catalog->labels[$feature->name],
                'status' => $status->value,
                'checked' => null === $chosen ? $ticked === $status : \in_array($feature->name, $chosen, true),
            ];
        }, $this->catalog->all());
    }
}
