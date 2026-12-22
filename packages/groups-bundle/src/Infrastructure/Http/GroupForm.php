<?php

declare(strict_types=1);

namespace Phil\GroupsBundle\Infrastructure\Http;

use Phil\GroupsBundle\Domain\Enum\JoinPolicy;
use Phil\GroupsBundle\Domain\Enum\Visibility;
use Phil\GroupsBundle\Domain\Exception\InvalidGroup;
use Phil\GroupsBundle\Domain\Identifier;
use Phil\GroupsBundle\Domain\Model\Group;
use Symfony\Component\HttpFoundation\Request;

/**
 * What a person typed in the form that creates or revises a group, kept as typed so that a refused form shows it
 * again, with the rule each refused field breaks.
 *
 * The rules are those of `Identifier`; each error is a message of the `phil_groups` domain with its parameters, so
 * that the page names the rule in the person's language rather than repeating the English of the exception.
 */
final readonly class GroupForm
{
    /** The slugs the pages answer under themselves: `/new` is the form that creates a group. */
    public const array RESERVED_SLUGS = ['new'];

    /** The longest text a field keeps from the request: enough to show what was typed, never a whole upload. */
    private const int MAX_KEPT = Identifier::MAX_DESCRIPTION_LENGTH + 1;

    /**
     * @param array<string, FormError> $errors by field: slug, name, description, visibility, join_policy or _form
     */
    public function __construct(
        public string $slug = '',
        public string $name = '',
        public string $description = '',
        public string $visibility = Visibility::Public->value,
        public string $joinPolicy = JoinPolicy::Open->value,
        public array $errors = [],
    ) {
    }

    /**
     * The form filled with a group, to revise it.
     */
    public static function of(Group $group): self
    {
        return new self($group->slug(), $group->name(), $group->description(), $group->visibility()->value, $group->joinPolicy()->value);
    }

    /**
     * The form as posted, each field checked against its rule.
     */
    public static function submitted(Request $request): self
    {
        $form = new self(
            self::field($request, 'slug'),
            self::field($request, 'name'),
            self::field($request, 'description'),
            self::field($request, 'visibility'),
            self::field($request, 'join_policy'),
        );
        $errors = [];

        if (!self::valid(static fn (): string => Identifier::slug($form->slug))) {
            $errors['slug'] = new FormError('form.error.slug', ['max' => Identifier::MAX_SLUG_LENGTH]);
        } elseif (\in_array($form->slug, self::RESERVED_SLUGS, true)) {
            $errors['slug'] = new FormError('form.error.slug_reserved', ['slug' => $form->slug]);
        }

        if (!self::valid(static fn (): string => Identifier::line($form->name, Identifier::MAX_NAME_LENGTH, 'group name'))) {
            $errors['name'] = new FormError('form.error.name', ['max' => Identifier::MAX_NAME_LENGTH]);
        }

        if (!self::valid(static fn (): string => Identifier::description($form->description))) {
            $errors['description'] = new FormError('form.error.description', ['max' => Identifier::MAX_DESCRIPTION_LENGTH]);
        }

        if (!Visibility::tryFrom($form->visibility) instanceof Visibility) {
            $errors['visibility'] = new FormError('form.error.visibility');
        }

        if (!JoinPolicy::tryFrom($form->joinPolicy) instanceof JoinPolicy) {
            $errors['join_policy'] = new FormError('form.error.join_policy');
        }

        // Checked whole, kept cut: a text over its limit is refused, never shortened into one that passes.
        return new self(self::kept($form->slug), self::kept($form->name), self::kept($form->description), self::kept($form->visibility), self::kept($form->joinPolicy), $errors);
    }

    /**
     * The same input, with one more error.
     */
    public function withError(string $field, FormError $error): self
    {
        return $this->withErrors([...$this->errors, $field => $error]);
    }

    public function isValid(): bool
    {
        return [] === $this->errors;
    }

    /**
     * The visibility chosen; the form is valid.
     */
    public function visibility(): Visibility
    {
        return Visibility::from($this->visibility);
    }

    /**
     * The way of joining chosen; the form is valid.
     */
    public function joinPolicy(): JoinPolicy
    {
        return JoinPolicy::from($this->joinPolicy);
    }

    /**
     * @param array<string, FormError> $errors
     */
    private function withErrors(array $errors): self
    {
        return new self($this->slug, $this->name, $this->description, $this->visibility, $this->joinPolicy, $errors);
    }

    /**
     * A text field of the request, empty when absent or not text.
     */
    private static function field(Request $request, string $name): string
    {
        $value = $request->request->all()[$name] ?? '';

        return \is_string($value) ? $value : '';
    }

    /**
     * What a page shows again of a field, cut on a character.
     */
    private static function kept(string $value): string
    {
        return mb_strcut($value, 0, self::MAX_KEPT);
    }

    /**
     * @param callable(): string $check
     */
    private static function valid(callable $check): bool
    {
        try {
            $check();

            return true;
        } catch (InvalidGroup) {
            return false;
        }
    }
}
