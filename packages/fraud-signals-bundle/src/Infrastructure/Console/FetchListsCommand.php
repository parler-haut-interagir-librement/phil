<?php

declare(strict_types=1);

namespace Phil\FraudSignalsBundle\Infrastructure\Console;

use Override;
use Phil\FraudSignals\Exception\FraudSignalsExceptionInterface;
use Phil\FraudSignalsBundle\Infrastructure\Lists\ListFiles;
use Phil\FraudSignalsBundle\Infrastructure\Lists\ListSource;
use RuntimeException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Downloads the lists that have an address, checks each one as the signals will read it, then replaces its file. A list
 * that fails keeps its previous file, and the others are still downloaded.
 *
 * The bundle names no list: the application chooses each one, under its licence, and schedules this command.
 */
#[AsCommand(name: self::NAME, description: 'Downloads the IP address and email domain lists of the fraud signals, checks them, and replaces their files')]
final class FetchListsCommand extends Command
{
    public const string NAME = 'phil:fraud-signals:fetch-lists';

    private const int MAX_REDIRECTS = 3;

    private readonly HttpClientInterface $client;

    /**
     * @param list<ListSource> $lists
     */
    public function __construct(private readonly array $lists, private readonly ListFiles $files, ?HttpClientInterface $client = null)
    {
        parent::__construct();
        $this->client = $client ?? HttpClient::create();
    }

    #[Override]
    protected function configure(): void
    {
        $this->addArgument('signals', InputArgument::IS_ARRAY, 'The signals whose lists to download, such as ip.tor; every list with an address when none is named');
    }

    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        /** @var list<string> $names */
        $names = $input->getArgument('signals');
        $known = array_map(static fn (ListSource $list): string => $list->signal, $this->lists);
        $unknown = array_diff($names, $known);

        if ([] !== $unknown) {
            $io->error(\sprintf('No list is read by %s. The lists: %s.', implode(', ', $unknown), [] === $known ? 'none' : implode(', ', $known)));

            return Command::INVALID;
        }

        $failed = false;

        foreach ($this->lists as $list) {
            if ([] !== $names && !\in_array($list->signal, $names, true)) {
                continue;
            }

            if (null === $list->url) {
                $io->writeln(\sprintf('%s: no address, the application writes %s itself.', $list->signal, $list->file));

                continue;
            }

            try {
                $text = $this->download($list->url);
                $entries = $list->entries($text);
                $this->files->write($list->file, $text);
                $io->writeln(\sprintf('%s: %d entries written to %s.', $list->signal, $entries, $list->file));
            } catch (ExceptionInterface|FraudSignalsExceptionInterface|RuntimeException $exception) {
                $io->error(\sprintf('%s: %s The previous file stays.', $list->signal, $exception->getMessage()));
                $failed = true;
            }
        }

        return $failed ? Command::FAILURE : Command::SUCCESS;
    }

    /**
     * @throws ExceptionInterface when the transfer fails
     * @throws RuntimeException   when the answer is not a list of at most the bytes the library reads
     */
    private function download(string $url): string
    {
        $response = $this->client->request('GET', $url, [
            'max_redirects' => self::MAX_REDIRECTS,
            'headers' => ['Accept' => 'text/plain'],
        ]);

        if (200 !== $response->getStatusCode()) {
            throw new RuntimeException(\sprintf('The server answered %d.', $response->getStatusCode()));
        }

        $text = '';

        foreach ($this->client->stream($response) as $chunk) {
            $text .= $chunk->getContent();

            if (\strlen($text) > ListFiles::MAX_BYTES) {
                $response->cancel();

                throw new RuntimeException(\sprintf('The server sent more than %d bytes.', ListFiles::MAX_BYTES));
            }
        }

        // A redirect may lead off HTTPS: the list must come over it end to end.
        $final = $response->getInfo('url');

        if (!\is_string($final) || !str_starts_with($final, 'https://')) {
            throw new RuntimeException('The list was redirected off HTTPS.');
        }

        return $text;
    }
}
