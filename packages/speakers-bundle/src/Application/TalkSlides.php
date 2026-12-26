<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Application;

use Phil\SpeakersBundle\Application\Contract\SlideInspector;
use Phil\SpeakersBundle\Application\Contract\SlideStorage;
use Phil\SpeakersBundle\Domain\Contract\TalkRepository;
use Phil\SpeakersBundle\Domain\Enum\Refusal;
use Phil\SpeakersBundle\Domain\Enum\SlidesAudience;
use Phil\SpeakersBundle\Domain\Event\SlidesChanged;
use Phil\SpeakersBundle\Domain\Exception\InputRefused;
use Phil\SpeakersBundle\Domain\Exception\NotFound;
use Phil\SpeakersBundle\Domain\Model\Slides;
use Phil\SpeakersBundle\Domain\Model\Talk;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Uid\Uuid;

/**
 * The slides of the talks: a web address, or a PDF, PowerPoint or OpenDocument file. The type is read from the content
 * of the file, never from its name; a presentation with macros is refused.
 */
final readonly class TalkSlides
{
    public function __construct(
        private TalkRepository $talks,
        private SlideStorage $storage,
        private ClockInterface $clock,
        private ?EventDispatcherInterface $dispatcher = null,
        private ?SlideInspector $inspector = null,
        public int $maxBytes = 52428800,
        public int $perTalk = 10,
    ) {
    }

    /**
     * @throws NotFound     when there is no such talk
     * @throws InputRefused when the address is not one, or the talk has all the slides it may
     */
    public function addAddress(string $talk, string $label, string $url, SlidesAudience $audience = SlidesAudience::Speakers): Slides
    {
        $slides = Slides::at(Uuid::v7()->toRfc4122(), $talk, $label, $url, $audience, $this->clock->now());
        $this->add($slides);
        $this->dispatcher?->dispatch(new SlidesChanged($slides->talk));

        return $slides;
    }

    /**
     * @param string $path a local file, which is copied
     *
     * @throws NotFound     when there is no such talk
     * @throws InputRefused when the file is too large, of another type or not accepted, or the talk has all the slides it may
     */
    public function addFile(string $talk, string $label, string $path, SlidesAudience $audience = SlidesAudience::Speakers): Slides
    {
        $size = is_file($path) ? (int) filesize($path) : 0;

        if ($size < 1 || $size > $this->maxBytes) {
            throw InputRefused::because(Refusal::SlidesSize, ['%max%' => intdiv($this->maxBytes, 1048576)]);
        }

        $type = SlidesType::of($path) ?? throw InputRefused::because(Refusal::SlidesType);

        if ($this->inspector instanceof SlideInspector && !$this->inspector->accepts($path)) {
            throw InputRefused::because(Refusal::SlidesUnsafe);
        }

        $id = Uuid::v7()->toRfc4122();
        $slides = Slides::file($id, $talk, $label, strtolower($talk).'/'.$id.'.'.$type->value, $type->mimeType(), $size, $audience, $this->clock->now());
        $this->storage->write((string) $slides->file, $path);
        $kept = false;

        try {
            $this->add($slides);
            $kept = true;
        } finally {
            if (!$kept) {
                $this->deleteFile($slides);
            }
        }

        // Once the file is kept for good: a listener that fails does not take it away.
        $this->dispatcher?->dispatch(new SlidesChanged($slides->talk));

        return $slides;
    }

    /**
     * Removes slides from a talk, and their file.
     *
     * @throws NotFound when the talk has no such slides
     */
    public function remove(string $talk, string $slides): void
    {
        $found = $this->talks->slides($slides);

        if (!$found instanceof Slides || $found->talk !== strtolower($talk) || !$this->talks->removeSlides($found->id)) {
            throw NotFound::of('slides');
        }

        $this->deleteFile($found);
        $this->dispatcher?->dispatch(new SlidesChanged($found->talk));
    }

    /**
     * Slides anyone may open: those shown to everyone, of a published talk.
     */
    public function published(string $id): ?Slides
    {
        $slides = $this->talks->slides($id);

        return $slides instanceof Slides && SlidesAudience::Everyone === $slides->audience && true === $this->talks->get($slides->talk)?->isPublished() ? $slides : null;
    }

    /**
     * The file of the slides, a stream open for reading; `null` for an address, or when the file is gone.
     *
     * @return resource|null
     */
    public function read(Slides $slides): mixed
    {
        return null === $slides->file ? null : $this->storage->read($slides->file);
    }

    public function deleteFile(Slides $slides): void
    {
        if (null !== $slides->file) {
            $this->storage->delete($slides->file);
        }
    }

    /**
     * @throws NotFound
     * @throws InputRefused
     */
    private function add(Slides $slides): void
    {
        if (!$this->talks->get($slides->talk) instanceof Talk) {
            throw NotFound::of('talk');
        }

        if (!$this->talks->addSlides($slides, $this->perTalk)) {
            throw InputRefused::because(Refusal::TooManySlides, ['%max%' => $this->perTalk]);
        }
    }
}
