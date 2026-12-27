<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Tests\Functional\App;

use Override;
use Phil\TranslationBundle\Application\TranslationPolicy;
use Phil\TranslationMemory\LanguageTag;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * A policy on the roles of the application. It needs the security and, for its own messages, the translator that the page
 * mode decorates.
 */
final readonly class TeamTranslationPolicy implements TranslationPolicy
{
    public function __construct(
        private AuthorizationCheckerInterface $security,
        public TranslatorInterface $translator,
        #[Autowire(param: 'kernel.environment')]
        private string $environment,
    ) {
    }

    #[Override]
    public function canTranslate(string $document, LanguageTag $targetLanguage): bool
    {
        return 'article:secret' !== $document && ($this->isGranted('ROLE_TRANSLATE_'.strtoupper(strtr($targetLanguage->value, '-', '_'))) || $this->isGranted('ROLE_LEAD'));
    }

    #[Override]
    public function canReview(string $document, LanguageTag $targetLanguage): bool
    {
        return $this->isGranted('ROLE_LEAD');
    }

    #[Override]
    public function canEditGlossary(LanguageTag $sourceLanguage, LanguageTag $targetLanguage): bool
    {
        return $this->isGranted('ROLE_LEAD');
    }

    /**
     * The browser suite signs nobody in.
     */
    private function isGranted(string $role): bool
    {
        return 'browser' === $this->environment || $this->security->isGranted($role);
    }
}
