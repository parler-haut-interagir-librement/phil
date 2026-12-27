<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Infrastructure\Translation;

use Closure;
use Override;
use Phil\TranslationBundle\Application\TranslationPolicy;
use Phil\TranslationMemory\LanguageTag;
use Phil\TranslationUi\Application\Contract\PageMode;
use Phil\TranslationUi\Application\MessageDocuments;
use Phil\TranslationUi\Application\PageMarks;
use Phil\TranslationUi\Application\SiteLanguages;
use Symfony\Component\HttpKernel\CacheWarmer\WarmableInterface;
use Symfony\Component\Translation\DataCollectorTranslator;
use Symfony\Component\Translation\MessageCatalogueInterface;
use Symfony\Component\Translation\Translator;
use Symfony\Component\Translation\TranslatorBagInterface;
use Symfony\Contracts\Translation\LocaleAwareInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The translator of the application, which marks each message of a page drawn for a translator who asked to see them. For
 * anybody else, it answers what the decorated translator does.
 */
final readonly class MarkingTranslator implements TranslatorInterface, TranslatorBagInterface, LocaleAwareInterface, WarmableInterface
{
    /**
     * @param Closure(): TranslationPolicy $policy given late: the security of the application may itself need the translator
     */
    public function __construct(
        private TranslatorInterface&TranslatorBagInterface&LocaleAwareInterface $translator,
        private PageMode $mode,
        private PageMarks $marks,
        private MessageDocuments $messages,
        private SiteLanguages $languages,
        private Closure $policy,
    ) {
    }

    /**
     * @param array<mixed> $parameters
     */
    #[Override]
    public function trans(?string $id, array $parameters = [], ?string $domain = null, ?string $locale = null): string
    {
        $text = $this->translator->trans($id ?? '', $parameters, $domain, $locale);

        if (null === $id || '' === trim($text)) {
            return $text;
        }

        $domain ??= 'messages';
        $reference = MessageDocuments::PREFIX.$domain;
        $language = $this->languages->find($locale ?? $this->getLocale());

        // The mode comes last: it opens the session, and a page that opens it is no longer kept by a shared cache.
        if (null === $this->messages->domain($reference) || !$language instanceof LanguageTag || $language->equals($this->messages->sourceLanguage()) || !$this->mode->isOn()) {
            return $text;
        }

        $key = $this->messages->key($domain, $id);

        return null !== $key && ($this->policy)()->canTranslate($reference, $language) ? $this->marks->mark($reference, $language, $key, $text) : $text;
    }

    #[Override]
    public function getLocale(): string
    {
        return $this->translator->getLocale();
    }

    #[Override]
    public function setLocale(string $locale): void
    {
        $this->translator->setLocale($locale);
    }

    #[Override]
    public function getCatalogue(?string $locale = null): MessageCatalogueInterface
    {
        return $this->translator->getCatalogue($locale);
    }

    /**
     * @return array<MessageCatalogueInterface>
     */
    #[Override]
    public function getCatalogues(): array
    {
        return $this->translator->getCatalogues();
    }

    /**
     * @return list<string>
     */
    #[Override]
    public function warmUp(string $cacheDir, ?string $buildDir = null): array
    {
        return $this->translator instanceof WarmableInterface ? array_values($this->translator->warmUp($cacheDir, $buildDir)) : [];
    }

    /**
     * Outside the interfaces, but read by the profiler of Symfony.
     *
     * @return array<array-key, mixed>
     */
    public function getGlobalParameters(): array
    {
        return $this->translator instanceof Translator || $this->translator instanceof DataCollectorTranslator ? $this->translator->getGlobalParameters() : [];
    }
}
