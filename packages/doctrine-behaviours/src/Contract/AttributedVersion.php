<?php

declare(strict_types=1);

namespace Phil\DoctrineBehaviours\Contract;

/**
 * A `Versionable` record that knows who wrote the version being worked on: `Versions::revise()` names them in
 * `created_by`, where the blame names whoever is signed in as the version is frozen.
 */
interface AttributedVersion extends Versionable
{
    /**
     * Who wrote the state `versionedState()` gives, in at most 320 characters, or null when nobody known did.
     */
    public function versionAuthor(): ?string;
}
