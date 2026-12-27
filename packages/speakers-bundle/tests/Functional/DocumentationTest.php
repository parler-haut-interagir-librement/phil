<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Tests\Functional;

use LogicException;
use Phil\Reservation\Interval;
use Phil\SpeakersBundle\Application\Attendee;
use Phil\SpeakersBundle\Application\AttendeeMessages;
use Phil\SpeakersBundle\Application\AvailabilityPlanner;
use Phil\SpeakersBundle\Application\Contract\AttendeeDirectory;
use Phil\SpeakersBundle\Application\Feedbacks;
use Phil\SpeakersBundle\Application\Message\SendSpeakerLink;
use Phil\SpeakersBundle\Application\SpeakerEvents;
use Phil\SpeakersBundle\Application\SpeakerLinks;
use Phil\SpeakersBundle\Application\SpeakerPages;
use Phil\SpeakersBundle\Application\Speakers;
use Phil\SpeakersBundle\Application\Talks;
use Phil\SpeakersBundle\Domain\Contract\SpeakerEventRepository;
use Phil\SpeakersBundle\Domain\Model\Talk;
use Phil\SpeakersBundle\Domain\ValueObject\SpeakerProfile;
use Phil\SpeakersBundle\PhilSpeakersBundle;
use Phil\SpeakersBundle\Tests\Functional\App\TestKernel;
use Phil\SpeakersBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversNothing;
use ReflectionClass;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Extension\ConfigurationExtensionInterface;
use Symfony\Component\DependencyInjection\Loader\YamlFileLoader;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

/**
 * The code the documentation gives to copy, run from its text.
 */
#[CoversNothing]
final class DocumentationTest extends ApplicationTestCase
{
    public function testTheQuickStart(): void
    {
        $this->example('README.md', '/^use .*\\\\Speakers;/m', ['events' => $this->service(SpeakerEvents::class), 'speakers' => $this->service(Speakers::class), 'talks' => $this->service(Talks::class), 'links' => $this->service(SpeakerLinks::class)]);
        self::assertSame(['Maps drawn by hand'], array_map(static fn (Talk $talk): string => $talk->title(), $this->service(Talks::class)->ofEvent('spring-2027')));
        $transport = $this->kernel->getContainer()->get('test.service_container');
        self::assertInstanceOf(ContainerInterface::class, $transport);
        $async = $transport->get('messenger.transport.async');
        self::assertInstanceOf(InMemoryTransport::class, $async);
        self::assertInstanceOf(SendSpeakerLink::class, $async->getSent()[0]->getMessage());
    }

    /**
     * The examples of the pages on the speakers, the space and the feedback, one after the other.
     */
    public function testTheExamplesOfTheServices(): void
    {
        $this->service(Speakers::class)->create(new SpeakerProfile('Ben'), 'ben@example.org');
        $variables = [
            'events' => $this->service(SpeakerEvents::class),
            'speakers' => $this->service(Speakers::class),
            'talks' => $this->service(Talks::class),
            'planner' => $this->service(AvailabilityPlanner::class),
            'pages' => $this->service(SpeakerPages::class),
            'links' => $this->service(SpeakerLinks::class),
            'feedbacks' => $this->service(Feedbacks::class),
            'messages' => $this->service(AttendeeMessages::class),
            'startsAt' => World::moment('2027-04-10 09:00'),
            'endsAt' => World::moment('2027-04-11 18:00'),
            'deadline' => World::moment('2027-04-01 00:00'),
            'from' => World::moment('2027-04-10 10:00'),
            'until' => World::moment('2027-04-10 11:00'),
            'ben' => $this->service(Speakers::class)->search('Ben')[0],
            'attendeeId' => 'zoe',
        ];
        $variables += $this->example('doc/speakers.md', '/reuseOrCreate\(\n/', $variables);
        $this->example('doc/speakers.md', '/editableUntil: \$deadline/', $variables);
        $this->service(SpeakerEvents::class)->invite('spring-2027', $variables['ben']->id);
        $variables += $this->example('doc/speakers.md', '/noteRoom/', $variables, 'use '.Interval::class.';');
        $talk = $variables['talk'] ?? null;
        self::assertInstanceOf(Talk::class, $talk);
        $this->expectOutputString("Sat 09:00 – 18:00\nAna LopesBen");
        $this->example('doc/speakers.md', '/common\(/', $variables);
        $this->example('doc/speakers.md', '/programme\(/', $variables);
        $this->example('doc/space.md', '/issue\(/', $variables);
        $this->example('doc/space.md', '/purge\(/', $variables);
        $this->clock->modify('2027-04-10 16:00');
        $this->example('doc/feedback.md', '/give\(/', $variables);
        self::assertSame([4, 'Zoé'], [$this->service(Feedbacks::class)->of($talk->id, 'zoe')?->rating(), $this->service(Feedbacks::class)->of($talk->id, 'zoe')?->signature()]);
        $this->example('doc/speakers.md', '/->remove\(/', $variables);
        self::assertNull($this->service(SpeakerEventRepository::class)->get('spring-2027'));
    }

