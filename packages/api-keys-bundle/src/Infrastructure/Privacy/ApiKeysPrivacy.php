<?php

declare(strict_types=1);

namespace Phil\ApiKeysBundle\Infrastructure\Privacy;

use DateTimeInterface;
use Override;
use Phil\ApiKeysBundle\Domain\Contract\OwnerTokens;
use Phil\ApiKeysBundle\Domain\Exception\InvalidTokenValue;
use Phil\ApiKeysBundle\Domain\Model\ApiToken;
use Phil\ApiKeysBundle\Domain\Token\TokenOwner;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\PrivacyBundle\Application\Contract\PersonalDataExporter;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Domain\Subject\ErasureReport;
use Phil\PrivacyBundle\Domain\Subject\ModuleName;

/**
 * The tokens' part of an access or erasure request, the data subject being the member who owns them: the export gives
 * each token with its last use, never the hash of its secret; the erasure deletes them, and none opens the API any
 * more. The tokens of an organisation or of an application stay. Run twice, the erasure reports the same.
 */
final readonly class ApiKeysPrivacy implements PersonalDataExporter, PersonalDataEraser
{
    public const string MODULE = 'api_keys';

    public function __construct(
        private OwnerTokens $tokens,
    ) {
    }

    #[Override]
    public function module(): ModuleName
    {
        return ModuleName::fromString(self::MODULE);
    }

    #[Override]
    public function export(DataSubject $subject): array
    {
        $owner = $this->owner($subject);
        $tokens = $owner instanceof TokenOwner ? array_map(static fn (ApiToken $token): array => [
            'id' => $token->id(),
            'name' => $token->name(),
            'scopes' => $token->scopes(),
            'created_at' => $token->createdAt()->format(DateTimeInterface::ATOM),
            'expires_at' => $token->expiresAt()->format(DateTimeInterface::ATOM),
            'last_used_at' => $token->lastUsedAt()?->format(DateTimeInterface::ATOM),
            'last_used_address' => $token->lastUsedAddress(),
            'revoked_at' => $token->revokedAt()?->format(DateTimeInterface::ATOM),
        ], $this->tokens->allOf($owner)) : [];

        return [] === $tokens ? [] : ['tokens' => $tokens];
    }

    #[Override]
    public function erase(DataSubject $subject): ErasureReport
    {
        $owner = $this->owner($subject);

        if ($owner instanceof TokenOwner) {
            $this->tokens->removeAllOf($owner);
        }

        return ErasureReport::of(self::MODULE, [ApiToken::TABLE => ErasureEffect::Deleted]);
    }

    private function owner(DataSubject $subject): ?TokenOwner
    {
        try {
            return TokenOwner::user($subject->value);
        } catch (InvalidTokenValue) {
            return null;
        }
    }
}
