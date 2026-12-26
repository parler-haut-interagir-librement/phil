<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Tests\Fixture;

use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Phil\BookingBundle\Application\GuestBookings;
use Phil\BookingBundle\Application\GuestLinks;
use Phil\BookingBundle\Infrastructure\Form\GuestBookingType;
use Phil\BookingBundle\Infrastructure\Forms\FormQuestions;
use Phil\BookingBundle\Infrastructure\Http\AppointmentController;
use Phil\BookingBundle\Infrastructure\Http\BookingController;
use Phil\BookingBundle\Infrastructure\Http\GuestForms;
use Phil\BookingBundle\Infrastructure\Http\Pages;
use Phil\BookingBundle\Infrastructure\Http\ProposalController;
use Phil\BookingBundle\Infrastructure\Http\Refusals;
use Phil\BookingBundle\Infrastructure\RateLimiter\GuestRateLimiter;
use Phil\FormsBundle\Application\HmacEmailDigester;
use Phil\FormsBundle\Application\Submissions;
use Phil\FormsBundle\Domain\Field\FieldType;
use Phil\FormsBundle\Domain\Model\Form;
use Phil\FormsBundle\Domain\ValueObject\Field;
use Phil\FormsBundle\Infrastructure\Doctrine\DoctrineFormRepository;
use Phil\FormsBundle\Infrastructure\Form\EntryType;
use Phil\ReservationBundle\Infrastructure\Translation\ViolationMessages;
use ReflectionClass;
use RuntimeException;
use Symfony\Bridge\Twig\Extension\AssetExtension;
use Symfony\Bridge\Twig\Extension\FormExtension;
use Symfony\Bridge\Twig\Extension\RoutingExtension;
use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\Bridge\Twig\Form\TwigRendererEngine;
use Symfony\Component\Asset\Packages;
use Symfony\Component\Asset\PathPackage;
use Symfony\Component\Asset\VersionStrategy\EmptyVersionStrategy;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Form\Extension\Csrf\CsrfExtension;
use Symfony\Component\Form\Extension\HttpFoundation\HttpFoundationExtension;
use Symfony\Component\Form\Extension\Validator\ValidatorExtension;
use Symfony\Component\Form\FormRenderer;
use Symfony\Component\Form\Forms;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\Loader\PhpFileLoader;
use Symfony\Component\Routing\Matcher\UrlMatcher;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Translation\Loader\PhpFileLoader as CatalogLoader;
use Symfony\Component\Translation\Translator;
use Symfony\Component\Validator\Validation;
use Twig\Environment;
use Twig\Extra\Intl\IntlExtension;
use Twig\Loader\FilesystemLoader;
use Twig\RuntimeLoader\FactoryRuntimeLoader;

/**
 * The pages of the bundle without a kernel: its routes, controllers, forms and templates over a `World`, the questions
 * of the form `intake` kept by `phil/forms-bundle`.
 */
