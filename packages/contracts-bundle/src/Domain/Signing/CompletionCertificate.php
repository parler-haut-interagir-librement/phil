<?php

declare(strict_types=1);

namespace Phil\ContractsBundle\Domain\Signing;

use DateTimeImmutable;
use DateTimeInterface;
use Phil\ContractsBundle\Domain\Exception\ContractRefused;
use Phil\ContractsBundle\Domain\Model\Contract;
use Phil\ContractsBundle\Domain\Model\JournalEntry;
use Phil\ContractsBundle\Domain\Model\Signer;

/**
 * The record of a signed contract, to keep with its document: the SHA-256 of the document, each signature with the
 * hash it was given on and where it came from, and the journal. Anyone holding the document checks it against the
 * hash.
 *
 * It proves what happened on the site that kept it; it is neither a qualified electronic signature nor legal advice.
 */
final readonly class CompletionCertificate
{
    /**
     * @param list<Signer>       $signers
     * @param list<JournalEntry> $journal
     */
    private function __construct(
        public Contract $contract,
        public DateTimeImmutable $completedAt,
        public array $signers,
        public array $journal,
    ) {
    }

    /**
     * @param list<Signer>       $signers
     * @param list<JournalEntry> $journal
     */
    public static function of(Contract $contract, array $signers, array $journal, DateTimeImmutable $at): self
    {
        $completedAt = $contract->completedAt();

        if (!$completedAt instanceof DateTimeImmutable) {
            throw ContractRefused::status($contract->id, $contract->statusAt($at), 'have a certificate of completion');
        }

        return new self($contract, $completedAt, $signers, $journal);
    }

    /**
     * @return array{contract: string, title: string, template: string, template_version: int, party: string, document_sha256: string, completed_at: string, signers: list<array<string, string|int|null>>, journal: list<array<string, string|int|null>>}
     */
    public function toArray(): array
    {
        return [
            'contract' => $this->contract->id,
            'title' => $this->contract->title,
            'template' => $this->contract->template,
            'template_version' => $this->contract->templateVersion,
            'party' => $this->contract->party,
            'document_sha256' => $this->contract->documentHash,
            'completed_at' => $this->completedAt->format(DateTimeInterface::ATOM),
            'signers' => array_map(static fn (Signer $signer): array => [
                'position' => $signer->position,
                'role' => $signer->role,
                'name' => $signer->name,
                'email' => $signer->email,
                'signed_name' => $signer->signedName(),
                'signed_at' => $signer->signedAt()?->format(DateTimeInterface::ATOM),
                'document_sha256' => $signer->signedHash(),
                'ip' => $signer->ip(),
                'user_agent' => $signer->userAgent(),
            ], $this->signers),
            'journal' => array_map(static fn (JournalEntry $entry): array => [
                'line' => $entry->line,
                'kind' => $entry->kind->value,
                'at' => $entry->occurredAt->format(DateTimeInterface::ATOM),
                'signer' => $entry->signerPosition,
                'detail' => $entry->detail,
            ], $this->journal),
        ];
    }

    /**
     * The certificate as plain text, one fact a line, to print after the document.
     */
    public function toText(): string
    {
        $lines = [
            'Certificate of completion',
            'Contract: '.$this->contract->title.' ('.$this->contract->id.')',
            'Template: '.$this->contract->template.', version '.$this->contract->templateVersion,
            'Document SHA-256: '.$this->contract->documentHash,
            'Completed: '.$this->completedAt->format(DateTimeInterface::ATOM),
        ];

        foreach ($this->signers as $signer) {
            $lines[] = \sprintf(
                'Signed by %s <%s>, %s, as "%s" on %s from %s',
                $signer->name,
                $signer->email,
                $signer->role,
                $signer->signedName() ?? '',
                $signer->signedAt()?->format(DateTimeInterface::ATOM) ?? '',
                $signer->ip() ?? 'an unknown address',
            );
        }

        foreach ($this->journal as $entry) {
            $lines[] = \sprintf('%d. %s %s%s', $entry->line, $entry->occurredAt->format(DateTimeInterface::ATOM), $entry->kind->value, null === $entry->signerPosition ? '' : ', signer '.$entry->signerPosition);
        }

        return implode("\n", $lines)."\n";
    }
}
