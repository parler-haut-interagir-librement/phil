<?php

declare(strict_types=1);

namespace Phil\ContentTemplatesBundle\Tests\Unit\Infrastructure\Doctrine;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\Index\IndexedColumn;
use Doctrine\DBAL\Schema\Name\UnqualifiedName;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use Override;
use Phil\ContentTemplates\Exception\InvalidSyntax;
use Phil\ContentTemplates\Exception\InvalidTemplate;
use Phil\ContentTemplates\Field;
use Phil\ContentTemplates\Format;
use Phil\ContentTemplates\Purpose;
use Phil\ContentTemplates\Scope;
use Phil\ContentTemplates\Template;
use Phil\ContentTemplates\TemplateLibrary;
use Phil\ContentTemplates\TemplateRenderer;
use Phil\ContentTemplates\Variables;
use Phil\ContentTemplatesBundle\Infrastructure\Doctrine\ContentTemplatesSchemaListener;
use Phil\ContentTemplatesBundle\Infrastructure\Doctrine\ContentTemplateTables;
use Phil\ContentTemplatesBundle\Infrastructure\Doctrine\DbalTemplateStore;
use Phil\ContentTemplatesBundle\Infrastructure\Doctrine\TemplateRow;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Throwable;

#[CoversClass(ContentTemplateTables::class)]
#[CoversClass(DbalTemplateStore::class)]
#[CoversClass(TemplateRow::class)]
#[CoversClass(ContentTemplatesSchemaListener::class)]
final class DbalTemplateStoreTest extends TestCase
{
    private Connection $connection;

    private DbalTemplateStore $store;

