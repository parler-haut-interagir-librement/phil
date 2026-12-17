<?php

declare(strict_types=1);

namespace Phil\ContentTemplatesBundle\Integration\Moderation;

use DateTimeZone;
use Phil\ContentTemplates\Context;
use Phil\ContentTemplates\Exception\InvalidFill;
use Phil\ContentTemplates\Exception\MissingFields;
use Phil\ContentTemplates\Exception\UnknownTemplate;
use Phil\ContentTemplates\Format;
use Phil\ContentTemplates\Purpose;
use Phil\ContentTemplates\Scope;
use Phil\ContentTemplates\Template;
use Phil\ContentTemplates\TemplateLibrary;
use Phil\ContentTemplates\Variables;
use Phil\ModerationBundle\Application\Contract\CurrentModerator;
use Phil\ModerationBundle\Application\Exception\ModerationRefused;
use Phil\ModerationBundle\Application\Grounds;
use Phil\ModerationBundle\Application\Moderator;
use Phil\ModerationBundle\Application\Role;
use Phil\ModerationBundle\Domain\ValueObject\TargetReference;

/**
 * The answers of phil/moderation-bundle drawn from the content templates: the moderation replies of the current
 * moderator's role — container `moderation-role:<role>` — then the global ones, written into the explanation of a
 * statement of reasons. A statement is plain text, so only a template in plain text is offered, or written; its fields
 * are those the moderator fills in the application's form.
 */
final readonly class TemplateModerationReplies
{
    /** The type of the container of a role's replies. */
    public const string SCOPE_TYPE = 'moderation-role';

    public function __construct(
        private TemplateLibrary $library,
        private CurrentModerator $currentModerator,
        private DateTimeZone $timezone = new DateTimeZone('UTC'),
    ) {
    }

    /**
     * The variables a reply may declare beyond the standard ones, which the adapter fills from the decision.
     */
    public static function variables(): Variables
    {
        return Variables::standard()
            ->with('reason', 'The code of the reason of the decision, from the catalogue of the reports.')
            ->with('target.type', 'The type of the content decided on, such as forum.post.')
            ->with('moderator.role', 'The role the moderator acts under.');
    }

    public static function scope(Role $role): Scope
    {
        return Scope::container(self::SCOPE_TYPE, $role->name);
    }

    /**
     * The replies offered to the current moderator, none to who is not one.
     *
     * @return list<Template>
     *
     * @phpstan-impure
     */
    public function offered(): array
    {
        $moderator = $this->currentModerator->moderator();

        if (!$moderator instanceof Moderator) {
            return [];
        }

        return array_values(array_filter(
            $this->library->offered(Purpose::ModerationReply, self::scope($moderator->role)),
            static fn (Template $template): bool => Format::Text === $template->format,
        ));
    }

    /**
     * The text of a reply, written for a decision on the target.
     *
     * @param array<string, mixed> $values the fields the moderator filled, by name
     *
     * @throws ModerationRefused when nobody is a moderator, or their role does not cover the type of the target
     * @throws UnknownTemplate   when the reply is not offered to the moderator
     * @throws InvalidFill       when the values cannot fill it
     * @throws MissingFields     when required fields are blank
     */
    public function write(string $id, string $reason, TargetReference $target, array $values = [], ?string $locale = null): string
    {
        $moderator = $this->currentModerator->moderator() ?? throw ModerationRefused::because('Only a moderator answers.');

        if (!$moderator->role->covers($target->type)) {
            throw ModerationRefused::because(\sprintf('The role "%s" does not decide on "%s".', $moderator->role->name, $target->type));
        }

        $scope = self::scope($moderator->role);

        if (Format::Text !== $this->library->get($id, Purpose::ModerationReply, $scope)->format) {
            throw UnknownTemplate::of($id);
        }

        $context = Context::of(['reason' => $reason, 'target.type' => $target->type, 'moderator.role' => $moderator->role->name], $this->timezone);

        return trim($this->library->use($id, Purpose::ModerationReply, $scope, $values, $context, $locale)->text);
    }

    /**
     * The grounds of a decision that restricts the author, their explanation written from a reply.
     *
     * @param array<string, mixed> $values    the fields the moderator filled, by name
     * @param ?string              $reference the provision, when the one configured for the reason does not fit
     *
     * @throws ModerationRefused when nobody is a moderator, or their role does not cover the type of the target
     * @throws UnknownTemplate   when the reply is not offered to the moderator
     * @throws InvalidFill       when the values cannot fill it
     * @throws MissingFields     when required fields are blank
     */
    public function grounds(string $id, string $reason, TargetReference $target, array $values = [], ?string $locale = null, ?string $reference = null): Grounds
    {
        return new Grounds($reason, $this->write($id, $reason, $target, $values, $locale), $reference);
    }
}
