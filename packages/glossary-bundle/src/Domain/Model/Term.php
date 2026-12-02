<?php

declare(strict_types=1);

namespace Phil\GlossaryBundle\Domain\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Phil\GlossaryBundle\Domain\ValueObject\GlossaryEntry;
use Phil\GlossaryBundle\Domain\ValueObject\GlossaryScope;
use Phil\GlossaryBundle\Domain\ValueObject\Spelling;
use Symfony\Component\Uid\Ulid;

/**
 * One term of a glossary, kept in a row: its scope, its entry, and when it last changed. A term keeps its glossary,
 * locale and identifier; `revise()` replaces its entry, slug included.
 */
#[ORM\Entity]
#[ORM\Table(name: self::TABLE)]
#[ORM\UniqueConstraint(columns: ['glossary', 'locale', 'slug'])]
final class Term
{
    /** The table, whose `phil_glossary` prefix the configuration may change. */
    public const string TABLE = 'phil_glossary_term';

    #[ORM\Id]
    #[ORM\Column(name: 'id', length: 26, options: ['fixed' => true])]
    private string $id;

    #[ORM\Column(name: 'glossary', length: GlossaryScope::GLOSSARY_LENGTH)]
    private string $glossary;

    #[ORM\Column(name: 'locale', length: GlossaryScope::LOCALE_LENGTH)]
    private string $locale;

    #[ORM\Column(name: 'slug', length: 100)]
    private string $slug;

    #[ORM\Column(name: 'label', length: 480)]
    private string $label;

    #[ORM\Column(name: 'definition', type: 'text')]
    private string $definition;

    /** @var list<string> */
    #[ORM\Column(name: 'forms', type: 'json')]
    private array $forms;

    /** @var list<string> */
    #[ORM\Column(name: 'discouraged', type: 'json')]
    private array $discouraged;

    #[ORM\Column(name: 'expansion', length: 480, nullable: true)]
    private ?string $expansion;

    #[ORM\Column(name: 'case_sensitive')]
    private bool $caseSensitive;

    #[ORM\Column(name: 'auto_link')]
    private bool $autoLink;

    #[ORM\Column(name: 'updated_at', type: 'datetime_immutable')]
    private DateTimeImmutable $updatedAt;

    public function __construct(GlossaryScope $scope, GlossaryEntry $entry, DateTimeImmutable $at)
    {
        $this->id = new Ulid()->toBase32();
        $this->glossary = $scope->glossary;
        $this->locale = $scope->locale;
        $this->revise($entry, $at);
    }

    public function revise(GlossaryEntry $entry, DateTimeImmutable $at): void
    {
        $this->slug = $entry->slug->value;
        $this->label = $entry->label->text;
        $this->definition = $entry->definition;
        $this->forms = array_map(static fn (Spelling $form): string => $form->text, $entry->forms);
        $this->discouraged = array_map(static fn (Spelling $form): string => $form->text, $entry->discouraged);
        $this->expansion = $entry->expansion?->text;
        $this->caseSensitive = $entry->caseSensitive;
        $this->autoLink = $entry->autoLink;
        $this->updatedAt = $at;
    }

    public function id(): string
    {
        return $this->id;
    }

    public function scope(): GlossaryScope
    {
        return GlossaryScope::of($this->glossary, $this->locale);
    }

    public function slug(): string
    {
        return $this->slug;
    }

    /**
     * The entry, read back from the row and checked again.
     */
    public function entry(): GlossaryEntry
    {
        return GlossaryEntry::create($this->slug, $this->label, $this->definition, $this->forms, $this->discouraged, $this->expansion, $this->caseSensitive, $this->autoLink, $this->locale);
    }

    public function updatedAt(): DateTimeImmutable
    {
        return $this->updatedAt;
    }
}
