<?php

declare(strict_types=1);

namespace Phil\ExpensesBundle\Tests\Unit\Domain;

use Phil\ExpensesBundle\Domain\Exception\ExpenseRefused;
use Phil\ExpensesBundle\Domain\Policy\Category;
use Phil\ExpensesBundle\Tests\Unit\Support\Policies;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Category::class)]
final class CategoryTest extends TestCase
{
    public function testACategory(): void
    {
        $category = new Category('travel.local', 'Local travel', 'A-5200', ['GST', 'QST'], Policies::money('0.01'));

        self::assertSame(['travel.local', 'Local travel', 'A-5200', ['GST', 'QST']], [$category->code, $category->label, $category->account, $category->taxes]);
        self::assertSame(1, $category->limit?->minorUnits);
    }

    public function testTheLongestCategory(): void
    {
        $category = new Category(str_repeat('a', 64), str_repeat('é', 255), str_repeat('9', 32), [str_repeat('T', 32)]);

        self::assertSame(64, \strlen($category->code));
        self::assertNull($category->limit);
    }

    /**
     * @return iterable<string, array{callable(): Category, string}>
     */
    public static function wrongCategories(): iterable
    {
        yield 'an uppercase code' => [static fn (): Category => new Category('Meals', 'Meals'), 'the category "Meals" has a code'];
        yield 'an empty code' => [static fn (): Category => new Category('', 'Meals'), 'has a code'];
        yield 'a code too long' => [static fn (): Category => new Category(str_repeat('a', 65), 'Meals'), 'has a code'];
        yield 'a code starting with a dash' => [static fn (): Category => new Category('-meals', 'Meals'), 'has a code'];
        yield 'a code ending with a line' => [static fn (): Category => new Category("meals\n", 'Meals'), 'has a code'];
        yield 'an empty label' => [static fn (): Category => new Category('meals', ' '), 'the category "meals" has a label'];
        yield 'a label too long' => [static fn (): Category => new Category('meals', str_repeat('é', 256)), 'has a label'];
        yield 'an empty account' => [static fn (): Category => new Category('meals', 'Meals', ''), 'the category "meals" has an account'];
        yield 'an account too long' => [static fn (): Category => new Category('meals', 'Meals', str_repeat('9', 33)), 'has an account'];
        yield 'an account starting with a dot' => [static fn (): Category => new Category('meals', 'Meals', '.5100'), 'has an account'];
        yield 'an account ending with a line' => [static fn (): Category => new Category('meals', 'Meals', "5100\n"), 'has an account'];
        yield 'a lowercase tax' => [static fn (): Category => new Category('meals', 'Meals', null, ['GST', 'qst']), 'the category "meals" names its taxes'];
        yield 'a tax ending with a line' => [static fn (): Category => new Category('meals', 'Meals', null, ["GST\n"]), 'names its taxes'];
        yield 'a limit of nothing' => [static fn (): Category => new Category('meals', 'Meals', null, [], Policies::money('0')), 'the category "meals" has a limit above zero'];
        yield 'a negative limit' => [static fn (): Category => new Category('meals', 'Meals', null, [], Policies::money('-1')), 'has a limit above zero'];
    }

    /**
     * @param callable(): Category $category
     */
    #[DataProvider('wrongCategories')]
    public function testAWrongCategoryIsRefused(callable $category, string $message): void
    {
        $this->expectException(ExpenseRefused::class);
        $this->expectExceptionMessageIsOrContains($message);

        $category();
    }
}
