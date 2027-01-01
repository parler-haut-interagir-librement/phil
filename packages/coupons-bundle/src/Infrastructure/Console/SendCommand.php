<?php

declare(strict_types=1);

namespace Phil\CouponsBundle\Infrastructure\Console;

use DateTimeImmutable;
use Exception;
use Phil\CouponsBundle\Application\Distributions;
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
 * `phil:coupons:send`: one code to each person of a file, one identifier per line, sent to them; the codes are never
 * printed. Run again with the same campaign, it sends the codes not sent yet, or all of them with `--resend`.
 */
#[AsCommand(name: 'phil:coupons:send', description: 'Sends a promo code to each person of a list')]
final readonly class SendCommand
{
    public function __construct(
        private Distributions $distributions,
    ) {
    }

    public function __invoke(
        OutputInterface $output,
        #[Argument(description: 'The campaign: lowercase letters, digits, ".", "_" and "-".')]
        string $campaign,
        #[Argument(description: 'The offer the codes give.')]
        string $offer,
        #[Argument(description: 'The file of the recipients, one identifier per line.')]
        string $recipients,
        #[Option(description: 'Letters and digits put before every code.')]
        string $prefix = '',
        #[Option(description: 'How many random characters follow the prefix.')]
        int $length = 10,
        #[Option(description: 'How many purchases may use each code; 0 for no limit.')]
        int $maxUses = 1,
        #[Option(description: 'When the codes close, such as 2026-12-31T23:59:59-05:00.')]
        ?string $endsAt = null,
        #[Option(description: 'A label for the people who manage the codes.')]
        ?string $label = null,
        #[Option(description: 'Lets anyone holding a code use it, not only its recipient.')]
        bool $shared = false,
        #[Option(description: 'Sends again the codes already sent.')]
        bool $resend = false,
    ): int {
        $errors = $output instanceof ConsoleOutputInterface ? $output->getErrorOutput() : $output;

        try {
            $terms = new Terms(0 === $maxUses ? null : $maxUses, endsAt: $this->date($endsAt), label: $label);
            $people = array_unique($this->recipients($recipients));
            $sent = $this->distributions->distribute($campaign, $offer, $people, $terms, new CodeFormat(strtoupper($prefix), $length), !$shared, $resend);
        } catch (CouponsException $couponsException) {
            $errors->writeln(\sprintf('<error>%s</error>', OutputFormatter::escape($couponsException->getMessage())));

            return Command::FAILURE;
        }

        $output->writeln(\sprintf('%d codes of the offer %s sent for the campaign %s.', \count($sent), OutputFormatter::escape($offer), $campaign));

        if (\count($sent) < \count($people)) {
            $output->writeln(\sprintf('%d already sent before were left alone; --resend sends them again.', \count($people) - \count($sent)));
        }

        return Command::SUCCESS;
    }

    /**
     * @return array<string>
     */
    private function recipients(string $path): array
    {
        $lines = is_file($path) && is_readable($path) ? file($path, \FILE_IGNORE_NEW_LINES) : false;

        if (false === $lines) {
            throw InvalidCoupon::because(\sprintf('The file %s cannot be read.', $path));
        }

        return array_filter(array_map(trim(...), $lines), static fn (string $line): bool => '' !== $line);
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
