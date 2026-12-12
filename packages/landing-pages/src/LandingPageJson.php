<?php

declare(strict_types=1);

namespace Phil\LandingPages;

use DateTimeImmutable;
use JsonException;
use Phil\LandingPages\Exception\InvalidLandingPage;
use Phil\LandingPages\Exception\UnsupportedSection;
use Phil\LandingPages\Section\Action;
use Phil\LandingPages\Section\Benefit;
use Phil\LandingPages\Section\Benefits;
use Phil\LandingPages\Section\CallToAction;
use Phil\LandingPages\Section\Faq;
use Phil\LandingPages\Section\Form;
use Phil\LandingPages\Section\Hero;
use Phil\LandingPages\Section\Image;
use Phil\LandingPages\Section\Proof;
use Phil\LandingPages\Section\Question;
use Phil\LandingPages\Section\Section;
use Phil\LandingPages\Section\SectionKind;
use Phil\LandingPages\Section\Testimonial;

/**
 * Reads and writes a page as JSON, the form the administration sends and a store keeps. A field the format does not
 * know is refused rather than dropped, so that a mistyped field never loses what the administration wrote.
 */
final readonly class LandingPageJson
{
    /** A page nests a section, its list, an item and an action or an image. */
    private const int DEPTH = 8;

    public function __construct(
        private Limits $limits = new Limits(),
    ) {
    }

    /**
     * @throws InvalidLandingPage
     */
    public function decode(string $json): LandingPage
    {
        if (\strlen($json) > $this->limits->maxDocumentBytes) {
            throw InvalidLandingPage::because(\sprintf('A page has at most %d bytes.', $this->limits->maxDocumentBytes));
        }

        try {
            $data = json_decode($json, true, self::DEPTH, \JSON_THROW_ON_ERROR);
        } catch (JsonException $jsonException) {
            throw InvalidLandingPage::because('A page is JSON: '.$jsonException->getMessage());
        }

        return $this->fromArray($data);
    }

    /**
     * @throws InvalidLandingPage when the page goes past a limit
     * @throws UnsupportedSection when the page holds a section of the application's own
     */
    public function encode(LandingPage $page): string
    {
        $json = json_encode($this->toArray($page), \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE);

        if (\strlen($json) > $this->limits->maxDocumentBytes) {
            throw InvalidLandingPage::because(\sprintf('A page has at most %d bytes.', $this->limits->maxDocumentBytes));
        }

        return $json;
    }

    /**
     * Reads a page decoded from JSON as an array with keys.
     *
     * @throws InvalidLandingPage
     */
    public function fromArray(mixed $data): LandingPage
    {
        $fields = $this->fields($data, 'A page', ['slug', 'title', 'description', 'sections', 'publishedFrom', 'expiresAt', 'noindex', 'afterExpiry', 'campaign']);
        $sections = [];

        foreach ($this->list($fields['sections'] ?? null, 'The sections of a page', $this->limits->maxSections) as $section) {
            $sections[] = $this->section($section);
        }

        $noindex = $fields['noindex'] ?? false;

        if (!\is_bool($noindex)) {
            throw InvalidLandingPage::because('The noindex of a page is true or false.');
        }

        $page = new LandingPage(
            $this->string($fields, 'slug', 'The slug of a page'),
            $this->string($fields, 'title', 'The title of a page'),
            $sections,
            $this->optionalString($fields, 'description', 'The description of a page'),
            new Schedule($this->moment($fields, 'publishedFrom'), $this->moment($fields, 'expiresAt')),
            $noindex,
            $this->optionalString($fields, 'afterExpiry', 'The address an expired page sends to'),
            $this->optionalString($fields, 'campaign', 'The campaign of a page'),
        );
        $this->limits->check($page);

        return $page;
    }

    /**
     * @return array<string, mixed>
     *
     * @throws InvalidLandingPage when the page goes past a limit
     * @throws UnsupportedSection when the page holds a section of the application's own
     */
    public function toArray(LandingPage $page): array
    {
        $this->limits->check($page);

        return array_filter([
            'slug' => $page->slug,
            'title' => $page->title,
            'description' => $page->description,
            'sections' => array_map($this->sectionToArray(...), $page->sections),
            'publishedFrom' => $page->schedule->publishedFrom?->format(\DATE_ATOM),
            'expiresAt' => $page->schedule->expiresAt?->format(\DATE_ATOM),
            'noindex' => $page->noindex ? true : null,
            'afterExpiry' => $page->afterExpiry,
            'campaign' => $page->campaign,
        ], static fn (mixed $value): bool => null !== $value);
    }

    /**
     * @throws InvalidLandingPage
     */
    private function section(mixed $data): Section
    {
        $kind = \is_array($data) && \is_string($data['kind'] ?? null) ? SectionKind::tryFrom($data['kind']) : null;

        return match ($kind) {
            SectionKind::Hero => $this->hero($this->fields($data, 'A hero', ['kind', 'headline', 'lead', 'action', 'image'])),
            SectionKind::Proof => $this->proof($this->fields($data, 'A proof section', ['kind', 'title', 'testimonials'])),
            SectionKind::Benefits => $this->benefits($this->fields($data, 'A benefits section', ['kind', 'title', 'benefits'])),
            SectionKind::CallToAction => $this->callToAction($this->fields($data, 'A call to action', ['kind', 'title', 'note', 'action'])),
            SectionKind::Faq => $this->faq($this->fields($data, 'A questions section', ['kind', 'title', 'questions'])),
            SectionKind::Form => $this->form($this->fields($data, 'A form section', ['kind', 'title', 'form'])),
            null => throw InvalidLandingPage::because(\sprintf('A section has a kind among %s.', implode(', ', array_column(SectionKind::cases(), 'value')))),
        };
    }

    /**
     * @param array<string, mixed> $fields
     *
     * @throws InvalidLandingPage
     */
    private function hero(array $fields): Hero
    {
        return new Hero(
            $this->string($fields, 'headline', 'The headline of a hero'),
            $this->optionalString($fields, 'lead', 'The lead of a hero'),
            null === ($fields['action'] ?? null) ? null : $this->action($fields['action']),
            null === ($fields['image'] ?? null) ? null : $this->image($fields['image']),
        );
    }

    /**
     * @param array<string, mixed> $fields
     *
     * @throws InvalidLandingPage
     */
    private function proof(array $fields): Proof
    {
        $testimonials = [];

        foreach ($this->list($fields['testimonials'] ?? null, 'The testimonials of a proof section', $this->limits->maxItems) as $item) {
            $testimonial = $this->fields($item, 'A testimonial', ['quote', 'author', 'role']);
            $testimonials[] = new Testimonial(
                $this->string($testimonial, 'quote', 'The quote of a testimonial'),
                $this->string($testimonial, 'author', 'The author of a testimonial'),
                $this->optionalString($testimonial, 'role', 'The role of a testimonial author'),
            );
        }

        return new Proof($testimonials, $this->optionalString($fields, 'title', 'The title of a proof section'));
    }

    /**
     * @param array<string, mixed> $fields
     *
     * @throws InvalidLandingPage
     */
    private function benefits(array $fields): Benefits
    {
        $benefits = [];

        foreach ($this->list($fields['benefits'] ?? null, 'The benefits of a benefits section', $this->limits->maxItems) as $item) {
            $benefit = $this->fields($item, 'A benefit', ['title', 'text']);
            $benefits[] = new Benefit(
                $this->string($benefit, 'title', 'The title of a benefit'),
                $this->optionalString($benefit, 'text', 'The text of a benefit'),
            );
        }

        return new Benefits($benefits, $this->optionalString($fields, 'title', 'The title of a benefits section'));
    }

    /**
     * @param array<string, mixed> $fields
     *
     * @throws InvalidLandingPage
     */
    private function callToAction(array $fields): CallToAction
    {
        return new CallToAction(
            $this->action($fields['action'] ?? null),
            $this->optionalString($fields, 'title', 'The title of a call to action'),
            $this->optionalString($fields, 'note', 'The note of a call to action'),
        );
    }

    /**
     * @param array<string, mixed> $fields
     *
     * @throws InvalidLandingPage
     */
    private function faq(array $fields): Faq
    {
        $questions = [];

        foreach ($this->list($fields['questions'] ?? null, 'The questions of a questions section', $this->limits->maxItems) as $item) {
            $question = $this->fields($item, 'A question', ['question', 'answer']);
            $questions[] = new Question(
                $this->string($question, 'question', 'A question'),
                $this->string($question, 'answer', 'The answer to a question'),
            );
        }

        return new Faq($questions, $this->optionalString($fields, 'title', 'The title of a questions section'));
    }

    /**
     * @param array<string, mixed> $fields
     *
     * @throws InvalidLandingPage
     */
    private function form(array $fields): Form
    {
        return new Form(
            $this->string($fields, 'form', 'The handle of a form'),
            $this->optionalString($fields, 'title', 'The title of a form section'),
        );
    }

    /**
     * @throws InvalidLandingPage
     */
    private function action(mixed $data): Action
    {
        $fields = $this->fields($data, 'An action', ['label', 'href']);

        return new Action($this->string($fields, 'label', 'The label of an action'), $this->string($fields, 'href', 'The address of an action'));
    }

    /**
     * @throws InvalidLandingPage
     */
    private function image(mixed $data): Image
    {
        $fields = $this->fields($data, 'An image', ['src', 'alt', 'width', 'height']);

        return new Image(
            $this->string($fields, 'src', 'The address of an image'),
            $this->string($fields, 'alt', 'The text alternative of an image'),
            $this->optionalInt($fields, 'width', 'The width of an image'),
            $this->optionalInt($fields, 'height', 'The height of an image'),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function sectionToArray(Section $section): array
    {
        $fields = match (true) {
            $section instanceof Hero => [
                'headline' => $section->headline,
                'lead' => $section->lead,
                'action' => $section->action instanceof Action ? $this->actionToArray($section->action) : null,
                'image' => $section->image instanceof Image ? array_filter([
                    'src' => $section->image->src,
                    'alt' => $section->image->alt,
                    'width' => $section->image->width,
                    'height' => $section->image->height,
                ], static fn (mixed $value): bool => null !== $value) : null,
            ],
            $section instanceof Proof => [
                'title' => $section->title,
                'testimonials' => array_map(static fn (Testimonial $testimonial): array => array_filter([
                    'quote' => $testimonial->quote,
                    'author' => $testimonial->author,
                    'role' => $testimonial->role,
                ], static fn (mixed $value): bool => null !== $value), $section->testimonials),
            ],
            $section instanceof Benefits => [
                'title' => $section->title,
                'benefits' => array_map(static fn (Benefit $benefit): array => array_filter([
                    'title' => $benefit->title,
                    'text' => $benefit->text,
                ], static fn (mixed $value): bool => null !== $value), $section->benefits),
            ],
            $section instanceof CallToAction => [
                'title' => $section->title,
                'note' => $section->note,
                'action' => $this->actionToArray($section->action),
            ],
            $section instanceof Faq => [
                'title' => $section->title,
                'questions' => array_map(static fn (Question $question): array => [
                    'question' => $question->question,
                    'answer' => $question->answer,
                ], $section->questions),
            ],
            $section instanceof Form => [
                'title' => $section->title,
                'form' => $section->form,
            ],
            default => throw UnsupportedSection::for($section),
        };

        return ['kind' => $section->kind()->value] + array_filter($fields, static fn (mixed $value): bool => null !== $value);
    }

    /**
     * @return array{label: string, href: string}
     */
    private function actionToArray(Action $action): array
    {
        return ['label' => $action->label, 'href' => $action->href];
    }

    /**
     * @param list<string> $known
     *
     * @return array<string, mixed>
     *
     * @throws InvalidLandingPage
     */
    private function fields(mixed $data, string $what, array $known): array
    {
        if (!\is_array($data) || ([] !== $data && array_is_list($data))) {
            throw InvalidLandingPage::because(\sprintf('%s is an object.', $what));
        }

        $unknown = array_diff(array_keys($data), $known);

        if ([] !== $unknown) {
            throw InvalidLandingPage::because(\sprintf('%s has no field "%s".', $what, reset($unknown)));
        }

        /** @var array<string, mixed> $data */
        return $data;
    }

    /**
     * @return list<mixed>
     *
     * @throws InvalidLandingPage
     */
    private function list(mixed $data, string $what, int $max): array
    {
        if (!\is_array($data) || !array_is_list($data)) {
            throw InvalidLandingPage::because(\sprintf('%s are a list.', $what));
        }

        // Checked before the items are read, so that a long list costs nothing to refuse.
        if (\count($data) > $max) {
            throw InvalidLandingPage::because(\sprintf('%s are at most %d.', $what, $max));
        }

        return $data;
    }

    /**
     * @param array<string, mixed> $fields
     *
     * @throws InvalidLandingPage
     */
    private function string(array $fields, string $key, string $what): string
    {
        $value = $fields[$key] ?? null;

        if (!\is_string($value)) {
            throw InvalidLandingPage::because(\sprintf('%s is a string.', $what));
        }

        return $value;
    }

    /**
     * @param array<string, mixed> $fields
     *
     * @throws InvalidLandingPage
     */
    private function optionalString(array $fields, string $key, string $what): ?string
    {
        return null === ($fields[$key] ?? null) ? null : $this->string($fields, $key, $what);
    }

    /**
     * @param array<string, mixed> $fields
     *
     * @throws InvalidLandingPage
     */
    private function optionalInt(array $fields, string $key, string $what): ?int
    {
        $value = $fields[$key] ?? null;

        if (null !== $value && !\is_int($value)) {
            throw InvalidLandingPage::because(\sprintf('%s is a whole number.', $what));
        }

        return $value;
    }

    /**
     * @param array<string, mixed> $fields
     *
     * @throws InvalidLandingPage
     */
    private function moment(array $fields, string $key): ?DateTimeImmutable
    {
        $value = $this->optionalString($fields, $key, \sprintf('The %s of a page', $key));

        if (null === $value) {
            return null;
        }

        $moment = DateTimeImmutable::createFromFormat(\DATE_ATOM, $value);

        // A moment is never read in the server's time zone: the offset is part of the format.
        if (false === $moment || false !== DateTimeImmutable::getLastErrors()) {
            throw InvalidLandingPage::because(\sprintf('The %s of a page is a date and time with its offset, such as 2026-12-01T09:00:00-05:00.', $key));
        }

        return $moment;
    }
}