    #[Override]
    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);

        foreach (ContentTemplateTables::configure(Schema::editor()->create(), $this->connection->getDatabasePlatform())->toSql($this->connection->getDatabasePlatform()) as $sql) {
            $this->connection->executeStatement($sql);
        }

        $this->store = new DbalTemplateStore($this->connection);
    }

    public function testATemplateIsKeptWithEachOfItsParts(): void
    {
        $template = Template::of(
            'minutes',
            'Minutes « board »',
            Purpose::Content,
            ['en' => 'Time: {{ time }} {{ ticket.subject }}', 'fr_CA' => 'Heure : {{ time }}'],
            [
                Field::text('time', 'Time', 'When it starts', required: true),
                Field::rows('decisions', 'Decisions', [Field::text('decision', 'Decision', 'One line', required: true), Field::text('owner', 'Owner')], 'What was decided', required: true),
            ],
            Scope::container('committee', 'board/2027'),
            Format::Html,
            'One per meeting.',
            ['Who was absent?'],
            Variables::standard()->with('ticket.subject', 'The subject'),
        );

        $this->store->save($template);

        self::assertEquals($template, $this->store->get('minutes'));
        self::assertNull($this->store->get('nope'));
        self::assertSame(
            ['committee:board/2027', 'committee', 'board/2027', 'html', '{"en":"Time: {{ time }} {{ ticket.subject }}","fr_ca":"Heure : {{ time }}"}'],
            array_values((array) $this->connection->fetchAssociative('SELECT scope_key, scope_type, scope_id, format, bodies FROM phil_content_templates')),
        );
    }

    public function testATemplateWithOneBodyAndNothingElse(): void
    {
        $template = Template::of('a', 'A', Purpose::SupportReply, 'Hello', variables: Variables::none());
        $this->store->save($template);

        self::assertEquals($template, $this->store->get('a'));
        self::assertSame(
            ['*', null, null, '{"":"Hello"}', '[]', '[]', '{}'],
            array_values((array) $this->connection->fetchAssociative('SELECT scope_key, scope_type, scope_id, bodies, fields, guides, variables FROM phil_content_templates')),
        );
    }

    public function testSavingATemplateAgainReplacesIt(): void
    {
        $this->store->save(Template::of('a', 'A', Purpose::Content, 'one'));
        $this->store->save(Template::of('a', 'B', Purpose::Content, 'two'));

        self::assertSame('two', $this->store->get('a')?->body());
        self::assertSame(1, $this->connection->fetchOne('SELECT COUNT(*) FROM phil_content_templates'));
    }

    public function testTheTemplatesOfAPurposeInScopes(): void
    {
        $board = Scope::container('committee', 'board');
        $this->store->save(Template::of('b', 'B', Purpose::Content, 'x', scope: $board));
        $this->store->save(Template::of('a', 'A', Purpose::Content, 'x'));
        $this->store->save(Template::of('c', 'C', Purpose::Content, 'x', scope: Scope::container('committee', 'other')));
        $this->store->save(Template::of('d', 'D', Purpose::SupportReply, 'x'));

        $ids = static fn (array $templates): array => array_map(static fn (Template $template): string => $template->id, $templates);

        self::assertSame(['a', 'b'], $ids($this->store->of(Purpose::Content, [$board, Scope::global()])));
        self::assertSame(['a'], $ids($this->store->of(Purpose::Content, [Scope::global()])));
        self::assertSame(['d'], $ids($this->store->of(Purpose::SupportReply, [Scope::global(), $board])));
        self::assertSame([], $this->store->of(Purpose::Content, []));
    }

    public function testATemplateMovedAwayIsNoLongerTheDefaultItWas(): void
    {
        $store = $this->store;
        $book = Scope::container('book', '1');
        $other = Scope::container('book', '2');
        $save = static function (Purpose $purpose, Scope $scope, string $id = 'a') use ($store): void {
            $store->save(Template::of($id, 'A', $purpose, 'x', scope: $scope));
        };
        $save(Purpose::Content, $book);
        $save(Purpose::Content, $book, 'b');
        $store->setDefault($book, Purpose::Content, 'a');
        $store->setDefault($other, Purpose::Content, 'b');

        $save(Purpose::Content, $book);
        self::assertSame('a', $store->defaultOf($book, Purpose::Content), 'saved again where it is');

        $save(Purpose::Content, $other);
        $save(Purpose::Content, $book);
        self::assertNull($store->defaultOf($book, Purpose::Content), 'moved to another container and back');
        self::assertSame('b', $store->defaultOf($other, Purpose::Content), 'the default of another template');

        $store->setDefault($book, Purpose::Content, 'a');
        $save(Purpose::SupportReply, $book);
        $save(Purpose::Content, $book);
        self::assertNull($store->defaultOf($book, Purpose::Content), 'given another purpose and back');
    }

    public function testATemplateOfTheWholeSiteStaysTheDefaultOfTheContainersOfItsPurpose(): void
    {
        $store = $this->store;
        $book = Scope::container('book', '1');
        $save = static function (Purpose $purpose, Scope $scope, string $id = 'a') use ($store): void {
            $store->save(Template::of($id, 'A', $purpose, 'x', scope: $scope));
        };
        $save(Purpose::Content, Scope::global());
        $store->setDefault($book, Purpose::Content, 'a');
        $store->setDefault(Scope::global(), Purpose::Content, 'a');
        $store->setDefault($book, Purpose::SupportReply, 'a');

        $save(Purpose::Content, Scope::global());

        self::assertSame('a', $store->defaultOf($book, Purpose::Content));
        self::assertSame('a', $store->defaultOf(Scope::global(), Purpose::Content));
        self::assertNull($store->defaultOf($book, Purpose::SupportReply));

        $save(Purpose::Content, $book);

        self::assertSame('a', $store->defaultOf($book, Purpose::Content));
        self::assertNull($store->defaultOf(Scope::global(), Purpose::Content));
    }

    public function testTheDefaultsAndRemovingATemplate(): void
    {
        $board = Scope::container('committee', 'board');
        $this->store->save(Template::of('a', 'A', Purpose::Content, 'x'));
        $this->store->save(Template::of('b', 'B', Purpose::Content, 'x'));

        $this->store->setDefault($board, Purpose::Content, 'a');
        $this->store->setDefault(Scope::global(), Purpose::Content, 'a');
        $this->store->setDefault(Scope::global(), Purpose::SupportReply, 'b');
        self::assertSame('a', $this->store->defaultOf($board, Purpose::Content));
        self::assertNull($this->store->defaultOf($board, Purpose::ModerationReply));

        $this->store->setDefault($board, Purpose::Content, 'b');
        self::assertSame('b', $this->store->defaultOf($board, Purpose::Content));

        $this->store->setDefault($board, Purpose::Content, null);
        self::assertNull($this->store->defaultOf($board, Purpose::Content));

        $this->store->remove('a');
        self::assertNull($this->store->get('a'));
        self::assertNull($this->store->defaultOf(Scope::global(), Purpose::Content));
        self::assertSame('b', $this->store->defaultOf(Scope::global(), Purpose::SupportReply));
        self::assertInstanceOf(Template::class, $this->store->get('b'));

        $this->store->remove('nope');
        self::assertSame(1, $this->connection->fetchOne('SELECT COUNT(*) FROM phil_content_templates'));
    }

    public function testTheLibraryWorksOnTheStore(): void
    {
        $library = new TemplateLibrary($this->store, new TemplateRenderer(new MockClock('2026-12-16')));
        $this->store->save(Template::of('ujo', 'Blocks', Purpose::Content, '{"blocks":[{"id":"a","type":"paragraph","data":{"text":"{{ today }}"}}]}', format: Format::Ujo));
        $library->setDefault(Purpose::Content, Scope::global(), 'ujo');

        self::assertSame('ujo', $library->defaultFor(Purpose::Content)?->id);
        self::assertSame('{"blocks":[{"id":"a","type":"paragraph","data":{"text":"2026-12-16"}}]}', $library->use('ujo', Purpose::Content, null)->text);
    }

    /**
     * @return iterable<string, array{array<string, string|null>, Throwable}>
     */
    public static function brokenRows(): iterable
    {
        yield 'no body' => [['bodies' => '{}'], InvalidTemplate::because('the stored template "t" has no body')];
        yield 'not JSON' => [['guides' => '['], InvalidTemplate::because('a stored part of a template is not JSON, or nests too deep')];
        yield 'eight arrays deep' => [['guides' => '[[[[[[[["x"]]]]]]]]'], InvalidTemplate::because('a stored part of a template is not JSON, or nests too deep')];
        yield 'seven arrays deep' => [['guides' => '[[[[[[["x"]]]]]]]'], InvalidTemplate::because('a stored text of a template is not a text')];
        yield 'guides not a list' => [['guides' => '{"a":"Who?"}'], InvalidTemplate::because('a stored list of a template is not a list')];
        yield 'fields not a list' => [['fields' => '{"a":{"name":"a","label":"A"}}'], InvalidTemplate::because('a stored list of a template is not a list')];
        yield 'columns not a list' => [['fields' => '[{"name":"a","label":"A","columns":"c"}]'], InvalidTemplate::because('a stored list of a template is not a list')];
        yield 'locale a number' => [['bodies' => '{"0":"x"}'], InvalidTemplate::because('"0" is not a locale')];
        yield 'container without identifier' => [['scope_type' => 'book', 'scope_id' => null], InvalidTemplate::because('the container identifier is empty, longer than 255 bytes or holds a control character')];
        yield 'unknown purpose' => [['purpose' => 'blog'], InvalidTemplate::because('the stored template "t" has an unknown purpose or format')];
        yield 'unknown format' => [['format' => 'rtf'], InvalidTemplate::because('the stored template "t" has an unknown purpose or format')];
        yield 'bodies not an object' => [['bodies' => '"x"'], InvalidTemplate::because('a stored part of a template is not a list or an object')];
        yield 'body not a text' => [['bodies' => '{"en":1}'], InvalidTemplate::because('a stored text of a template is not a text')];
        yield 'only body not a text' => [['bodies' => '{"":1}'], InvalidTemplate::because('a stored text of a template is not a text')];
        yield 'field without a name' => [['fields' => '[{"label":"A"}]'], InvalidTemplate::because('a stored field has no name or label')];
        yield 'field without a label' => [['fields' => '[{"name":"a"}]'], InvalidTemplate::because('a stored field has no name or label')];
        yield 'field not an object' => [['fields' => '[3]'], InvalidTemplate::because('a stored field has no name or label')];
        yield 'prompt not a text' => [['fields' => '[{"name":"a","label":"A","prompt":3}]'], InvalidTemplate::because('a stored text of a template is not a text')];
        yield 'guide not a text' => [['guides' => '[3]'], InvalidTemplate::because('a stored text of a template is not a text')];
        yield 'variable not a text' => [['variables' => '{"today":3}'], InvalidTemplate::because('a stored text of a template is not a text')];
        yield 'body tightened' => [['bodies' => '{"":"{{ nope }}"}'], InvalidSyntax::at(1, '"nope" is neither a field nor a variable of the template')];
    }

    /**
     * @param array<string, string|null> $broken
     */
    #[DataProvider('brokenRows')]
    public function testARowThatNoLongerMakesATemplateIsRefused(array $broken, Throwable $exception): void
    {
        $this->store->save(Template::of('t', 'T', Purpose::Content, 'x'));
        $this->connection->update(ContentTemplateTables::TEMPLATES, $broken, ['id' => 't']);

        $this->expectExceptionObject($exception);
        $this->store->get('t');
    }

    public function testAFieldReadWithItsDefaults(): void
    {
        $this->store->save(Template::of('t', 'T', Purpose::Content, '{{ a }}{{#each r}}{{ c }}{{/each}}', [Field::text('a', 'A'), Field::rows('r', 'R', [Field::text('c', 'C')])]));
        $this->connection->update(ContentTemplateTables::TEMPLATES, ['fields' => '[{"name":"a","label":"A"},{"name":"r","label":"R","required":1,"columns":[{"name":"c","label":"C","required":true}]}]'], ['id' => 't']);

        $template = $this->store->get('t');
        self::assertInstanceOf(Template::class, $template);
        $text = $template->field('a');
        $rows = $template->field('r');
        self::assertInstanceOf(Field::class, $text);
        self::assertInstanceOf(Field::class, $rows);
        self::assertSame(['', false], [$text->prompt, $text->required]);
        self::assertFalse($rows->required);
        self::assertSame([true], array_map(static fn (Field $column): bool => $column->required, $rows->columns));
    }

    public function testEachColumnHasItsTypeLengthAndNullability(): void
    {
        $schema = ContentTemplateTables::configure(Schema::editor()->create());
        $describe = static function (string $table) use ($schema): array {
            $columns = [];
            foreach ($schema->getTable($table)->getColumns() as $column) {
                $columns[$column->getObjectName()->toString()] = \sprintf('%s %s%s', $column->getTypeName(), $column->getLength() ?? '-', $column->getNotnull() ? '' : ' null');
            }

            return $columns;
        };
        $string = Types::STRING;
        $text = Types::TEXT;

        self::assertSame([
            'id' => $string.' 128',
            'purpose' => $string.' 32',
            'scope_key' => $string.' 320',
            'scope_type' => $string.' 64 null',
            'scope_id' => $string.' 255 null',
            'label' => $string.' 200',
            'format' => $string.' 16',
            'description' => $text.' -',
            'bodies' => $text.' -',
            'fields' => $text.' -',
            'guides' => $text.' -',
            'variables' => $text.' -',
        ], $describe(ContentTemplateTables::TEMPLATES));
        self::assertSame(['purpose' => $string.' 32', 'scope_key' => $string.' 320', 'template_id' => $string.' 128'], $describe(ContentTemplateTables::DEFAULTS));

        $templates = $schema->getTable(ContentTemplateTables::TEMPLATES);
        self::assertSame(['id'], array_map(static fn (UnqualifiedName $name): string => $name->toString(), $templates->getPrimaryKeyConstraint()?->getColumnNames() ?? []));
        self::assertSame(['purpose', 'scope_key'], $this->indexed($templates->getIndex('idx_phil_content_template_scope')));
        $defaults = $schema->getTable(ContentTemplateTables::DEFAULTS);
        self::assertSame(['purpose', 'scope_key'], array_map(static fn (UnqualifiedName $name): string => $name->toString(), $defaults->getPrimaryKeyConstraint()?->getColumnNames() ?? []));
        self::assertSame(['template_id'], $this->indexed($defaults->getIndex('idx_phil_content_template_default')));
    }

    public function testOnMySqlTheKeysAreComparedByteByByte(): void
    {
        $schema = ContentTemplateTables::configure(Schema::editor()->create(), new MySQLPlatform());

        self::assertSame('utf8mb4_bin', $schema->getTable(ContentTemplateTables::TEMPLATES)->getColumn('scope_key')->getCollation());
        self::assertSame('utf8mb4', $schema->getTable(ContentTemplateTables::DEFAULTS)->getColumn('template_id')->getCharset());
        self::assertNull($schema->getTable(ContentTemplateTables::TEMPLATES)->getColumn('label')->getCollation());
        self::assertNull(ContentTemplateTables::configure(Schema::editor()->create())->getTable(ContentTemplateTables::TEMPLATES)->getColumn('scope_key')->getCollation());
    }

    public function testTheTablesAlreadyThereAreKept(): void
    {
        $schema = ContentTemplateTables::configure(Schema::editor()->create());

        self::assertSame($schema->getTables(), ContentTemplateTables::configure($schema)->getTables());
    }

    public function testTheTablesAreAddedToTheSchemaOfTheirConnectionOnly(): void
    {
        $other = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $listener = new ContentTemplatesSchemaListener($this->connection);

        $event = new GenerateSchemaEventArgs($this->manager($this->connection), Schema::editor()->create());
        $listener->postGenerateSchema($event);
        self::assertTrue($event->getSchema()->hasTable(ContentTemplateTables::TEMPLATES));
        self::assertTrue($event->getSchema()->hasTable(ContentTemplateTables::DEFAULTS));

        $event = new GenerateSchemaEventArgs($this->manager($other), Schema::editor()->create());
        $listener->postGenerateSchema($event);
        self::assertFalse($event->getSchema()->hasTable(ContentTemplateTables::TEMPLATES));
    }

    /**
     * @return list<string>
     */
    private function indexed(Index $index): array
    {
        return array_map(static fn (IndexedColumn $column): string => $column->getColumnName()->toString(), $index->getIndexedColumns());
    }

    private function manager(Connection $connection): EntityManagerInterface
    {
        $manager = self::createStub(EntityManagerInterface::class);
        $manager->method('getConnection')->willReturn($connection);

        return $manager;
    }
}
