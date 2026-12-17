<?php

declare(strict_types=1);

namespace Phil\GuardianConsentBundle\Infrastructure\Http;

use Phil\GuardianConsent\ConsentRequest;
use Phil\GuardianConsent\Exception\ConsentNotRequired;
use Phil\GuardianConsent\Exception\ExpiredRequest;
use Phil\GuardianConsent\Exception\InvalidConsent;
use Phil\GuardianConsent\Exception\InvalidToken;
use Phil\GuardianConsent\Feature;
use Phil\GuardianConsent\GuardianConsent;
use Phil\GuardianConsentBundle\Application\Contract\MemberDirectory;
use Phil\GuardianConsentBundle\Application\FeatureCatalog;
use SensitiveParameter;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The page the holder of parental authority reaches from the emailed link, without an account: the request — the
 * member, the features, the version of the text — and a form to grant some or none. Following the link decides
 * nothing, so that a mail scanner that opens it changes nothing; the form posts the answer.
 *
 * A token malformed, unknown, used or forged gets the same page, so that a guess learns nothing.
 */
final readonly class ConfirmationController
{
    public const string OPEN = 'phil_guardian_consent_open';

    public const string DECIDE = 'phil_guardian_consent_decide';

    public function __construct(
        private GuardianConsent $consent,
        private FeatureCatalog $catalog,
        private MemberDirectory $directory,
        private Pages $pages,
    ) {
    }

    public function open(#[SensitiveParameter] string $token): Response
    {
        return $this->page($token, null, []);
    }

    public function decide(Request $request, #[SensitiveParameter] string $token): Response
    {
        $chosen = TickedFeatures::of($request);

        try {
            $this->consent->decide($token, array_map(static fn (string $name): Feature => new Feature($name), $chosen));
        } catch (InvalidToken) {
            return $this->unavailable('invalid', Response::HTTP_NOT_FOUND);
        } catch (ExpiredRequest) {
            return $this->unavailable('expired', Response::HTTP_GONE);
        } catch (ConsentNotRequired) {
            return $this->unavailable('not_required', Response::HTTP_CONFLICT);
        } catch (InvalidConsent) {
            return $this->page($token, 'refused.answer', $chosen);
        }

        return $this->pages->renderSealed('answered', ['granted' => $chosen]);
    }

    /**
     * @param list<string> $chosen
     */
    private function page(#[SensitiveParameter] string $token, ?string $refusal, array $chosen): Response
    {
        try {
            $request = $this->consent->open($token);
        } catch (InvalidToken) {
            return $this->unavailable('invalid', Response::HTTP_NOT_FOUND);
        } catch (ExpiredRequest) {
            return $this->unavailable('expired', Response::HTTP_GONE);
        }

        return $this->pages->renderSealed('confirm', [
            'token' => $token,
            'member_name' => $this->directory->nameOf($request->member),
            'features' => $this->features($request, $chosen),
            'notice' => $request->notice->value,
            'expires_at' => $request->expiresAt,
            'refusal' => $refusal,
        ], null === $refusal ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    /**
     * The features of the request, labelled as the catalog does, or by their name for one it no longer offers.
     *
     * @param list<string> $chosen
     *
     * @return list<array{name: string, label: string, checked: bool}>
     */
    private function features(ConsentRequest $request, array $chosen): array
    {
        return array_map(fn (Feature $feature): array => [
            'name' => $feature->name,
            'label' => $this->catalog->labels[$feature->name] ?? $feature->name,
            'checked' => \in_array($feature->name, $chosen, true),
        ], $request->features);
    }

    private function unavailable(string $reason, int $status): Response
    {
        return $this->pages->renderSealed('unavailable', ['reason' => $reason], $status);
    }
}
