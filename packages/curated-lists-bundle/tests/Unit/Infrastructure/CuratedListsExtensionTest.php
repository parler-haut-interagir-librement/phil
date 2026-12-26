<?php

declare(strict_types=1);

namespace Phil\CuratedListsBundle\Tests\Unit\Infrastructure;

use Phil\CuratedLists\Access;
use Phil\CuratedLists\ListDefinition;
use Phil\CuratedListsBundle\Infrastructure\Twig\CuratedListsExtension;
use Phil\CuratedListsBundle\Tests\Unit\Fixture\Stage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Extension\AttributeExtension;
use Twig\Loader\ArrayLoader;
use Twig\RuntimeLoader\FactoryRuntimeLoader;

#[CoversClass(CuratedListsExtension::class)]
final class CuratedListsExtensionTest extends TestCase
{
    #[TestWith(['curated_lists_containing("game", "chess")', '[Closed][Open]'])]
    #[TestWith(['curated_lists_containing("game", "chess", "ada")', '[Private][Closed][Open]'])]
    #[TestWith(['curated_lists_containing("game", "chess", "dan")', '[Closed][Open]'])]
    #[TestWith(['curated_lists_containing("book", "chess", "ada")', ''])]
    #[TestWith(['curated_lists_public_of("ada")', '[Closed][Empty]'])]
    public function testTheListsATemplateShows(string $function, string $expected): void
    {
        $stage = new Stage();
        $stage->list('ada', 'Private', 'chess');
        $stage->list('ada', new ListDefinition('Closed', '', Access::Closed), 'chess');
        $stage->list('ada', new ListDefinition('Empty', '', Access::Open));
        $stage->list('bob', new ListDefinition('Open', '', Access::Open), 'chess');

        $twig = new Environment(new ArrayLoader(['page' => \sprintf('{%% for list in %s %%}[{{ list.definition.title }}]{%% endfor %%}', $function)]), ['strict_variables' => true]);
        $twig->addExtension(new AttributeExtension(CuratedListsExtension::class));
        $twig->addRuntimeLoader(new FactoryRuntimeLoader([CuratedListsExtension::class => static fn (): CuratedListsExtension => new CuratedListsExtension($stage->lists)]));

        self::assertSame($expected, $twig->render('page'));
    }
}
