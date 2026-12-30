<?php

declare(strict_types=1);

namespace Phil\FormsBundle\Infrastructure\Privacy;

use DateTimeInterface;
use Override;
use Phil\AccessLinks\Dbal\DbalInvitationStore;
use Phil\FormsBundle\Application\Contract\LinkRecords;
use Phil\FormsBundle\Application\SealedValues;
use Phil\FormsBundle\Domain\Contract\EntryAttachments;
use Phil\FormsBundle\Domain\Exception\UnreadableValue;
use Phil\FormsBundle\Domain\Model\Entry;
use Phil\FormsBundle\Domain\Repository\FormRepository;
use Phil\FormsBundle\Domain\Subject\EmailDigester;
use Phil\FormsBundle\Domain\Subject\PreviousEmailDigests;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\PrivacyBundle\Application\Contract\PersonalDataExporter;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Domain\Subject\ErasureReport;
use Phil\PrivacyBundle\Domain\Subject\ModuleName;

/**
 * The forms' part of an access or erasure request: the entries about the person, found by the identifier they
 * were known by, or by the digest of the address in a form's designated email field — the request's subject
 * being then that address. An address reaches only the entries sent without an identifier: one that a signed-in
 * person sent stays theirs, whatever address they typed. A subject that is `guest:` and an address is a visitor's: it
 * never reaches the entries of an account whose identifier is that address. The values kept sealed are exported opened; one that no
 * longer opens is left out, its field named under `unreadable`; the references of the files attached to the entry are
 * exported under `attachments`. The personal links sent to the identifier are exported under `invitations`, answered or
 * not. Erasing deletes the entries, their files with them, and those invitations, whose links open nothing any more.
 */
final readonly class FormEntriesPrivacy implements PersonalDataExporter, PersonalDataEraser
{
    public const string MODULE = 'forms';

    public const string STORE = 'phil_form_entry';

    private SealedValues $values;

    public function __construct(
        private FormRepository $forms,
        private EmailDigester $digester,
        ?SealedValues $values = null,
        private ?EntryAttachments $attachments = null,
        private ?LinkRecords $links = null,
    ) {
        $this->values = $values ?? new SealedValues();
    }

    #[Override]
    public function module(): ModuleName
    {
        return ModuleName::fromString(self::MODULE);
    }

    #[Override]
    public function export(DataSubject $subject): array
    {
        return array_filter([
            'entries' => array_map($this->exported(...), $this->entries($subject)),
            'invitations' => $this->links?->about($subject->value) ?? [],
        ], static fn (array $records): bool => [] !== $records);
    }

    /**
     * @return array<string, mixed>
     */
    private function exported(Entry $entry): array
    {
        $exported = [
            'id' => $entry->id,
            'form' => $entry->form->key,
            'title' => $entry->form->title(),
            'submitted_at' => $entry->submittedAt()->format(DateTimeInterface::ATOM),
            'delete_after' => $entry->purgeAfter()->format(DateTimeInterface::ATOM),
            'locale' => $entry->locale,
        ];

        try {
            $exported['values'] = $this->values->reveal($entry);
        } catch (UnreadableValue) {
            $exported['values'] = array_diff_key($entry->values, array_flip($entry->sealed));
            $exported['unreadable'] = $entry->sealed;
        }

        $attachments = $this->attachments?->of($entry) ?? [];

        if ([] !== $attachments) {
            $exported['attachments'] = $attachments;
        }

        return $exported;
    }

    #[Override]
    public function erase(DataSubject $subject): ErasureReport
    {
        $entries = $this->entries($subject);
        $effects = [self::STORE => ErasureEffect::Deleted];

        if ($this->links instanceof LinkRecords) {
            $this->links->erase($subject->value);
            $this->links->eraseAnsweredBy(...$entries);
            $effects[DbalInvitationStore::INVITATION_TABLE] = ErasureEffect::Deleted;
        }

        if ([] !== $entries) {
            $this->forms->remove(...$entries);
        }

        return ErasureReport::of(self::MODULE, $effects);
    }

    /**
     * @return list<Entry>
     */
    private function entries(DataSubject $subject): array
    {
        $address = str_starts_with($subject->value, Entry::GUEST) ? substr($subject->value, \strlen(Entry::GUEST)) : $subject->value;
        $previous = $this->digester instanceof PreviousEmailDigests ? $this->digester->previous($address) : [];

        return $this->forms->about(Entry::subjectKey($subject->value), $this->digester->digest($address), ...$previous);
    }
}
