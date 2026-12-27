<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Domain\ValueObject;

use DateTimeImmutable;
use DateTimeZone;
use Phil\ActivitypubBundle\Domain\ActivityType;
use Phil\ActivitypubBundle\Domain\Exception\InvalidDocument;
use Phil\ActivitypubBundle\Domain\NoteType;

/**
 * A text of the Fediverse: a message, an article or a reply, of the site or of another server.
 *
 * The content is HTML. That of another server is a stranger's: clean it with symfony/html-sanitizer before showing it.
 * The name and the summary are plain text.
 */
final readonly class Note
{
    public const int MAX_NAME_LENGTH = 500;

    /**
     * @param ?string               $summary  the content warning, as Mastodon shows it
     * @param ?Address              $audience the group the text is written in, as Lemmy and Mbin name it
     * @param list<string>          $to
     * @param list<string>          $cc
     * @param array<string, string> $mentions the handle, `@name@host`, by the address of its actor
     * @param ?string               $locale   a BCP 47 tag
     */
    public function __construct(
        public Address $id,
        public Address $author,
        public NoteType $type,
        public string $content,
        public DateTimeImmutable $published,
        public ?string $name = null,
        public ?string $summary = null,
        public ?Address $url = null,
        public ?Address $inReplyTo = null,
        public ?Address $audience = null,
        public array $to = [Activity::PUBLIC],
        public array $cc = [],
        public array $mentions = [],
        public ?string $locale = null,
        public ?DateTimeImmutable $updated = null,
    ) {
    }

    /**
     * The text a Create or an Update carries; null when it carries something else, a poll or an event.
     *
     * @throws InvalidDocument when the text is malformed, or its author is not the actor of the activity
     */
    public static function fromActivity(Activity $activity, DateTimeImmutable $now): ?self
    {
        $type = \in_array($activity->type, [ActivityType::Create, ActivityType::Update], true) ? NoteType::tryFrom($activity->objectType() ?? '') : null;

        if (null === $type || !\is_array($activity->object)) {
            return null;
        }

        $object = $activity->object;
        $id = Document::address($object, 'id');

        // A server speaks for its own objects only: an id elsewhere would take the place of another's text.
        if ($id->host !== $activity->actor->host || !Document::address($object, 'attributedTo')->equals($activity->actor)) {
            throw InvalidDocument::missing('attributedTo');
        }

        return new self(
            $id,
            $activity->actor,
            $type,
            self::text($object, 'content') ?? '',
            Document::instant($object, 'published') ?? $now,
            self::shortText($object, 'name'),
            self::shortText($object, 'summary'),
            \is_string($object['url'] ?? null) ? Address::of($object['url'], 'url') : null,
            isset($object['inReplyTo']) ? Document::address($object, 'inReplyTo') : null,
            \is_string($object['audience'] ?? null) ? Address::of($object['audience'], 'audience') : null,
            Document::audience($object, 'to'),
            Document::audience($object, 'cc'),
            self::mentionsOf($object),
            updated: Document::instant($object, 'updated'),
        );
    }

    public function isPublic(): bool
    {
        return \in_array(Activity::PUBLIC, $this->to, true) || \in_array(Activity::PUBLIC, $this->cc, true);
    }

    /**
     * @return array<string, mixed>
     */
    public function toJsonLd(): array
    {
        $tags = [];

        foreach ($this->mentions as $href => $handle) {
            $tags[] = ['type' => 'Mention', 'href' => $href, 'name' => $handle];
        }

        return array_filter([
            'id' => $this->id->value,
            'type' => $this->type->value,
            'attributedTo' => $this->author->value,
            'name' => $this->name,
            'summary' => $this->summary,
            'sensitive' => null === $this->summary ? null : true,
            'content' => $this->content,
            'contentMap' => null === $this->locale ? null : [$this->locale => $this->content],
            'mediaType' => 'text/html',
            'url' => $this->url?->value,
            'inReplyTo' => $this->inReplyTo?->value,
            'audience' => $this->audience?->value,
            'published' => $this->date($this->published),
            'updated' => $this->updated instanceof DateTimeImmutable ? $this->date($this->updated) : null,
            'to' => $this->to,
            'cc' => $this->cc,
            'tag' => $tags,
        ], static fn (mixed $value): bool => null !== $value && [] !== $value);
    }

    private function date(DateTimeImmutable $date): string
    {
        return $date->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
    }

    /**
     * @param array<array-key, mixed> $object
     */
    private static function text(array $object, string $property): ?string
    {
        $value = $object[$property] ?? null;

        return \is_string($value) && '' !== $value ? $value : null;
    }

    /**
     * @param array<array-key, mixed> $object
     */
    private static function shortText(array $object, string $property): ?string
    {
        $value = self::text($object, $property);

        return null === $value ? null : mb_substr($value, 0, self::MAX_NAME_LENGTH);
    }

    /**
     * @param array<array-key, mixed> $object
     *
     * @return array<string, string>
     */
    private static function mentionsOf(array $object): array
    {
        $mentions = [];

        foreach (\is_array($object['tag'] ?? null) ? $object['tag'] : [] as $tag) {
            if (\is_array($tag) && 'Mention' === ($tag['type'] ?? null) && \is_string($tag['href'] ?? null) && \is_string($tag['name'] ?? null)) {
                try {
                    $mentions[Address::of($tag['href'], 'href')->value] = $tag['name'];
                } catch (InvalidDocument) {
                    // An application makes a link of it: `javascript:` and the like are left out.
                }
            }
        }

        return $mentions;
    }
}
