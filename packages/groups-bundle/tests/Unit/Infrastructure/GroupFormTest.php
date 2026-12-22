<?php

declare(strict_types=1);

namespace Phil\GroupsBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Phil\GroupsBundle\Domain\Enum\JoinPolicy;
use Phil\GroupsBundle\Domain\Enum\Visibility;
use Phil\GroupsBundle\Domain\Identifier;
use Phil\GroupsBundle\Domain\Model\Group;
use Phil\GroupsBundle\Infrastructure\Http\FormError;
use Phil\GroupsBundle\Infrastructure\Http\GroupForm;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

#[CoversClass(GroupForm::class)]
#[CoversClass(FormError::class)]
final class GroupFormTest extends TestCase
{
    public function testAValidFormGivesItsChoices(): void
    {
        $form = GroupForm::submitted($this->post(['slug' => 'go', 'name' => 'Go', 'description' => "Stones\r\nand boards", 'visibility' => 'secret', 'join_policy' => 'invitation']));

        self::assertTrue($form->isValid());
        self::assertSame(Visibility::Secret, $form->visibility());
        self::assertSame(JoinPolicy::Invitation, $form->joinPolicy());
        self::assertSame("Stones\r\nand boards", $form->description, 'What was typed is kept as typed.');
    }

    public function testAFieldThatIsNotTextReadsAsEmpty(): void
    {
        $form = GroupForm::submitted($this->post(['slug' => ['go'], 'name' => ['Go'], 'visibility' => 'public', 'join_policy' => 'open']));

        self::assertSame(['', ''], [$form->slug, $form->name]);
        self::assertEquals(['slug' => new FormError('form.error.slug', ['max' => 64]), 'name' => new FormError('form.error.name', ['max' => 120])], $form->errors);
    }

    public function testATextOverItsLimitIsRefusedThenKeptUpToOneByteOverTheLongestRule(): void
    {
        $fields = ['slug' => 'go', 'name' => 'Go', 'visibility' => 'public', 'join_policy' => 'open'];
        $accents = GroupForm::submitted($this->post([...$fields, 'description' => str_repeat('é', Identifier::MAX_DESCRIPTION_LENGTH)]));
        $letters = GroupForm::submitted($this->post([...$fields, 'description' => str_repeat('a', 20_000)]));

        self::assertSame(Identifier::MAX_DESCRIPTION_LENGTH, \strlen($accents->description), 'Cut on a character, never inside one.');
        self::assertEquals(['description' => new FormError('form.error.description', ['max' => Identifier::MAX_DESCRIPTION_LENGTH])], $accents->errors);
        self::assertSame(Identifier::MAX_DESCRIPTION_LENGTH + 1, \strlen($letters->description));
        self::assertFalse($letters->isValid());
        self::assertSame(str_repeat('n', 65), GroupForm::submitted($this->post([...$fields, 'slug' => str_repeat('n', 65)]))->slug);
    }

    public function testTheFormOfAGroupHoldsItsValues(): void
    {
        $form = GroupForm::of(new Group('01JKG00000000000000000000A', 'chess', 'Chess', 'Rooks.', Visibility::Private, JoinPolicy::Request, 'bob', new DateTimeImmutable('2026-12-01')));

        self::assertEquals(new GroupForm('chess', 'Chess', 'Rooks.', 'private', 'request'), $form);
        self::assertTrue($form->isValid());
    }

    public function testAnEmptyFormStartsPublicAndOpen(): void
    {
        self::assertEquals(new GroupForm('', '', '', 'public', 'open', []), new GroupForm());
    }

    /**
     * @param array<string, mixed> $fields
     */
    private function post(array $fields): Request
    {
        return Request::create('/', 'POST', $fields);
    }
}
