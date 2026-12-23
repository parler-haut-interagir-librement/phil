<?php

declare(strict_types=1);

namespace Phil\FormsBundle\Application\Contract;

use DateTimeImmutable;
use Phil\FormsBundle\Application\LinkAccess;
use Phil\FormsBundle\Domain\Model\Entry;
use Phil\FormsBundle\Domain\Model\Form;
use SensitiveParameter;

/**
 * Links that each open a form for one person, who answers without signing in: the entry is about them. The link proves
 * only that its bearer received it, and opens no session.
 */
interface PersonalLinks
{
    /**
     * The address to send to the person, once for a form.
     *
     * @param string $recipient the identifier the entry keeps as its subject; never an email address
     */
    public function invite(Form $form, string $recipient, DateTimeImmutable $closesAt): string;

    /**
     * What the link opens now on this form, or null: unknown, of another form, revoked, or closed without an answer.
     * Opening changes nothing: a mail client opens links too.
     */
    public function open(Form $form, #[SensitiveParameter] string $token): ?LinkAccess;

    /**
     * Notes the entry the link was answered with; a link that closed meanwhile is logged, the entry being kept.
     */
    public function answered(Form $form, #[SensitiveParameter] string $token, Entry $entry): void;
}
