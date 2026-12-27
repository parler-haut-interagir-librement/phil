<?php

declare(strict_types=1);

namespace Phil\LocaleBundle\Tests\Functional\App;

use Phil\LocaleBundle\Domain\Event\LocaleChosen;
use Throwable;

/**
 * What the application is told of the choices; it fails when the test asks for it.
 */
final class ChoiceListener
{
    /** @var list<array{string, ?string}> the locale and the account of each */
    public array $chosen = [];

    public ?Throwable $failure = null;

    public function __invoke(LocaleChosen $event): void
    {
        $this->chosen[] = [$event->locale->value, $event->account];

        if ($this->failure instanceof Throwable) {
            throw $this->failure;
        }
    }
}
