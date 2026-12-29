<?php

declare(strict_types=1);

namespace Phil\ContentBundle\Application\Publication;

use Phil\ContentBundle\Application\Persistence\ContentTransaction;
use Phil\ContentBundle\Domain\Content\ContentRoot;
use Phil\ContentBundle\Domain\Contract\WorkingCopyRepository;
use Phil\ContentBundle\Domain\Dimension\Stage;
use Phil\ContentBundle\Domain\Exception\ContentNotFound;
use Phil\ContentBundle\Domain\Exception\InvalidContent;
use Phil\ContentBundle\Domain\Repository\ContentRootRepository;
use Phil\ContentBundle\Domain\Repository\DimensionContentRepository;
use Phil\ContentBundle\Domain\ValueObject\ContentReference;
use Phil\LocaleDimensions\Exception\InvalidLocaleDimension;
use Phil\LocaleDimensions\Version;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Erases one older version of a content, to answer a request under Québec's Law 25 (article 28) or the GDPR
 * (article 17): its draft rows, shared and localized, are removed, so that neither the archive nor a comparison reads
 * them again (`ContentArchive`). The other versions keep their numbers.
 *
 * - **Only an older version, served to no reader.** The latest version is where the drafts are edited, and a live
 *   locale is read from the version it was published from: revise the content, publish it, then erase the older
 *   version. Whatever a later version repeats of the erased one stays in that later version.
 * - **The working copies go too.** Which version an autosave or a named draft was written from is not known, so the
 *   erasure removes every one of the content, of every author and in every locale.
 * - **Once.** A version erased already removes only the working copies kept since; without any, nothing is announced.
 * - **Traced without what was erased.** The `VersionErased` event carries identifiers only, and is dispatched inside
 *   the erasure's transaction, so that a trail that fails to record it leaves the version as it was.
 */
final readonly class VersionErasure
{
    /** The rule of an audit identifier of phil/audit-bundle, so that the trail records the values as they are given. */
    private const string IDENTIFIER = '/^[A-Za-z0-9][A-Za-z0-9._:-]{0,127}$/D';

    public function __construct(
        private ContentRootRepository $roots,
        private DimensionContentRepository $rows,
        private ContentTransaction $transaction,
        private ?EventDispatcherInterface $dispatcher = null,
        private ?WorkingCopyRepository $workingCopies = null,
    ) {
    }

    /**
     * @param string      $by      who erases, as the application identifies its members
     * @param string|null $request the request the erasure answers, such as an erasure request of phil/privacy-bundle
     *
     * @return int how many draft rows were removed, the working copies aside; 0 when the version was erased already
     *
     * @throws ContentNotFound when the content or the version does not exist
     * @throws InvalidContent  when the version is the latest or is live, or an identifier is not one
     */
    public function erase(ContentReference $reference, int $version, string $by, ?string $request = null): int
    {
        $this->identifier('Who erases', $by);

        if (null !== $request) {
            $this->identifier('A request reference', $request);
        }

        $root = $this->roots->find($reference) ?? throw ContentNotFound::forReference($reference);
        $erased = $this->version($root, $version);

        if ([] !== $this->rows->findAll($root, Stage::Live, $erased)) {
            throw InvalidContent::because(\sprintf('A locale is live from version %d: publish a later version first, then erase it.', $version));
        }

        return $this->transaction->run(function () use ($root, $erased, $reference, $by, $request): int {
            $this->roots->lock($root);
            $rows = $this->rows->findAll($root, Stage::Draft, $erased);
            $copies = [];

            foreach ($rows as $row) {
                $this->rows->remove($row);
            }

            if ($this->workingCopies instanceof WorkingCopyRepository) {
                foreach ($copies = $this->workingCopies->findAllOf($reference) as $copy) {
                    $this->workingCopies->remove($copy);
                }
            }

            if ([] !== $rows || [] !== $copies) {
                $this->transaction->flush();
                $this->dispatcher?->dispatch(new VersionErased($reference->toString(), $erased->number, \count($rows), \count($copies), $by, $request));
            }

            return \count($rows);
        });
    }

    /**
     * @throws ContentNotFound
     * @throws InvalidContent
     */
    private function version(ContentRoot $root, int $number): Version
    {
        $latest = $this->rows->latestVersion($root, Stage::Draft);

        try {
            $version = Version::of($number);
        } catch (InvalidLocaleDimension) {
            throw ContentNotFound::inStage(Stage::Draft, null);
        }

        if (!$latest instanceof Version || $number > $latest->number) {
            throw ContentNotFound::inStage(Stage::Draft, null);
        }

        if ($number === $latest->number) {
            throw InvalidContent::because('The latest version is where the drafts are edited: revise the content first, then erase the older version.');
        }

        return $version;
    }

    /**
     * @throws InvalidContent
     */
    private function identifier(string $what, string $value): void
    {
        if (1 !== preg_match(self::IDENTIFIER, $value)) {
            throw InvalidContent::because(\sprintf('%s is 1 to 128 letters, digits, ".", "_", ":" or "-", starting with a letter or a digit.', $what));
        }
    }
}
