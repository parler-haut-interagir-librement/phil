<?php

declare(strict_types=1);

namespace Phil\FormsBundle\Tests\Unit\Infrastructure;

use Override;
use Phil\FormsBundle\Domain\Model\AbandonmentCount;
use Phil\FormsBundle\Domain\Model\Form;
use Phil\FormsBundle\Infrastructure\Doctrine\DoctrineAbandonmentCounts;
use Phil\FormsBundle\Infrastructure\Doctrine\DoctrineFormRepository;
use Phil\FormsBundle\Infrastructure\Http\AbandonmentController;
use Phil\FormsBundle\Tests\Unit\Fixtures\Database;
use Phil\FormsBundle\Tests\Unit\Fixtures\Forms;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * The forms left are counted by field, from the site's own pages only, and nothing else is kept.
 */
#[CoversClass(AbandonmentController::class)]
#[CoversClass(DoctrineAbandonmentCounts::class)]
#[CoversClass(AbandonmentCount::class)]
#[CoversClass(DoctrineFormRepository::class)]
final class AbandonmentTest extends TestCase
{
    private const array NONE = ['name' => 0, 'email' => 0, 'site' => 0, 'born' => 0, 'team' => 0, 'message' => 0, 'consent' => 0];

    private DoctrineFormRepository $repository;

    private DoctrineAbandonmentCounts $counts;

    private Form $form;

    #[Override]
    protected function setUp(): void
    {
        $entityManager = Database::entityManager();
        $this->repository = new DoctrineFormRepository($entityManager);
        $this->counts = new DoctrineAbandonmentCounts($entityManager);
        $this->form = Forms::registration();
        $this->repository->save($this->form);
    }

    public function testEachFieldIsCounted(): void
    {
        self::assertSame(self::NONE, $this->counts->of($this->form));

        self::assertSame(204, $this->leave('team'));
        self::assertSame(204, $this->leave('team', ['HTTP_ORIGIN' => 'http://localhost']), 'a browser without Fetch Metadata names the origin');
        self::assertSame(204, $this->leave('email'));

        self::assertSame([1, 2, 0], [$this->counts->of($this->form)['email'], $this->counts->of($this->form)['team'], $this->counts->of($this->form)['name']]);
    }

    public function testTheCountsOfAFormAreItsOwnAndLeaveWithIt(): void
    {
        $other = Forms::registration('autre');
        $this->repository->save($other);
        $this->counts->add($this->form, 'team');
        $this->counts->add($other, 'team');
        $this->counts->add($other, 'team');

        $this->counts->reset($this->form);
        self::assertSame([0, 2], [$this->counts->of($this->form)['team'], $this->counts->of($other)['team']]);

        $this->counts->add($this->form, 'team');
        $this->repository->remove($other);
        self::assertSame([1, 0], [$this->counts->of($this->form)['team'], $this->counts->of($other)['team']]);
    }

    /**
     * @param array<string, string> $server
     */
    #[DataProvider('refused')]
    public function testWhatIsNotAnAbandonmentIsRefused(int $status, string $field, array $server): void
    {
        self::assertSame($status, $this->leave($field, $server));
        self::assertSame(self::NONE, $this->counts->of($this->form));
    }

    /**
     * @return iterable<string, array{int, string, array<string, string>}>
     */
    public static function refused(): iterable
    {
        yield 'another site' => [403, 'team', ['HTTP_SEC_FETCH_SITE' => 'cross-site', 'HTTP_ORIGIN' => 'http://localhost']];
        yield 'a sibling subdomain' => [403, 'team', ['HTTP_SEC_FETCH_SITE' => 'same-site']];
        yield 'another origin' => [403, 'team', ['HTTP_ORIGIN' => 'https://evil.example']];
        yield 'no origin at all' => [403, 'team', []];
        yield 'an unknown field' => [422, 'other', ['HTTP_SEC_FETCH_SITE' => 'same-origin']];
        yield 'no field' => [422, '', ['HTTP_SEC_FETCH_SITE' => 'same-origin']];
    }

    public function testAClosedFormAnUnknownOneOrTheOptionOffIsNotFound(): void
    {
        self::assertSame(404, $this->leave('team', controller: new AbandonmentController($this->repository, $this->counts)));
        self::assertSame(404, $this->leave('team', key: 'none'));

        $this->form->close();
        self::assertSame(404, $this->leave('team'));
    }

    /**
     * @param array<string, string> $server
     */
    private function leave(string $field, array $server = ['HTTP_SEC_FETCH_SITE' => 'same-origin'], string $key = 'inscription', ?AbandonmentController $controller = null): int
    {
        try {
            return ($controller ?? new AbandonmentController($this->repository, $this->counts, true))(Request::create('/forms/'.$key.'/abandonment', 'POST', ['field' => $field], server: $server), $key)->getStatusCode();
        } catch (HttpException $httpException) {
            return $httpException->getStatusCode();
        }
    }
}
