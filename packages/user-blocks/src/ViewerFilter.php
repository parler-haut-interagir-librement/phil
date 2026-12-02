<?php

declare(strict_types=1);

namespace Phil\UserBlocks;

use DateTimeImmutable;

/**
 * One member's restrictions and keyword filters, compiled once to judge many pieces of content: a page of a feed, a
 * thread, a batch of notifications.
 *
 * It holds the measures active when it was compiled. Build one per member and per request; never keep it in a service,
 * where it would outlive the request and the measures it read.
 *
 * Judging a piece of content costs a lookup for its author and each group, one per label of each domain, and one
 * regular expression per keyword filter of the context: bounded by the limits of `Content`, `FilterDefinition` and
 * `UserBlocks`.
 */
final readonly class ViewerFilter
{
    /**
     * @param array<string, bool>                $members by member: true when hidden, false when only muted
     * @param array<string, bool>                $groups  by group: true when hidden, false when only muted
     * @param array<string, bool>                $domains by domain: true when hidden, false when only muted
     * @param array<string, list<KeywordFilter>> $filters by context
     */
    private function __construct(
        public string $viewer,
        private array $members,
        private array $groups,
        private array $domains,
        private array $filters,
    ) {
    }

    /**
     * @param iterable<Restriction>   $restrictions the viewer's; those of others, and those no longer active, are left out
     * @param iterable<KeywordFilter> $filters      the viewer's; those of others, and those no longer active, are left out
     */
    public static function compile(string $viewer, iterable $restrictions, iterable $filters, DateTimeImmutable $now): self
    {
        $viewer = Identifier::member($viewer);
        $by = [TargetKind::Member->value => [], TargetKind::Group->value => [], TargetKind::Domain->value => []];

        foreach ($restrictions as $restriction) {
            if ($restriction->owner === $viewer && $restriction->isActiveAt($now)) {
                $by[$restriction->target->kind->value][$restriction->target->value] = $restriction->level->hides();
            }
        }

        $byContext = [];

        foreach ($filters as $filter) {
            if ($filter->owner === $viewer && $filter->isActiveAt($now)) {
                foreach ($filter->definition->contexts as $context) {
                    $byContext[$context->value][] = $filter;
                }
            }
        }

        return new self($viewer, $by[TargetKind::Member->value], $by[TargetKind::Group->value], $by[TargetKind::Domain->value], $byContext);
    }

    /**
     * Whether the viewer has no active measure and no active filter: every piece of content shows as it is.
     */
    public function isEmpty(): bool
    {
        return [] === $this->members && [] === $this->groups && [] === $this->domains && [] === $this->filters;
    }

    /**
     * How the viewer sees the content in that context. Their own content always shows. An ignored author, group or
     * domain hides it first; then a hiding filter of the context; then the warning filters of the context, all named.
     */
    public function decide(Content $content, Context $context): Verdict
    {
        if ($content->author === $this->viewer) {
            return Verdict::show();
        }

        $because = $this->measureOn($content, true);

        if ($because instanceof HiddenBecause) {
            return Verdict::hide($because);
        }

        $warnings = [];

        foreach ($this->filters[$context->value] ?? [] as $filter) {
            if (!$filter->matches($content->text)) {
                continue;
            }

            if (FilterAction::Hide === $filter->definition->action) {
                return Verdict::hide(HiddenBecause::Keyword, $filter->definition->title);
            }

            $warnings[] = $filter->definition->title;
        }

        return [] === $warnings ? Verdict::show() : Verdict::warn($warnings);
    }

    /**
     * Whether the viewer is notified of the content: not when they mute, ignore or block its author, its group or one of
     * its domains, nor when a hiding filter of the notifications matches it.
     */
    public function notifies(Content $content): bool
    {
        if ($this->measureOn($content, false) instanceof HiddenBecause) {
            return false;
        }

        foreach ($this->filters[Context::Notifications->value] ?? [] as $filter) {
            if (FilterAction::Hide === $filter->definition->action && $filter->matches($content->text)) {
                return false;
            }
        }

        return true;
    }

    /**
     * The first measure on the content's author, groups or domains, a domain counting for every host under it.
     *
     * @param bool $hiding whether only the measures that hide count; otherwise every measure does
     */
    private function measureOn(Content $content, bool $hiding): ?HiddenBecause
    {
        if ($this->holds($this->members[$content->author] ?? null, $hiding)) {
            return HiddenBecause::Member;
        }

        foreach ($content->groups as $group) {
            if ($this->holds($this->groups[$group] ?? null, $hiding)) {
                return HiddenBecause::Group;
            }
        }

        foreach ($content->domains as $host) {
            while (true) {
                if ($this->holds($this->domains[$host] ?? null, $hiding)) {
                    return HiddenBecause::Domain;
                }

                $dot = strpos($host, '.');

                if (false === $dot) {
                    break;
                }

                $host = substr($host, $dot + 1);
            }
        }

        return null;
    }

    private function holds(?bool $hides, bool $hiding): bool
    {
        return null !== $hides && ($hides || !$hiding);
    }
}