final readonly class Site
{
    public const string SECRET = 'a secret of enough bytes';

    public World $world;

    public SignedIn $signedIn;

    public GuestLinks $addresses;

    public DoctrineFormRepository $forms;

    public FormQuestions $questions;

    public Translator $translator;

    private RouteCollection $routes;

    private Environment $twig;

    /** @var array<string, object> */
    private array $controllers;

    /**
     * @param list<string> $origins the sites that may frame the pages
     */
    public function __construct(?World $world = null, array $origins = [], ?int $limit = null)
    {
        $this->world = $world ?? new World();
        $this->signedIn = new SignedIn();
        $root = \dirname(__DIR__, 2);
        $this->routes = new PhpFileLoader(new FileLocator($root.'/config'))->load('routes.php');
        $urls = new UrlGenerator($this->routes, new RequestContext());
        $this->addresses = new GuestLinks($urls, self::SECRET);
        $this->translator = $this->translator($root);
        $this->twig = $this->twig($root, $urls);
        $this->forms = $this->questionnaires();
        $this->questions = new FormQuestions($this->forms, new Submissions($this->forms, $this->world->clock, new HmacEmailDigester('key')));

        $factory = Forms::createFormFactoryBuilder()
            ->addExtension(new HttpFoundationExtension())
            ->addExtension(new CsrfExtension(new AcceptedTokens()))
            ->addExtension(new ValidatorExtension(Validation::createValidator()))
            ->addTypes([new GuestBookingType(), new EntryType(clock: $this->world->clock)])
            ->getFormFactory();
        $forms = new GuestForms($factory, $this->translator, $this->questions, $this->world->packages, $this->signedIn);
        $refusals = new Refusals(new ViolationMessages($this->translator), $this->translator);
        $pages = new Pages($this->twig, '@PhilBooking/layout.html.twig', $origins);
        $limiter = null === $limit ? null : new GuestRateLimiter(new RateLimiterFactory(['id' => 'guest', 'policy' => 'fixed_window', 'limit' => $limit, 'interval' => '10 minutes'], new InMemoryStorage()), self::SECRET);
        $world = $this->world;
        $bookings = $this->bookings();
        $this->controllers = [
            BookingController::class => new BookingController($world->types, $world->weeks, $bookings, $this->addresses, $world->links, $forms, $refusals, $pages, $world->clock, $limiter),
            AppointmentController::class => new AppointmentController($world->types, $bookings, $this->addresses, $world->reservationRows, $world->weeks, $refusals, $pages, $this->translator, $world->clock),
            ProposalController::class => new ProposalController($world->proposals, $world->invitations, $world->types, $bookings, $this->addresses, $world->weeks, $forms, $refusals, $pages, $world->clock, $limiter),
        ];
    }

    /**
     * @param array<string, mixed> $query
     */
    public function get(string $url, array $query = [], string $locale = 'en'): Response
    {
        return $this->handle(Request::create($url, 'GET', $query), $locale);
    }

    /**
     * @param array<string, mixed> $fields
     */
    public function post(string $url, array $fields = [], string $locale = 'en'): Response
    {
        return $this->handle(Request::create($url, 'POST', $fields), $locale);
    }

    /**
     * The fields of a booking, valid unless others are given.
     *
     * @param array<string, mixed> $fields
     *
     * @return array{booking: array<string, mixed>}
     */
    public static function booking(array $fields = []): array
    {
        return ['booking' => $fields + ['name' => 'Ada', 'email' => 'ada@example.org', 'note' => '', '_token' => 'token']];
    }

    public static function crawl(Response $response): Crawler
    {
        return new Crawler((string) $response->getContent(), 'http://localhost/');
    }

    private function bookings(): GuestBookings
    {
        $world = $this->world;

        return new GuestBookings($world->types, $world->appointments, $world->reservations, $world->reservationRows, $world->guests, $world->links, $world->proposals, $world->clock, $world->dispatcher, $world->deposits, $this->questions, $world->packages, $world->logger);
    }

    private function translator(string $root): Translator
    {
        $translator = new Translator('en');
        $translator->addLoader('php', new CatalogLoader());

        $reservation = is_dir($root.'/../reservation-bundle') ? $root.'/../reservation-bundle' : $root.'/vendor/phil/reservation-bundle';

        foreach (['en', 'fr'] as $locale) {
            $translator->addResource('php', $root.'/translations/phil_booking+intl-icu.'.$locale.'.php', $locale, 'phil_booking+intl-icu');
            $translator->addResource('php', $reservation.'/translations/phil_reservation+intl-icu.'.$locale.'.php', $locale, 'phil_reservation+intl-icu');
        }

        return $translator;
    }

    private function twig(string $root, UrlGenerator $urls): Environment
    {
        $loader = new FilesystemLoader();
        $loader->addPath($root.'/templates', 'PhilBooking');
        $loader->addPath(\dirname((string) new ReflectionClass(FormExtension::class)->getFileName(), 2).'/Resources/views/Form');

        $twig = new Environment($loader, ['strict_variables' => true]);
        $twig->addExtension(new TranslationExtension($this->translator));
        $twig->addExtension(new RoutingExtension($urls));
        $twig->addExtension(new AssetExtension(new Packages(new PathPackage('/', new EmptyVersionStrategy()))));
        $twig->addExtension(new FormExtension($this->translator));
        $twig->addExtension(new IntlExtension());
        $twig->addRuntimeLoader(new FactoryRuntimeLoader([FormRenderer::class => static fn (): FormRenderer => new FormRenderer(new TwigRendererEngine(['form_div_layout.html.twig'], $twig))]));

        return $twig;
    }

    private function questionnaires(): DoctrineFormRepository
    {
        $models = \dirname((string) new ReflectionClass(Form::class)->getFileName());
        $configuration = ORMSetup::createAttributeMetadataConfig([$models], true);
        $configuration->enableNativeLazyObjects(true);

        $entityManager = new EntityManager(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]), $configuration);
        new SchemaTool($entityManager)->createSchema($entityManager->getMetadataFactory()->getAllMetadata());
        $forms = new DoctrineFormRepository($entityManager);
        $forms->save(Form::create('intake', 'Intake', [
            Field::of('goal', 'Your goal', FieldType::Text, true, maxLength: 20),
            Field::of('site', 'Your site', FieldType::Url),
        ]));

        return $forms;
    }

    private function handle(Request $request, string $locale): Response
    {
        $request->setLocale($locale);
        $this->translator->setLocale($locale);
        $this->twig->addGlobal('app', ['request' => $request]);
        $parameters = new UrlMatcher($this->routes, new RequestContext()->fromRequest($request))->match($request->getPathInfo());
        [$class, $method] = \is_array($parameters['_controller']) ? $parameters['_controller'] : [$parameters['_controller'], '__invoke'];
        unset($parameters['_controller'], $parameters['_route']);
        $action = [\is_string($class) ? $this->controllers[$class] ?? null : null, $method];

        if (\in_array($method, ['__invoke', 'cancel', 'move'], true)) {
            $parameters = ['request' => $request] + $parameters;
        }

        $response = \is_callable($action) ? $action(...$parameters) : null;

        return $response instanceof Response ? $response : throw new RuntimeException('A controller answers.');
    }
}
