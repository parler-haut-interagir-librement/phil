<?php

declare(strict_types=1);

namespace Phil\UserListsBundle\Tests\Unit\Infrastructure;

use Phil\UserLists\ListDefinition;
use Phil\UserLists\Visibility;
use Phil\UserListsBundle\Infrastructure\Twig\UserListsExtension;
use Phil\UserListsBundle\Tests\Unit\Fixture\Stage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Extension\AttributeExtension;
use Twig\Loader\ArrayLoader;
use Twig\RuntimeLoader\FactoryRuntimeLoader;

#[CoversClass(UserListsExtension::class)]
final class UserListsExtensionTest extends TestCase
{
    public function testOnlyTheSharedListsOfAMember(): void
    {
        $stage = new Stage();
        $stage->list('ada', 'Private');
        $stage->list('ada', new ListDefinition('Shared', visibility: Visibility::Shared));
        $stage->list('bob', new ListDefinition('His', visibility: Visibility::Shared));

        $twig = new Environment(new ArrayLoader(['profile' => '{% for list in user_lists_shared("ada") %}[{{ list.definition.title }}]{% endfor %}']), ['strict_variables' => true]);
        $twig->addExtension(new AttributeExtension(UserListsExtension::class));
        $twig->addRuntimeLoader(new FactoryRuntimeLoader([UserListsExtension::class => static fn (): UserListsExtension => new UserListsExtension($stage->lists)]));

        self::assertSame('[Shared]', $twig->render('profile'));
    }
}
