<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Action;

use DateTimeImmutable;
use Override;
use Phil\ContentBundle\Application\Publication\Publication;
use Phil\ContentBundle\Domain\Content\ContentRoot;
use Phil\ContentBundle\Domain\Repository\ContentRootRepository;
use Phil\ContentExpiry\Contract\ContentFacts;
use Phil\ContentExpiry\Contract\ContentInspector;
use Phil\ContentExpiry\Contract\ExpiryAction;
use Phil\ContentExpiry\Contract\ExpiryStore;
use Phil\ContentExpiry\Exception\ActionRefused;
use Phil\ContentExpiry\Internal\Instant;
use Phil\ContentExpiry\Internal\Text;
use Phil\ContentExpiry\Record\ExpiryRecord;
use Phil\TrashBundle\Application\Trash;
use Phil\TrashBundle\Domain\Exception\TrashException;
use Psr\Clock\ClockInterface;

/**
 * Moves the content to the trash of phil/trash-bundle, by the `TrashHandler` the application wrote for its kind. It takes
 * every language with it: it is refused while another one is still online, waits for the end of its embargo or has a draft.
 */
final readonly class TrashContent implements ExpiryAction
{
    public const string NAME = 'trash';

    public function __construct(
        private Trash $trash,
        private ContentRootRepository $roots,
        private ContentInspector $inspector,
        private ExpiryStore $store,
        private ClockInterface $clock,
    ) {
    }

    #[Override]
    public function name(): string
    {
        return self::NAME;
    }

    #[Override]
    public function hides(): bool
    {
        return true;
    }

    #[Override]
    public function apply(Publication $publication, ?string $target): void
    {
        $root = $this->roots->find($publication->reference);

        if (!$root instanceof ContentRoot) {
            return;
        }

        $now = Instant::of($this->clock->now());

        foreach ($this->inspector->languagesOf($publication->reference) as $language) {
            if (!$language->locale->equals($publication->locale) && $this->isNeeded($language, $now)) {
                throw ActionRefused::because(\sprintf('%s is still online, under embargo or has a draft, and the trash would take it too.', Text::name($language)));
            }
        }

        try {
            $this->trash->trash($root);
        } catch (TrashException $trashException) {
            throw ActionRefused::because($trashException->getMessage());
        }
    }

    /**
     * A language whose own date has sent it to the trash too is not, draft included: whichever comes first takes both.
     */
    private function isNeeded(Publication $language, DateTimeImmutable $now): bool
    {
        $record = $this->store->find($language) ?? new ExpiryRecord($language);
        $facts = $this->inspector->inspect($language);

        return ($record->visibleFrom instanceof DateTimeImmutable && $record->visibleFrom > $now)
            || ($facts instanceof ContentFacts && ($facts->isOnline() || $facts->hasDraft) && (self::NAME !== $record->action || !$record->isExpiryDue($now)));
    }
}
