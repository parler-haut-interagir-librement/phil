<?php

declare(strict_types=1);

namespace Phil\DddBundle\Tests\Unit\Application\Maker;

use InvalidArgumentException;
use Phil\DddBundle\Application\Maker\DddSkeleton;
use Phil\DddBundle\Application\Maker\SkeletonFile;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(DddSkeleton::class)]
#[CoversClass(SkeletonFile::class)]
final class DddSkeletonTest extends TestCase
{
    public function testAContextIsItsThreeLayersItsDomainFoldersWhatItDisplaysAndItsReadme(): void
    {
        $files = new DddSkeleton()->context('Catalog');

        self::assertSame(
            [
                'src/Catalog/README.md',
                'src/Catalog/Domain/.gitignore',
                'src/Catalog/Domain/Model/.gitignore',
                'src/Catalog/Domain/ValueObject/.gitignore',
                'src/Catalog/Domain/Repository/.gitignore',
                'src/Catalog/Application/.gitignore',
                'src/Catalog/Application/Command/.gitignore',
                'src/Catalog/Application/Handler/.gitignore',
                'src/Catalog/Infrastructure/.gitignore',
                'src/Catalog/Infrastructure/translations/.gitignore',
                'src/Catalog/Infrastructure/assets/.gitignore',
                'src/Catalog/Infrastructure/assets/controllers/catalog/.gitignore',
                'src/Catalog/Infrastructure/templates/.gitignore',
            ],
            array_map(static fn (SkeletonFile $file): string => $file->path, $files),
        );
        self::assertStringStartsWith("# Catalog\n\nThe bounded context Catalog: ", $files[0]->contents);
        self::assertStringContainsString('| `Domain` | `App\Catalog\Domain` |', $files[0]->contents);
        self::assertStringContainsString('| `Infrastructure` | `App\Catalog\Infrastructure` |', $files[0]->contents);
        self::assertStringNotContainsString('{{', $files[0]->contents);
        self::assertSame('', $files[1]->contents);
        self::assertSame('', $files[2]->contents);
        self::assertSame('', $files[3]->contents);
        self::assertSame('', $files[4]->contents);
        self::assertSame('', $files[5]->contents);
        self::assertSame('', $files[6]->contents);
        self::assertSame('', $files[7]->contents);
    }

    public function testAContextHasAQueryFolderOnlyWithAQueryBus(): void
    {
        $path = static fn (SkeletonFile $file): string => $file->path;
        $without = new DddSkeleton()->context('Catalog');
        $with = new DddSkeleton()->context('Catalog', true);

        self::assertSame(['src/Catalog/Application/Query/.gitignore'], array_values(array_diff(array_map($path, $with), array_map($path, $without))));
        self::assertCount(\count($without) + 1, $with);
        self::assertStringNotContainsString('Application\Query', $without[0]->contents);
        self::assertStringContainsString(<<<'MD'
            | `Application\Command` | `App\Catalog\Application\Command` | The commands, sent through the command bus of `phil/ddd-bundle` |
            | `Application\Query` | `App\Catalog\Application\Query` | The queries, asked through the query bus; they read and change nothing |
            | `Application\Handler` | `App\Catalog\Application\Handler` | The handlers, exactly one per message |
            MD, $with[0]->contents);
    }

