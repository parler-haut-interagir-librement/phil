<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Tests\Functional;

use Override;
use Phil\SpeakersBundle\Application\SpeakerEvents;
use Phil\SpeakersBundle\Application\SpeakerLinks;
use Phil\SpeakersBundle\Application\Speakers;
use Phil\SpeakersBundle\Application\Talks;
use Phil\SpeakersBundle\Domain\Model\Talk;
use Phil\SpeakersBundle\Domain\ValueObject\SpeakerProfile;
use Phil\SpeakersBundle\Tests\Functional\App\TestKernel;
use Phil\SpeakersBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Response;

/**
 * An application on SQLite, on 1 March 2027: the event `spring` in Toronto, from 10 to 11 April.
 */
abstract class ApplicationTestCase extends TestCase
{
    protected TestKernel $kernel;

    protected KernelBrowser $browser;

    protected MockClock $clock;

    #[Override]
    protected function setUp(): void
    {
        $this->start('test');
    }

    #[Override]
    protected function tearDown(): void
    {
        Clock::set(new NativeClock());
        $this->kernel->shutdown();
        restore_exception_handler();
    }

    protected function start(string $environment): void
    {
        $this->clock = new MockClock('2027-03-01 12:00:00', 'UTC');
        Clock::set($this->clock);
        $this->kernel = new TestKernel($environment, true);
        $this->kernel->boot();
        $this->kernel->resetDatabase();

        $this->browser = new KernelBrowser($this->kernel);
        $this->browser->disableReboot();
        $this->service(SpeakerEvents::class)->save('spring', 'Spring Days', 'America/Toronto', World::moment('2027-04-10 09:00'), World::moment('2027-04-11 18:00'));
    }

    /**
     * A speaker invited to the event, by their identifier.
     */
    protected function speaker(string $name = 'Ana'): string
    {
        $id = $this->service(Speakers::class)->create(new SpeakerProfile($name), strtolower($name).'@example.org')->id;
        $this->service(SpeakerEvents::class)->invite('spring', $id);

        return $id;
    }

    /**
     * A talk published, on 10 April from 10:00 to 11:00.
     */
    protected function talk(string ...$speakers): Talk
    {
        $talk = $this->service(Talks::class)->create('spring', 'Maps', 'By hand', array_values($speakers), 'session-1');
        $this->service(Talks::class)->schedule($talk->id, World::span('2027-04-10 10:00', '2027-04-10 11:00'), 'Room B');

        return $this->service(Talks::class)->publish($talk->id, true);
    }

    protected function token(string $speaker): string
    {
        return $this->service(SpeakerLinks::class)->issue('spring', $speaker)->token;
    }

    protected function space(string $token, string $language = 'en'): Crawler
    {
        return $this->browser->request('GET', '/speakers/space?token='.$token, server: ['HTTP_ACCEPT_LANGUAGE' => $language]);
    }

    /**
     * Fills the form of the page that does this, and sends it with its hidden fields as a browser would.
     *
     * @param array<string, mixed> $values
     */
    protected function submit(string $action, array $values = [], int $number = 0): Crawler
    {
        $form = $this->browser->getCrawler()->filterXPath('//form[input[@name="action" and @value="'.$action.'"]]')->eq($number)->form();

        return $this->browser->submit($form, $values);
    }

    protected function answered(): int
    {
        return $this->response()->getStatusCode();
    }

    protected function response(): Response
    {
        return $this->browser->getResponse();
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $id
     *
     * @return T
     */
    protected function service(string $id): object
    {
        $container = $this->kernel->getContainer();
        $container = $container->has('test.service_container') ? $container->get('test.service_container') : $container;
        self::assertInstanceOf(ContainerInterface::class, $container);
        $service = $container->get($id);
        self::assertInstanceOf($id, $service);

        return $service;
    }
}
