<?php

declare(strict_types=1);

namespace Phil\OrganizationsBundle\Application\Contract;

use Phil\OrganizationsBundle\Application\ActiveChoice;

/**
 * Where the active organization of the person using the application is kept between two requests.
 */
interface ActiveChoiceStore
{
    public function read(): ?ActiveChoice;

    public function write(ActiveChoice $choice): void;

    public function forget(): void;
}
