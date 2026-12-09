<?php

declare(strict_types=1);

namespace Phil\CouponsBundle\Infrastructure\Console;

use DateTimeImmutable;
use Exception;
use Phil\CouponsBundle\Application\Batches;
use Phil\CouponsBundle\Domain\CodeFormat;
use Phil\CouponsBundle\Domain\Exception\CouponsException;
use Phil\CouponsBundle\Domain\Exception\InvalidCoupon;
use Phil\CouponsBundle\Domain\Terms;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * `phil:coupons:generate`: a batch of codes for an offer, written one per line on the standard output, ready for a
 * mailing or a print run; how many codes the format allows goes to the error output, apart from them.
 */
#[AsCommand(name: 'phil:coupons:generate', description: 'Generates a batch of promo codes for an offer')]
final readonly class GenerateCommand
{
    public function __construct(
        private Batches $batches,
    ) {
    }

    public function __invoke(
        OutputInterface $output,
        #[Argument(description: 'The offer the codes give.')]
        string $offer,
        #[Argument(description: 'How many codes, 1 to 10000.')]
        int $count,
        #[Option(description: 'Letters and digits put before every code.')]
        string $prefix = '',
        #[Option(description: 'How many random characters follow the prefix.')]
        int $length = 8,
        #[Option(description: 'How many purchases may use each code; 0 for no limit.')]
        int $maxUses = 1,
        #[Option(description: 'When the codes close, such as 2026-12-31T23:59:59-05:00.')]
        ?string $endsAt = null,
        #[Option(description: 'A label for the people who manage the codes.')]
        ?string $label = null,
    ): int {
        $errors = $output instanceof ConsoleOutputInterface ? $output->getErrorOutput() : $output;

        try {
            $format = new CodeFormat(strtoupper($prefix), $length);
            $coupons = $this->batches->generate($offer, $count, $format, new Terms(0 === $maxUses ? null : $maxUses, endsAt: $this->date($endsAt), label: $label));
        } catch (CouponsException $couponsException) {
            $errors->writeln(\sprintf('<error>%s</error>', OutputFormatter::escape($couponsException->getMessage())));

            return Command::FAILURE;
        }

        $errors->writeln(\sprintf('%d codes for the offer %s; the format allows %d distinct codes.', \count($coupons), $offer, $format->capacity()));

        foreach ($coupons as $coupon) {
            $output->writeln($coupon->code->value, OutputInterface::OUTPUT_RAW);
        }

        return Command::SUCCESS;
    }

    private function date(?string $text): ?DateTimeImmutable
    {
        if (null === $text) {
            return null;
        }

        try {
            return new DateTimeImmutable($text);
        } catch (Exception) {
            throw InvalidCoupon::because(\sprintf('"%s" is not a date.', $text));
        }
    }
}
