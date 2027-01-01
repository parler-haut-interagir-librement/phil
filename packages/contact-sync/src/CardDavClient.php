<?php

declare(strict_types=1);

namespace Phil\ContactSync;

use InvalidArgumentException;
use Phil\ContactSync\Exception\CardDavError;
use Phil\ContactSync\Exception\InvalidSyncToken;
use Phil\ContactSync\Exception\WeakEntityTag;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use UnexpectedValueException;

/**
 * A CardDAV client (RFC 6352) through Symfony's HTTP client: it reads what changed in an address book since a token
 * (RFC 6578), reads cards by their paths, and writes or deletes a card only if it has not changed on the server since
 * the version the application knew (`If-Match`), or only if it is new (`If-None-Match: *`).
 *
 * Requests go to the address book's own host over HTTPS, without following a redirect, with ten seconds of silence and
 * sixty in all; answers are read chunk by chunk and given up beyond `MAX_ANSWER_BYTES`. A path the server answers with
 * that leaves the address book is refused. The client keeps no state: the application stores the token and the
 * entity tags beside its cards.
 */
final readonly class CardDavClient
{
    public const int MAX_ANSWER_BYTES = 16_777_216;

    /** The paths read by one `addressbook-multiget` report. */
    public const int BATCH = 50;

    /**
     * @param int $maxPages the pages of changes one pull reads
     * @param int $maxCards the changes and removals one pull gathers, and the cards it reads
     * @param int $maxBytes the bytes one pull gathers of the changes, and of the cards
     *
     * @throws InvalidArgumentException when one is below 1
     */
    public function __construct(
        private HttpClientInterface $client,
        private int $maxPages = 20,
        private int $maxCards = 50_000,
        private int $maxBytes = 67_108_864,
    ) {
        if ($maxPages < 1) {
            throw new InvalidArgumentException('A pull reads one page of changes or more.');
        }

        if (min($maxCards, $maxBytes) < 1) {
            throw new InvalidArgumentException('A pull gathers one card and one byte or more.');
        }
    }

    /**
     * One page of the changes since `token`, or of every card without one. A card is removed when the server says so,
     * by a `404` or a `410`; any other failure of one card fails the report, whose token would skip its change.
     *
     * @throws InvalidSyncToken when the server no longer knows the token
     * @throws CardDavError     when the server refuses, fails, is not reached, or answers with something else
     */
    public function changes(AddressBook $book, ?SyncToken $token = null): ChangePage
    {
        $operation = 'a synchronization report';
        $body = '<?xml version="1.0" encoding="utf-8"?><d:sync-collection xmlns:d="DAV:"><d:sync-token>'.self::xml((string) $token).'</d:sync-token><d:sync-level>1</d:sync-level><d:prop><d:getetag/></d:prop></d:sync-collection>';
        [$status, $answer] = $this->exchange($book, 'REPORT', $book->path, $operation, ['Depth' => '0'], $body);

        if (207 !== $status) {
            if ($token instanceof SyncToken && \in_array($status, [403, 409], true) && $this->isTokenError($answer)) {
                throw InvalidSyncToken::expired();
            }

            throw CardDavError::answered($operation, $status);
        }

        $multistatus = $this->multistatus($answer, $operation, $status);
        $changed = [];
        $removed = [];
        $truncated = false;

        foreach ($multistatus->responses() as $response) {
            $href = $book->href($response['href']);

            if (null === $href) {
                throw CardDavError::malformed($operation, $status, 'a path leaves the address book.');
            }

            if ($book->path === $href) {
                $own = $response['status'];

                if (507 === $own) {
                    $truncated = true;
                } elseif (null !== $own && !Multistatus::isSuccess($own)) {
                    throw $this->failed($operation, $own, $status);
                }
            } elseif (null !== $response['failure']) {
                throw $this->failed($operation, $response['failure'], $status, 'one card of ');
            } elseif (null !== $response['etag']) {
                $changed[$href] = $response['etag'];
            } elseif ($response['gone']) {
                $removed[] = $href;
                unset($changed[$href]);
            }
        }

        $next = $multistatus->syncToken();

        try {
            return new ChangePage($changed, array_values(array_diff($removed, array_keys($changed))), SyncToken::of((string) $next), $truncated);
        } catch (InvalidArgumentException $invalidArgumentException) {
            throw CardDavError::malformed($operation, $status, 'the answer holds no valid synchronization token.', $invalidArgumentException);
        }
    }

    /**
     * The cards at these paths, as the server holds them now; a path the server no longer has, or says nothing of, is
     * left out. Left out is not removed: `changes()` says what was removed.
     *
     * @param list<string> $hrefs at most `BATCH` paths of the address book
     *
     * @return list<RemoteCard>
     *
     * @throws CardDavError when the server refuses, fails, is not reached, or answers with something else
     */
    public function cards(AddressBook $book, array $hrefs): array
    {
        return [] === $hrefs ? [] : $this->multiget($book, $hrefs)[0];
    }

    /**
     * Everything that changed since `token`, or every card without one: page after page while the server truncates
     * its answer, up to the client's limits, then the changed cards read whole, `BATCH` at a time. A card the server
     * says is gone between the two steps is counted as removed; one it fails to give, or says nothing of, fails the
     * pull, and pulling again from the same token asks for it again.
     *
     * @throws InvalidSyncToken when the server no longer knows the token
     * @throws CardDavError     when the server refuses, fails, is not reached, or answers with something else, when it
     *                          fails for one card, or when the first page or the cards are beyond the client's limits
     */
    public function pull(AddressBook $book, ?SyncToken $token = null): Pull
    {
        $changed = [];
        $removed = [];
        $page = 0;
        $entries = 0;
        $bytes = 0;

        do {
            $changes = $this->changes($book, $token);
            $entries += \count($changes->changed) + \count($changes->removed);
            $bytes += self::weigh(array_keys($changes->changed)) + self::weigh($changes->changed) + self::weigh($changes->removed);

            if ($entries > $this->maxCards || $bytes > $this->maxBytes) {
                if (!$token instanceof SyncToken || 0 === $page) {
                    throw CardDavError::beyond('a synchronization report', $this->maxCards, $this->maxBytes);
                }

                // The token of the page before asks for this one again.
                $complete = false;

                break;
            }

            $token = $changes->token;
            $complete = !$changes->truncated;
            $changed = array_diff_key($changed, array_flip($changes->removed)) + $changes->changed;
            $removed = [...array_diff($removed, array_keys($changes->changed)), ...$changes->removed];
        } while (!$complete && ++$page < $this->maxPages);

        [$cards, $gone] = $this->changedCards($book, array_keys($changed));

        return new Pull($cards, array_values(array_unique([...$removed, ...$gone])), $token, $complete);
    }

    /**
     * Writes a card: over the version of entity tag `etag`, or as a new card when `etag` is null. On a conflict,
     * nothing is written, and the server's version is read for review.
     *
     * @throws CardDavError  when the server refuses, fails, is not reached, or answers with something else
     * @throws WeakEntityTag when `etag` is weak, before any request
     */
    public function save(AddressBook $book, string $href, string $vcard, ?string $etag = null): SaveOutcome
    {
        $operation = 'a card written';
        $href = self::own($book, $href);
        $condition = null === $etag ? ['If-None-Match' => '*'] : ['If-Match' => self::strong($etag)];
        [$status, , $headers] = $this->exchange($book, 'PUT', $href, $operation, ['Content-Type' => 'text/vcard; charset=utf-8', ...$condition], $vcard);

        if (412 === $status) {
            return new Conflict($href, $vcard, $this->cards($book, [$href])[0] ?? null);
        }

        if (!\in_array($status, [200, 201, 204], true)) {
            throw CardDavError::answered($operation, $status);
        }

        $tag = $headers['etag'][0] ?? null;

        return new Saved($href, null === $tag || str_starts_with($tag, 'W/') ? null : $tag);
    }

    /**
     * Deletes a card, only if it is still at the version of entity tag `etag`.
     *
     * @throws CardDavError  when the server refuses, fails, is not reached, or answers with something else
     * @throws WeakEntityTag when `etag` is weak, before any request
     */
    public function delete(AddressBook $book, string $href, string $etag): DeleteOutcome
    {
        $operation = 'a card deleted';
        [$status] = $this->exchange($book, 'DELETE', self::own($book, $href), $operation, ['If-Match' => self::strong($etag)]);

        return match ($status) {
            200, 204 => DeleteOutcome::Deleted,
            404, 410 => DeleteOutcome::AlreadyGone,
            412 => DeleteOutcome::Conflict,
            default => throw CardDavError::answered($operation, $status),
        };
    }

    private static function strong(string $etag): string
    {
        return str_starts_with($etag, 'W/') ? throw WeakEntityTag::given() : $etag;
    }

    /**
     * @param list<string> $hrefs
     *
     * @return array{list<RemoteCard>, list<string>, bool} the cards, the paths asked for that gave none, and whether the
     *                                                     server says that each of those is gone
     */
    private function multiget(AddressBook $book, array $hrefs): array
    {
        if (\count($hrefs) > self::BATCH) {
            throw new InvalidArgumentException(\sprintf('A report reads %d cards at most.', self::BATCH));
        }

        $operation = 'a multiget report';
        $hrefs = array_map(static fn (string $href): string => self::own($book, $href), $hrefs);
        $paths = implode('', array_map(static fn (string $href): string => '<d:href>'.self::xml($href).'</d:href>', $hrefs));
        $body = '<?xml version="1.0" encoding="utf-8"?><c:addressbook-multiget xmlns:d="DAV:" xmlns:c="urn:ietf:params:xml:ns:carddav"><d:prop><d:getetag/><c:address-data/></d:prop>'.$paths.'</c:addressbook-multiget>';
        [$status, $answer] = $this->exchange($book, 'REPORT', $book->path, $operation, ['Depth' => '1'], $body);

        if (207 !== $status) {
            throw CardDavError::answered($operation, $status);
        }

        $cards = [];
        $read = [];
        $gone = [];

        foreach ($this->multistatus($answer, $operation, $status)->responses() as $response) {
            $href = $book->href($response['href']);

            if (null === $href) {
                throw CardDavError::malformed($operation, $status, 'a path leaves the address book.');
            }

            if (null !== $response['failure']) {
                throw $this->failed($operation, $response['failure'], $status, $book->path === $href ? '' : 'one card of ');
            }

            // A server may escape a path otherwise than it was asked, `@` for `%40`.
            $path = rawurldecode($href);

            if (null !== $response['etag'] && null !== $response['data']) {
                $cards[] = new RemoteCard($href, $response['etag'], $response['data']);
                $read[$path] = $href;
            } elseif ($response['gone']) {
                $gone[$path] = $href;
            }
        }

        $left = array_diff_key(array_combine(array_map(rawurldecode(...), $hrefs), $hrefs), $read);

        return [$cards, array_values($left), [] === array_diff_key($left, $gone)];
    }

    /**
     * The cards at these paths, counted batch after batch: a server may answer with more than it was asked for.
     *
     * @param list<string> $hrefs
     *
     * @return array{list<RemoteCard>, list<string>} the cards, and the paths the server says hold none
     */
    private function changedCards(AddressBook $book, array $hrefs): array
    {
        $cards = [];
        $gone = [];
        $bytes = 0;

        foreach (array_chunk($hrefs, self::BATCH) as $batch) {
            [$read, $without, $allGone] = $this->multiget($book, $batch);

            if (!$allGone) {
                throw CardDavError::malformed('a multiget report', 207, 'a card asked for is missing from the answer.');
            }

            $bytes += array_sum(array_map(static fn (RemoteCard $card): int => self::weigh([$card->href, $card->etag, $card->vcard]), $read));

            if (\count($cards) + \count($read) > $this->maxCards || $bytes > $this->maxBytes) {
                throw CardDavError::beyond('a multiget report', $this->maxCards, $this->maxBytes);
            }

            array_push($cards, ...$read);
            array_push($gone, ...$without);
        }

        return [$cards, $gone];
    }

    /**
     * @param array<string, string> $headers
     *
     * @return array{int, string, array<string, list<string>>} the status, the body and the headers of the answer
     */
    private function exchange(AddressBook $book, string $method, string $href, string $operation, array $headers, ?string $body = null): array
    {
        $options = [
            ...$book->credentials->options(),
            'headers' => $headers,
            'timeout' => 10,
            'max_duration' => 60,
            'max_redirects' => 0,
        ];

        if (null !== $body) {
            $options['body'] = $body;
        }

        try {
            $response = $this->client->request($method, $book->address($href), $options);
            $status = $response->getStatusCode();
            $content = '';

            foreach ($this->client->stream($response) as $chunk) {
                $content .= $chunk->getContent();

                if (\strlen($content) > self::MAX_ANSWER_BYTES) {
                    $response->cancel();

                    throw CardDavError::malformed($operation, $status, 'the answer is too large.');
                }
            }

            return [$status, $content, $response->getHeaders(false)];
        } catch (ExceptionInterface $exception) {
            throw CardDavError::unreachable($operation, $exception);
        }
    }

    private function multistatus(string $answer, string $operation, int $status): Multistatus
    {
        try {
            return Multistatus::read($answer);
        } catch (UnexpectedValueException $unexpectedValueException) {
            throw CardDavError::malformed($operation, $status, $unexpectedValueException->getMessage(), $unexpectedValueException);
        }
    }

    /**
     * @param int $failure the status of one path in an answer of status `status`, 0 when it cannot be read
     */
    private function failed(string $operation, int $failure, int $status, string $of = ''): CardDavError
    {
        return 0 === $failure ? CardDavError::malformed($operation, $status, 'a status cannot be read.') : CardDavError::answered($of.$operation, $failure);
    }

    private function isTokenError(string $answer): bool
    {
        try {
            return Multistatus::read($answer, 'error')->has('valid-sync-token');
        } catch (UnexpectedValueException) {
            return false;
        }
    }

    /**
     * A path of the application, checked to be a card of the address book.
     */
    private static function own(AddressBook $book, string $href): string
    {
        $own = $book->href($href);

        if (null === $own || $own === $book->path) {
            throw new InvalidArgumentException('The path is not a card of the address book.');
        }

        return $own;
    }

    /**
     * @param array<string> $texts
     */
    private static function weigh(array $texts): int
    {
        return array_sum(array_map(\strlen(...), $texts));
    }

    private static function xml(string $text): string
    {
        return htmlspecialchars($text, \ENT_XML1 | \ENT_QUOTES, 'UTF-8');
    }
}