    public function testTheReadmeNamesTheShapeOfEachFolderOfTheDomain(): void
    {
        $readme = new DddSkeleton()->context('Catalog')[0]->contents;

        self::assertStringContainsString('| `Domain\ValueObject` | `App\Catalog\Domain\ValueObject` | The values of the model, `final readonly`, compared by what they hold |', $readme);
        self::assertStringContainsString('| `Domain\Repository` | `App\Catalog\Domain\Repository` | The ports of the repositories, interfaces named `*RepositoryInterface`;', $readme);
        self::assertStringContainsString('only the interfaces marked
`#[SharedContract]` and the events marked `#[IntegrationEvent]`', $readme);
    }

    public function testTheReadmeMapsTheModelsOfTheDomainByDoctrineAttributes(): void
    {
        $readme = new DddSkeleton()->context('Catalog')[0]->contents;

        self::assertStringContainsString('| `Domain\Model` | `App\Catalog\Domain\Model` | The entities of the model, `final` but not `readonly`, mapped by Doctrine attributes |', $readme);
        self::assertStringContainsString('as `Doctrine\ORM\Mapping` attributes, the only Doctrine the domain', $readme);
        self::assertStringContainsString('`config/packages/doctrine.yaml` maps `src/Catalog/Domain/Model`, with `type: attribute`.', $readme);
        self::assertStringNotContainsString('Persistence', $readme);
    }

    public function testTheReadmeNamesTheTranslationDomainOfTheContext(): void
    {
        $readme = new DddSkeleton()->context('OrderManagement')[0]->contents;

        self::assertStringContainsString('in the `order_management` translation', $readme);
        self::assertStringContainsString('`order_management.en.yaml`, `order_management.fr.xlf`', $readme);
    }

    /**
     * StimulusBundle turns `order_management/preview_controller.js` into `order-management--preview`.
     */
    public function testTheControllersOfAContextHaveAFolderOfItsName(): void
    {
        $files = new DddSkeleton()->context('OrderManagement');

        self::assertContains(
            'src/OrderManagement/Infrastructure/assets/controllers/order_management/.gitignore',
            array_map(static fn (SkeletonFile $file): string => $file->path, $files),
        );
        self::assertStringContainsString('`show.html.twig` is `@OrderManagement/show.html.twig`', $files[0]->contents);
        self::assertStringContainsString("`asset('order_management/images/logo.svg')`", $files[0]->contents);
        self::assertStringContainsString('`order_management/preview_controller.js` is `order-management--preview`', $files[0]->contents);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function translationDomains(): iterable
    {
        yield 'one word' => ['Catalog', 'catalog'];
        yield 'two words' => ['OrderManagement', 'order_management'];
        yield 'an acronym first' => ['ISBNRegistry', 'isbn_registry'];
        yield 'a digit' => ['Order2Line', 'order2_line'];
    }

    #[DataProvider('translationDomains')]
    public function testTheTranslationDomainIsTheContextInSnakeCase(string $context, string $domain): void
    {
        self::assertSame($domain, new DddSkeleton()->translationDomain($context));
    }

    public function testTheTranslationDomainOfABadContextNameIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('The context name "catalog" is not a PascalCase word');

        new DddSkeleton()->translationDomain('catalog');
    }

    public function testAnIdentifierIsItsClassAlone(): void
    {
        $files = new DddSkeleton()->identifier('Catalog', 'Product');

        self::assertCount(1, $files);
        self::assertSame('src/Catalog/Domain/ProductId.php', $files[0]->path);
        self::assertSame(<<<'PHP'
            <?php

            declare(strict_types=1);

            namespace App\Catalog\Domain;

            use Phil\Ddd\Identifier\Identifier;

            /**
             * The identifier of the product aggregate: a UUIDv7, generated by the caller with ProductId::generate().
             */
            final readonly class ProductId extends Identifier
            {
            }

            PHP, $files[0]->contents);
    }

    public function testTheIdSuffixIsNotRepeated(): void
    {
        $skeleton = new DddSkeleton();

        self::assertSame('src/Catalog/Domain/ProductId.php', $skeleton->identifier('Catalog', 'ProductId')[0]->path);
        self::assertSame('src/Catalog/Domain/IdId.php', $skeleton->identifier('Catalog', 'Id')[0]->path);
        self::assertSame('App\Catalog\Domain\ProductId', $skeleton->identifierClass('Catalog', 'ProductId'));
        self::assertSame('App\Catalog\Domain\ProductId', $skeleton->identifierClass('Catalog', 'Product'));
        self::assertSame('App\Catalog\Domain\IdId', $skeleton->identifierClass('Catalog', 'Id'));
        self::assertSame('Zoo\Animals\Domain\LionId', new DddSkeleton('Zoo', 'app')->identifierClass('Animals', 'Lion'));
    }

    public function testACommandIsItsMessageAndItsHandler(): void
    {
        $files = new DddSkeleton()->command('Catalog', 'AddProduct');

        self::assertCount(2, $files);
        self::assertSame('src/Catalog/Application/Command/AddProductCommand.php', $files[0]->path);
        self::assertSame(<<<'PHP'
            <?php

            declare(strict_types=1);

            namespace App\Catalog\Application\Command;

            use Phil\Ddd\Bus\Command;

            /**
             * Add product, through the command bus. A command carries identifiers and scalars only, and returns nothing.
             *
             * @see \App\Catalog\Application\Handler\AddProductHandler
             */
            final readonly class AddProductCommand implements Command
            {
            }

            PHP, $files[0]->contents);
        self::assertSame('src/Catalog/Application/Handler/AddProductHandler.php', $files[1]->path);
        self::assertSame(<<<'PHP'
            <?php

            declare(strict_types=1);

            namespace App\Catalog\Application\Handler;

            use App\Catalog\Application\Command\AddProductCommand;
            use Phil\DddBundle\Application\Attribute\AsCommandHandler;

            /**
             * Handles AddProductCommand, in the transaction of the command bus.
             */
            #[AsCommandHandler]
            final readonly class AddProductHandler
            {
                public function __invoke(AddProductCommand $command): void
                {
                }
            }

            PHP, $files[1]->contents);
    }

    public function testAQueryIsItsMessageAndItsHandler(): void
    {
        $files = new DddSkeleton()->query('Catalog', 'FindProductQuery');

        self::assertSame('src/Catalog/Application/Query/FindProductQuery.php', $files[0]->path);
        self::assertSame(<<<'PHP'
            <?php

            declare(strict_types=1);

            namespace App\Catalog\Application\Query;

            use Phil\Ddd\Bus\Query;

            /**
             * Find product: asked of its handler, directly or through the query bus. Replace null by the type of the answer, here
             * and in the handler.
             *
             * @see \App\Catalog\Application\Handler\FindProductHandler
             *
             * @implements Query<null>
             */
            final readonly class FindProductQuery implements Query
            {
            }

            PHP, $files[0]->contents);
        self::assertSame('src/Catalog/Application/Handler/FindProductHandler.php', $files[1]->path);
        self::assertSame(<<<'PHP'
            <?php

            declare(strict_types=1);

            namespace App\Catalog\Application\Handler;

            use App\Catalog\Application\Query\FindProductQuery;
            use Phil\DddBundle\Application\Attribute\AsQueryHandler;

            /**
             * Answers FindProductQuery: reads a DTO through DBAL or a read repository, without loading an aggregate.
             * A service called directly; on the query bus only when `phil_ddd.query_bus` names one.
             */
            #[AsQueryHandler]
            final readonly class FindProductHandler
            {
                public function __invoke(FindProductQuery $query): null
                {
                    return null;
                }
            }

            PHP, $files[1]->contents);
    }

    public function testAnEventIsADomainEventInTheEventFolder(): void
    {
        $files = new DddSkeleton()->event('Catalog', 'ProductAdded');

        self::assertCount(1, $files);
        self::assertSame('src/Catalog/Domain/Event/ProductAdded.php', $files[0]->path);
        self::assertSame(<<<'PHP'
            <?php

            declare(strict_types=1);

            namespace App\Catalog\Domain\Event;

            use DateTimeImmutable;
            use Phil\Ddd\Event\DomainEvent;

            /**
             * Product added: a fact of the context Catalog, in the past.
             */
            final readonly class ProductAdded implements DomainEvent
            {
                public function __construct(
                    private DateTimeImmutable $occurredAt,
                ) {
                }

                public function occurredAt(): DateTimeImmutable
                {
                    return $this->occurredAt;
                }
            }

            PHP, $files[0]->contents);
    }

    /**
     * The suffix alone is a name: `Command` gives `CommandCommand`, not an empty class name.
     */
    public function testASuffixAloneIsKept(): void
    {
        $skeleton = new DddSkeleton();

        self::assertSame('src/Catalog/Application/Command/CommandCommand.php', $skeleton->command('Catalog', 'Command')[0]->path);
        self::assertSame('src/Catalog/Application/Handler/QueryHandler.php', $skeleton->query('Catalog', 'Query')[1]->path);
    }

    /**
     * Every file written is PHP that parses, whatever the names.
     */
    public function testEveryPhpFileParses(): void
    {
        $skeleton = new DddSkeleton();
        $files = [
            ...$skeleton->identifier('Billing', 'Invoice'),
            ...$skeleton->command('Billing', 'SendInvoice'),
            ...$skeleton->query('Billing', 'CountInvoices'),
            ...$skeleton->event('Billing', 'InvoiceSent'),
        ];

        foreach ($files as $file) {
            self::assertStringEndsWith('.php', $file->path);
            self::assertNotSame([], token_get_all($file->contents, \TOKEN_PARSE), $file->path);
            self::assertStringNotContainsString('{{', $file->contents, $file->path);
        }
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function refusedNames(): iterable
    {
        yield 'lower-case context' => ['catalog', 'Product', 'The context name "catalog" is not a PascalCase word: a capital letter, then letters and digits.'];
        yield 'empty context' => ['', 'Product', 'The context name "" is not a PascalCase word'];
        yield 'namespace in the context' => ['Catalog\Admin', 'Product', 'The context name "Catalog\Admin"'];
        yield 'path in the name' => ['Catalog', '../Product', 'The class name "../Product"'];
        yield 'space in the name' => ['Catalog', 'Add product', 'The class name "Add product"'];
        yield 'empty name' => ['Catalog', '', 'The class name ""'];
        yield 'trailing new line' => ['Catalog', "Product\n", 'The class name "Product'];
        yield 'leading digit' => ['Catalog', '2Product', 'The class name "2Product"'];
    }

    #[DataProvider('refusedNames')]
    public function testABadNameIsRefused(string $context, string $name, string $message): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains($message);

        new DddSkeleton()->command($context, $name);
    }

    public function testABadContextNameIsRefusedByEveryCommand(): void
    {
        $skeleton = new DddSkeleton();

        foreach ([
            static fn (): array => $skeleton->context('catalog'),
            static fn (): array => $skeleton->identifier('catalog', 'Product'),
            static fn (): array => $skeleton->query('catalog', 'FindProduct'),
            static fn (): array => $skeleton->event('catalog', 'ProductAdded'),
            static fn (): string => $skeleton->identifierClass('catalog', 'Product'),
        ] as $call) {
            try {
                $call();
                self::fail('A lower-case context was accepted.');
            } catch (InvalidArgumentException $invalidArgumentException) {
                self::assertStringStartsWith('The context name "catalog"', $invalidArgumentException->getMessage());
            }
        }
    }

    public function testABadEventNameIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('The event name "productAdded"');

        new DddSkeleton()->event('Catalog', 'productAdded');
    }

    public function testAReservedWordCannotNameAClass(): void
    {
        $skeleton = new DddSkeleton();

        try {
            $skeleton->event('Catalog', 'List');
            self::fail('"List" named a class.');
        } catch (InvalidArgumentException $invalidArgumentException) {
            self::assertSame('"List" is a word PHP reserves: it cannot name a class.', $invalidArgumentException->getMessage());
        }

        // A reserved word is a fine context: PHP accepts it as a namespace segment.
        self::assertSame('src/List/Domain/Event/ItemAdded.php', $skeleton->event('List', 'ItemAdded')[0]->path);
        self::assertSame('src/Readonly/Domain/.gitignore', $skeleton->context('Readonly')[1]->path);
    }

    public function testAnIdentifierCannotSpellAReservedWord(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('"VoId" is a word PHP reserves: it cannot name a class.');

        new DddSkeleton()->identifier('Catalog', 'Vo');
    }

    public function testAMissingTemplateIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('The template "DomainEvent.php.tpl" cannot be read.');

        new DddSkeleton(templates: __DIR__.'/missing')->event('Catalog', 'ProductAdded');
    }
}
