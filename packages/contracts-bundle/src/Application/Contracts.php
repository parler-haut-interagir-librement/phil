<?php

declare(strict_types=1);

namespace Phil\ContractsBundle\Application;

use DateTimeImmutable;
use Phil\ContractsBundle\Domain\Contract\ContractRepository;
use Phil\ContractsBundle\Domain\Event\ContractCompleted;
use Phil\ContractsBundle\Domain\Event\ContractDeclined;
use Phil\ContractsBundle\Domain\Event\ContractEvent;
use Phil\ContractsBundle\Domain\Event\ContractExpired;
use Phil\ContractsBundle\Domain\Event\ContractRenewed;
use Phil\ContractsBundle\Domain\Event\ContractSent;
use Phil\ContractsBundle\Domain\Event\ContractTerminated;
use Phil\ContractsBundle\Domain\Event\SignatureRecorded;
use Phil\ContractsBundle\Domain\Event\SignatureRequested;
use Phil\ContractsBundle\Domain\Exception\ContractRefused;
use Phil\ContractsBundle\Domain\Model\Contract;
use Phil\ContractsBundle\Domain\Model\JournalEntry;
use Phil\ContractsBundle\Domain\Model\Signer;
use Phil\ContractsBundle\Domain\Signing\CompletionCertificate;
use Phil\ContractsBundle\Domain\Signing\ContractStatus;
use Phil\ContractsBundle\Domain\Signing\Evidence;
use Phil\ContractsBundle\Domain\Signing\JournalKind;
use Phil\ContractsBundle\Domain\Signing\SignerDetails;
use Phil\ContractsBundle\Domain\Signing\SigningToken;
use Phil\ContractsBundle\Domain\Template\SigningOrder;
use Phil\ContractsBundle\Domain\Template\TemplateCatalog;
use Psr\EventDispatcher\EventDispatcherInterface;
use SensitiveParameter;
use Symfony\Component\Uid\Uuid;

/**
 * What happens to a contract: drafting it from a template, sending it, each signer opening, signing or declining it by
 * their link, reminders, expiry, termination and renewal. Each change is staged in the repository and written in the
 * contract's journal, its event dispatched; the application flushes.
 */
