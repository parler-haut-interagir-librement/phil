<?php

declare(strict_types=1);

namespace Phil\CertificatesBundle\Infrastructure\Console;

use Override;
use Phil\CertificatesBundle\Application\Listing;
use Phil\CertificatesBundle\Domain\Exception\CertificateRefused;
use Phil\CertificatesBundle\Domain\Exception\InvalidValue;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 *     bin/console phil:certificates:listing 7KQ2-M9XA-04TZ
 *     bin/console phil:certificates:listing 7KQ2-M9XA-04TZ --restore.
 *
 * Takes a certificate off its course's page, with those it renews and that renew it, or puts it back, as `Listing`
 * does.
 */
#[AsCommand(name: 'phil:certificates:listing', description: 'Takes a certificate off the public list of its course, or puts it back')]
final class ListingCommand extends Command
{
    public function __construct(
        private readonly Listing $listing,
    ) {
        parent::__construct();
    }

    #[Override]
    protected function configure(): void
    {
        $this
            ->addArgument('code', InputArgument::REQUIRED, 'The verification code of the certificate')
            ->addOption('restore', null, InputOption::VALUE_NONE, 'Puts the certificate back on the list, at the request of its holder');
    }

    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $errors = $output instanceof ConsoleOutputInterface ? $output->getErrorOutput() : $output;

        /** @var string $code */
        $code = $input->getArgument('code');

        try {
            if (true === $input->getOption('restore')) {
                $output->writeln(\sprintf('The certificate %s is on the list of its course.', $this->listing->restore($code)->code->formatted()));

                return Command::SUCCESS;
            }

            $withdrawn = $this->listing->withdraw($code);
        } catch (InvalidValue $invalidValue) {
            $errors->writeln($invalidValue->getMessage());

            return Command::INVALID;
        } catch (CertificateRefused $certificateRefused) {
            $errors->writeln($certificateRefused->getMessage());

            return Command::FAILURE;
        }

        foreach ($withdrawn as $certificate) {
            $output->writeln(\sprintf('Took the certificate %s off the list of its course.', $certificate->code->formatted()));
        }

        if ([] === $withdrawn) {
            $output->writeln('The certificate was not on the list of its course.');
        }

        return Command::SUCCESS;
    }
}
