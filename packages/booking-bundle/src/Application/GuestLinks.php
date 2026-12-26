<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Application;

use Phil\BookingBundle\Domain\Exception\InvalidDefinition;
use Phil\BookingBundle\Domain\Model\BookingLink;
use Phil\BookingBundle\Domain\Model\TimeProposal;
use SensitiveParameter;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * The addresses of the page. Those of an appointment, a private link and a proposal are signed: whoever has one opens
 * it, and nothing kept in the database makes one. A signature is an HMAC-SHA256 under a key derived from the secret for
 * its own use, compared in constant time; changing the secret closes every address given out.
 */
final readonly class GuestLinks
{
    public const string PAGE = 'phil_booking_page';

    public const string APPOINTMENT = 'phil_booking_appointment';

    public const string CALENDAR = 'phil_booking_calendar';

    public const string CANCEL = 'phil_booking_cancel';

    public const string MOVE = 'phil_booking_move';

    public const string PAY = 'phil_booking_pay';

    public const string PROPOSAL = 'phil_booking_proposal';

    public const int MIN_SECRET_BYTES = 16;

    private const string FOR_APPOINTMENT = 'appointment';

    private const string FOR_LINK = 'link';

    private const string FOR_PROPOSAL = 'proposal';

    private string $key;

    /**
     * @throws InvalidDefinition when the secret is too short
     */
    public function __construct(
        private UrlGeneratorInterface $urls,
        #[SensitiveParameter]
        string $secret,
    ) {
        if (\strlen($secret) < self::MIN_SECRET_BYTES) {
            throw InvalidDefinition::because(\sprintf('The secret of the addresses has at least %d bytes.', self::MIN_SECRET_BYTES));
        }

        $this->key = hash_hkdf('sha256', $secret, 32, 'phil_booking.guest_links');
    }

    /**
     * The absolute address of the page of a type.
     */
    public function page(string $type): string
    {
        return $this->urls->generate(self::PAGE, ['type' => $type], UrlGeneratorInterface::ABSOLUTE_URL);
    }

    /**
     * The absolute address a private link opens.
     */
    public function privatePage(BookingLink $link): string
    {
        return $this->urls->generate(self::PAGE, ['type' => $link->type, 'link' => $link->id, 'signature' => $this->sign(self::FOR_LINK, $link->id)], UrlGeneratorInterface::ABSOLUTE_URL);
    }

    public function opensLink(string $id, #[SensitiveParameter] string $signature): bool
    {
        return hash_equals($this->sign(self::FOR_LINK, $id), $signature);
    }

    /**
     * The absolute address of an appointment's own page, or of one of its actions.
     */
    public function appointment(string $reservationId, string $route = self::APPOINTMENT): string
    {
        return $this->urls->generate($route, ['reservation' => $reservationId, 'signature' => $this->sign(self::FOR_APPOINTMENT, $reservationId)], UrlGeneratorInterface::ABSOLUTE_URL);
    }

    /**
     * The signature alone, for the forms of the appointment's page.
     */
    public function appointmentSignature(string $reservationId): string
    {
        return $this->sign(self::FOR_APPOINTMENT, $reservationId);
    }

    public function opensAppointment(string $reservationId, #[SensitiveParameter] string $signature): bool
    {
        return hash_equals($this->sign(self::FOR_APPOINTMENT, $reservationId), $signature);
    }

    /**
     * The absolute address where a proposal is answered.
     */
    public function proposal(TimeProposal $proposal): string
    {
        return $this->urls->generate(self::PROPOSAL, ['proposal' => $proposal->id, 'signature' => $this->sign(self::FOR_PROPOSAL, $proposal->id)], UrlGeneratorInterface::ABSOLUTE_URL);
    }

    public function opensProposal(string $id, #[SensitiveParameter] string $signature): bool
    {
        return hash_equals($this->sign(self::FOR_PROPOSAL, $id), $signature);
    }

    private function sign(string $use, string $id): string
    {
        return hash_hmac('sha256', $use."\n".$id, $this->key);
    }
}