    /**
     * The directory of the attendees, over the two classes it says are the application's.
     */
    public function testTheDirectoryOfTheAttendees(): void
    {
        $this->load(<<<'PHP'
            namespace App\Entity {
                final class Registration
                {
                    public function __construct(public string $userId, public string $name, public string $email, public bool $acceptsMail, public ?string $locale = null)
                    {
                    }
                }
            }
            namespace App\Repository {
                use App\Entity\Registration;
                final class RegistrationRepository
                {
                    /** @param array<string, Registration> $registered */
                    public function __construct(public array $registered)
                    {
                    }
                    public function countForSession(string $session): int { return 'session-1' === $session ? count($this->registered) : 0; }
                    /** @return list<Registration> */
                    public function pageForSession(string $session, int $limit, ?string $after): array { return array_slice(array_values(array_filter($this->registered, static fn (Registration $one): bool => null === $after || $one->userId > $after)), 0, $limit); }
                    public function oneForSession(string $session, string $id): ?Registration { return $this->registered[$id] ?? null; }
                }
            }
            PHP);
        $this->load($this->block('doc/extension-points.md', '/class Attendees /'));
        $directory = $this->instance('App\Speakers\Attendees', $this->instance('App\Repository\RegistrationRepository', [
            'ben' => $this->instance('App\Entity\Registration', 'ben', 'Ben', 'ben@example.org', false),
            'zoe' => $this->instance('App\Entity\Registration', 'zoe', 'Zoé', 'zoe@example.org', true, 'fr'),
        ]));
        self::assertInstanceOf(AttendeeDirectory::class, $directory);
        $talk = $this->talk();
        self::assertSame(2, $directory->count($talk));
        self::assertEquals([new Attendee('ben', 'Ben')], $directory->attendees($talk, 1));
        self::assertEquals([new Attendee('zoe', 'Zoé', 'zoe@example.org', 'fr')], $directory->attendees($talk, 5, 'ben'));
        self::assertNull($directory->find($talk, 'unknown'));
    }

    public function testTheConfiguration(): void
    {
        foreach (['doc/configuration.md', 'doc/fr/configuration.md', 'README.md', 'doc/space.md'] as $document) {
            $file = TestKernel::root().'/documented/phil_speakers.yaml';
            new Filesystem()->dumpFile($file, $this->block($document, '/^phil_speakers:/m', 'yaml'));
            $container = new ContainerBuilder();
            $container->registerExtension(new PhilSpeakersBundle()->getContainerExtension() ?? throw new LogicException());
            new YamlFileLoader($container, new FileLocator(\dirname($file)))->load(basename($file));
            $configs = $container->getExtensionConfig('phil_speakers');
            $extension = $container->getExtension('phil_speakers');
            self::assertInstanceOf(ConfigurationExtensionInterface::class, $extension);
            $configuration = $extension->getConfiguration($configs, $container);
            self::assertNotNull($configuration);
            self::assertTrue(new Processor()->processConfiguration($configuration, $configs)['enabled']);
        }
    }

    /**
     * Runs the first example of a document that matches, with these variables.
     *
     * @param array<string, mixed> $variables
     *
     * @return array<string, mixed> its variables once run
     */
    private function example(string $document, string $pattern, array $variables, string $uses = ''): array
    {
        $code = self::block($document, $pattern);
        preg_match_all('/^use .*$/m', $code, $imports);
        $body = "\n\nreturn static function (array \$documented): array {\nextract(\$documented);\n".preg_replace('/^use .*$/m', '', $code)."\n\nreturn get_defined_vars();\n};\n";
        $file = $this->file($uses.$body, implode("\n", $imports[0]));
        $example = require $file;
        self::assertIsCallable($example);
        $after = $example($variables);
        self::assertIsArray($after);

        /** @var array<string, mixed> $after */
        return $after;
    }

    private function instance(string $class, mixed ...$arguments): object
    {
        self::assertTrue(class_exists($class, false));

        return new ReflectionClass($class)->newInstance(...$arguments);
    }

    private function load(string $code): void
    {
        require_once $this->file($code);
    }

    private function file(string $code, string $imports = ''): string
    {
        $file = TestKernel::root().'/documented/'.hash('xxh128', $imports.$code).'.php';
        new Filesystem()->dumpFile($file, "<?php\n\n".$imports."\n".$code);

        return $file;
    }

    /**
     * The first block of code of a document that matches.
     */
    private function block(string $document, string $pattern, string $language = 'php'): string
    {
        preg_match_all('/^```'.$language.'\n(.*?)^```/ms', (string) file_get_contents(\dirname(__DIR__, 2).'/'.$document), $blocks);

        return array_find($blocks[1], static fn (string $block): bool => 1 === preg_match($pattern, $block)) ?? throw new LogicException($document.' no longer shows '.$pattern.'.');
    }
}
