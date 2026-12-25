<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Domain\Model;

use Doctrine\ORM\Mapping as ORM;
use Phil\CarpoolBundle\Domain\Exception\InputRefused;
use Phil\CarpoolBundle\Domain\Text;
use Phil\Geo\Coordinates;

/**
 * Where a ride leaves from or a passenger waits, no closer than a neighbourhood or a village: its name and, when they
 * are known, coordinates rounded to two decimals, about a kilometre. What was given closer is never kept.
 *
 * Nothing changes it but Doctrine, which writes over it when it reads its row again: it is not `readonly` for that.
 */
#[ORM\Embeddable]
final class Area
{
    public const int MAX_LABEL = 120;

    private const int DECIMALS = 2;

    #[ORM\Column(name: 'label', length: self::MAX_LABEL)]
    private string $label;

    #[ORM\Column(name: 'latitude', type: 'float', nullable: true)]
    private ?float $latitude;

    #[ORM\Column(name: 'longitude', type: 'float', nullable: true)]
    private ?float $longitude;

    /**
     * @throws InputRefused when the name is empty or longer than 120 characters
     */
    public function __construct(string $label, ?Coordinates $coordinates = null)
    {
        $this->label = Text::line($label, self::MAX_LABEL);
        $rounded = $coordinates?->blurred(self::DECIMALS);
        $this->latitude = $rounded?->latitude;
        $this->longitude = $rounded?->longitude;
    }

    public function label(): string
    {
        return $this->label;
    }

    public function coordinates(): ?Coordinates
    {
        return null === $this->latitude || null === $this->longitude ? null : Coordinates::of($this->latitude, $this->longitude);
    }

    /**
     * The great-circle distance to another area, in whole kilometres; `null` when one of them has no coordinates.
     */
    public function kilometersTo(self $other): ?int
    {
        $here = $this->coordinates();
        $there = $other->coordinates();

        return $here instanceof Coordinates && $there instanceof Coordinates ? (int) round($here->distanceTo($there)->inKilometers()) : null;
    }
}
