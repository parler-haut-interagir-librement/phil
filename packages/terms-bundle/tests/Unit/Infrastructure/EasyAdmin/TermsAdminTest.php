<?php

declare(strict_types=1);

namespace Phil\TermsBundle\Tests\Unit\Infrastructure\EasyAdmin;

use EasyCorp\Bundle\EasyAdminBundle\Config\Option\EA;
use EasyCorp\Bundle\EasyAdminBundle\Contracts\Context\AdminContextInterface;
use Phil\TermsBundle\Infrastructure\EasyAdmin\TermsAdmin;
use Phil\TermsBundle\Infrastructure\Http\TermsAdminController;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Translation\TranslatableMessage;

#[CoversClass(TermsAdmin::class)]
final class TermsAdminTest extends TestCase
{
    public function testTheMenuItemLinksToTheListOfTheController(): void
    {
        $item = TermsAdmin::menuItem()->getAsDto();

        self::assertEquals(new TranslatableMessage('menu.terms', [], 'phil_terms'), $item->getLabel());
        self::assertSame('fa fa-file-contract', $item->getIcon());
        self::assertSame(TermsAdminController::class, $item->getRouteParameters()[EA::CRUD_CONTROLLER_FQCN] ?? null);
        self::assertSame('list', $item->getRouteParameters()[EA::CRUD_ACTION] ?? null);

        $named = TermsAdmin::menuItem('Legal', null)->getAsDto();
        self::assertSame('Legal', $named->getLabel());
        self::assertNull($named->getIcon());

        self::assertEquals([TermsAdmin::menuItem()], TermsAdmin::menuItems());
    }

    public function testOutsideADashboardTheBundlesRoutesAreUsed(): void
    {
        $request = new Request();
        $request->attributes->set(TermsAdmin::CONTEXT_ATTRIBUTE, new stdClass());

        self::assertNull(TermsAdmin::dashboardRoute($request), 'only an admin context names a dashboard');
        self::assertSame(['list' => 'phil_terms_admin_list', 'publish' => 'phil_terms_admin_publish'], TermsAdmin::routes($request));
    }

    public function testOnADashboardItsRoutesAreUsed(): void
    {
        $context = self::createStub(AdminContextInterface::class);
        $context->method('getDashboardRouteName')->willReturn('back_office');
        $request = new Request();
        $request->attributes->set(TermsAdmin::CONTEXT_ATTRIBUTE, $context);

        self::assertSame('back_office', TermsAdmin::dashboardRoute($request));
        self::assertSame(['list' => 'back_office_terms_list', 'publish' => 'back_office_terms_publish'], TermsAdmin::routes($request));
    }
}