final readonly class Contracts
{
    public function __construct(
        private ContractRepository $contracts,
        private TemplateCatalog $templates,
        private ?EventDispatcherInterface $dispatcher = null,
    ) {
    }

    /**
     * Renders the template's current version with `$fields` into a draft, with one signer for each of its roles.
     *
     * @param array<string, string>        $fields
     * @param array<string, SignerDetails> $signers by role
     */
    public function draft(string $template, string $party, array $fields, array $signers, DateTimeImmutable $at): Contract
    {
        $chosen = $this->templates->get($template);
        $roles = $chosen->roles;

        if ([] !== array_diff($roles, array_keys($signers)) || \count($signers) !== \count($roles)) {
            throw ContractRefused::signersMismatch($chosen->code, $roles);
        }

        $contract = Contract::draft(Uuid::v7()->toRfc4122(), $chosen, $party, $chosen->render($fields), $at);
        $this->contracts->add($contract);

        foreach ($roles as $index => $role) {
            $this->contracts->addSigner(Signer::of($contract->id, $index + 1, $role, $signers[$role]));
        }

        $this->journal($contract, JournalKind::Drafted, $at);

        return $contract;
    }

    /**
     * Fixes the deadline and asks the first signers: the first in a sequential order, all of them in a parallel one.
     */
    public function send(string $id, DateTimeImmutable $at): Contract
    {
        $contract = $this->get($id);
        $contract->send($at);
        $this->journal($contract, JournalKind::Sent, $at);
        $this->dispatch(new ContractSent($contract->id, $contract->template, $contract->party, $at));
        $signers = $this->contracts->signersOf($contract->id);

        foreach (SigningOrder::Sequential === $contract->signingOrder ? [$signers[0]] : $signers as $signer) {
            $this->request($contract, $signer, false, $at);
        }

        return $contract;
    }

    /**
     * What a signing link opens; the first opening is written in the journal.
     */
    public function open(#[SensitiveParameter] string $token, DateTimeImmutable $at): Signing
    {
        $signing = $this->resolve($token, $at);

        if ($signing->signer->open($at)) {
            $this->journal($signing->contract, JournalKind::Opened, $at, $signing->signer->position);
        }

        return $signing;
    }

    /**
     * Records a signature on the document whose hash the signer's page sent back. The last one puts the contract in
     * force; in a sequential order, each other one asks the next signer.
     */
    public function sign(#[SensitiveParameter] string $token, string $typedName, string $documentHash, Evidence $evidence, DateTimeImmutable $at): Contract
    {
        $signing = $this->resolve($token, $at);
        $contract = $signing->contract;
        $signer = $signing->signer;

        if (!hash_equals($contract->documentHash, $documentHash)) {
            throw ContractRefused::documentChanged($contract->id);
        }

        $signer->sign($typedName, $documentHash, $evidence, $at);
        $this->journal($contract, JournalKind::Signed, $at, $signer->position);
        $this->dispatch(new SignatureRecorded($contract->id, $contract->template, $contract->party, $signer->position, $signer->role, $at));
        $waiting = array_values(array_filter($this->contracts->signersOf($contract->id), static fn (Signer $other): bool => !$other->hasSigned()));

        if ([] === $waiting) {
            $contract->complete($at);
            $this->journal($contract, JournalKind::Completed, $at);
            $this->dispatch(new ContractCompleted($contract->id, $contract->template, $contract->party, $at));
        } elseif (SigningOrder::Sequential === $contract->signingOrder) {
            $this->request($contract, $waiting[0], false, $at);
        }

        return $contract;
    }

    /**
     * Records a signer's refusal: the contract is closed, and every other link with it.
     */
    public function decline(#[SensitiveParameter] string $token, ?string $reason, Evidence $evidence, DateTimeImmutable $at): Contract
    {
        $signing = $this->resolve($token, $at);
        $signing->signer->decline($reason, $evidence, $at);
        $signing->contract->decline($at);
        $this->revokeLinks($signing->contract);
        $this->journal($signing->contract, JournalKind::Declined, $at, $signing->signer->position, $reason);
        $this->dispatch(new ContractDeclined($signing->contract->id, $signing->contract->template, $signing->contract->party, $signing->signer->position, $signing->signer->role, $reason, $at));

        return $signing->contract;
    }

    /**
     * Sends a signer a new link, which replaces their previous one: a reminder, or a link lost.
     */
    public function remind(string $id, int $position, DateTimeImmutable $at): Contract
    {
        $contract = $this->get($id);
        $status = $contract->statusAt($at);

        if (ContractStatus::Sent !== $status) {
            throw ContractRefused::status($contract->id, $status, 'be reminded');
        }

        foreach ($this->contracts->signersOf($contract->id) as $signer) {
            if ($signer->position === $position && $signer->hasLink()) {
                $this->request($contract, $signer, true, $at);

                return $contract;
            }
        }

        throw ContractRefused::invalidSigner(\sprintf('the signer %d of the contract %s is not awaiting a signature', $position, $contract->id));
    }

    /**
     * Records that the deadline passed before every signature, once: the links open nothing more.
     */
    public function expire(string $id, DateTimeImmutable $at): Contract
    {
        $contract = $this->get($id);
        $contract->expire($at);
        $this->revokeLinks($contract);
        $this->journal($contract, JournalKind::Expired, $at);
        $this->dispatch(new ContractExpired($contract->id, $contract->template, $contract->party, $at));

        return $contract;
    }

    /**
     * Withdraws a contract awaiting signatures, or terminates one in force, for a reason kept in its journal.
     */
    public function terminate(string $id, string $reason, DateTimeImmutable $at): Contract
    {
        if ('' === trim($reason) || mb_strlen($reason) > 255) {
            throw ContractRefused::invalidReason();
        }

        $contract = $this->get($id);
        $contract->terminate($at);
        $this->revokeLinks($contract);
        $this->journal($contract, JournalKind::Terminated, $at, null, $reason);
        $this->dispatch(new ContractTerminated($contract->id, $contract->template, $contract->party, $reason, $at));

        return $contract;
    }

    /**
     * Moves the end of a contract in force by `$months`, its template's term when none is given.
     */
    public function renew(string $id, DateTimeImmutable $at, ?int $months = null): Contract
    {
        $contract = $this->get($id);
        $contract->renew($months ?? $contract->termMonths ?? throw ContractRefused::noTerm($contract->id), $at);

        $endsAt = $contract->endsAt();
        \assert($endsAt instanceof DateTimeImmutable);
        $this->journal($contract, JournalKind::Renewed, $at, null, $endsAt->format(\DATE_ATOM));
        $this->dispatch(new ContractRenewed($contract->id, $contract->template, $contract->party, $endsAt, $at));

        return $contract;
    }

    public function certificate(string $id, DateTimeImmutable $at): CompletionCertificate
    {
        $contract = $this->get($id);

        return CompletionCertificate::of($contract, $this->contracts->signersOf($contract->id), $this->contracts->journalOf($contract->id), $at);
    }

    public function get(string $id): Contract
    {
        return $this->contracts->find($id) ?? throw ContractRefused::unknown($id);
    }

    private function resolve(string $token, DateTimeImmutable $at): Signing
    {
        $read = SigningToken::read($token) ?? throw ContractRefused::invalidToken();
        $signer = $this->contracts->signerByTokenHash($read->hash()) ?? throw ContractRefused::invalidToken();
        $contract = $this->get($signer->contractId);
        $status = $contract->statusAt($at);

        if (ContractStatus::Sent !== $status) {
            throw ContractRefused::status($contract->id, $status, 'be signed');
        }

        return new Signing($contract, $signer);
    }

    private function request(Contract $contract, Signer $signer, bool $reminder, DateTimeImmutable $at): void
    {
        $token = SigningToken::generate();
        $signer->issue($token, $at);
        $deadline = $contract->signingDeadline();
        \assert($deadline instanceof DateTimeImmutable);
        $this->journal($contract, JournalKind::Requested, $at, $signer->position, $reminder ? 'reminder' : null);
        $this->dispatch(new SignatureRequested($contract->id, $contract->template, $contract->party, $signer->position, $signer->role, $signer->name, $signer->email, $token->value, $deadline, $reminder, $at));
    }

    private function revokeLinks(Contract $contract): void
    {
        foreach ($this->contracts->signersOf($contract->id) as $signer) {
            $signer->revoke();
        }
    }

    private function journal(Contract $contract, JournalKind $kind, DateTimeImmutable $at, ?int $signer = null, ?string $detail = null): void
    {
        $this->contracts->record(new JournalEntry($contract->id, $contract->nextJournalLine(), $kind, $at, $signer, $detail));
    }

    private function dispatch(ContractEvent $event): void
    {
        $this->dispatcher?->dispatch($event);
    }
}
