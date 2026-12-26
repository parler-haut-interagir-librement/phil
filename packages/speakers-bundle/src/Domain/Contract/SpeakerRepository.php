<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Domain\Contract;

use Closure;
use Phil\Resource\ResourceReference;
use Phil\SpeakersBundle\Domain\Exception\InputRefused;
use Phil\SpeakersBundle\Domain\Exception\NotFound;
use Phil\SpeakersBundle\Domain\Model\Speaker;

/**
 * Where the speakers are kept.
 */
interface SpeakerRepository
{
    /**
     * @throws InputRefused when another speaker has the address or the account
     */
    public function add(Speaker $speaker): void;

    public function get(string $id): ?Speaker;

    /**
     * @param list<string> $ids
     *
     * @return array<string, Speaker> by identifier
     */
    public function many(array $ids): array;

    public function byEmail(string $email): ?Speaker;

    public function byAccount(ResourceReference $account): ?Speaker;

    /**
     * The speakers whose name holds the text, in the order of the names.
     *
     * @return list<Speaker>
     */
    public function search(string $name, int $limit): array;

    /**
     * Reads the speaker under a write lock, changes it and saves it, in one transaction.
     *
     * @param Closure(Speaker): void $change
     *
     * @throws NotFound
     * @throws InputRefused when the change is refused, or another speaker has the address or the account
     */
    public function change(string $id, Closure $change): Speaker;

    public function remove(string $id): bool;
}
