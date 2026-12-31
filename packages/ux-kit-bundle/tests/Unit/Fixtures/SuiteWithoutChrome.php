<?php

declare(strict_types=1);

namespace Phil\UxKitBundle\Tests\Unit\Fixtures;

use LogicException;
use Override;
use Phil\UxKitBundle\Test\BrowserTestCase;
use Phil\UxKitBundle\Test\RecipesPage;

/**
 * A browser suite that never comes to its page; abstract, so that PHPUnit does not run it.
 */
abstract class SuiteWithoutChrome extends BrowserTestCase
{
    #[Override]
    protected static function recipesPage(): RecipesPage
    {
        throw new LogicException('Without Chrome, no page is written.');
    }
}
