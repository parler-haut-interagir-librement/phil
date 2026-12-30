<?php

declare(strict_types=1);

namespace Phil\FormsBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManager;
use Override;
use Phil\FormsBundle\Application\HmacEmailDigester;
use Phil\FormsBundle\Application\SentKeys;
use Phil\FormsBundle\Application\Submissions;
use Phil\FormsBundle\Domain\Exception\AlreadySent;
use Phil\FormsBundle\Domain\Field\FieldType;
use Phil\FormsBundle\Domain\Model\Form;
use Phil\FormsBundle\Domain\ValueObject\Field;
use Phil\FormsBundle\Infrastructure\Doctrine\DoctrineFormRepository;
use Phil\FormsBundle\Infrastructure\Form\EntryType;
use Phil\FormsBundle\Infrastructure\Http\FormController;
use Phil\FormsBundle\Tests\Unit\Fixtures\Database;
use Phil\FormsBundle\Tests\Unit\Fixtures\Forms;
use Phil\FormsBundle\Tests\Unit\Fixtures\SpamProtectionOption;
use Phil\SpamProtection\Inspection\Inspection;
use Phil\SpamProtection\Inspection\Signal;
use Phil\SpamProtectionBundle\Infrastructure\Form\SpamProtectionTypeExtension;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Form\AbstractTypeExtension;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\HttpFoundation\HttpFoundationExtension;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\Forms as FormFactories;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

/**
 * Two requests of the same page that both pass the spam protection, as with a store of used tokens that is not atomic:
 * the database keeps the first.
 */
#[CoversClass(DoctrineFormRepository::class)]
#[CoversClass(Submissions::class)]
#[CoversClass(FormController::class)]
#[CoversClass(AlreadySent::class)]
final class SentTwiceTest extends TestCase
{
    private EntityManager $entityManager;

    private DoctrineFormRepository $repository;

    private Submissions $submissions;

    private Form $form;

    #[Override]
    protected function setUp(): void
    {
        $this->entityManager = Database::entityManager();
        $this->repository = new DoctrineFormRepository($this->entityManager);
        $this->submissions = new Submissions($this->repository, new MockClock('2026-11-01'), new HmacEmailDigester('key'), places: $this->repository);
        $this->form = Form::create('atelier', 'Atelier', [Field::of('session', 'Séance', FieldType::Choice, choices: ['Matin'], capacities: ['Matin' => 5])]);
        $this->repository->save($this->form);
    }

    public function testTheSecondEntryOfAPageIsNotKeptAndGivesItsPlaceBack(): void
    {
        self::assertFalse($this->repository->wasSent('k'));
        $entry = $this->submissions->submit($this->form, ['session' => 'Matin'], sentKey: 'k');
        self::assertSame('k', $entry->sentKey);
        self::assertTrue($this->repository->wasSent('k'));

        try {
            $this->submissions->submit($this->form, ['session' => 'Matin'], sentKey: 'k');
            self::fail('kept twice');
        } catch (AlreadySent $alreadySent) {
            self::assertSame('This page was already sent, and its entry kept.', $alreadySent->getMessage());
            self::assertInstanceOf(UniqueConstraintViolationException::class, $alreadySent->getPrevious());
        }

        self::assertSame(1, $this->repository->taken($this->form, 'session', 'Matin'));
        self::assertEquals(1, $this->entityManager->getConnection()->fetchOne('SELECT COUNT(*) FROM phil_form_entry'));
    }

    public function testEntriesWithoutAPageAreAsManyAsSent(): void
    {
        $this->submissions->submit($this->form, ['session' => 'Matin']);
        $this->submissions->submit($this->form, ['session' => 'Matin']);

        self::assertCount(2, $this->repository->entries($this->form));
    }

    public function testAnotherViolationIsLeftAsItIs(): void
    {
        $entry = $this->form->submit([], new DateTimeImmutable(), sentKey: 'k');

        $this->expectException(UniqueConstraintViolationException::class);
        $this->repository->save($entry, Forms::registration('atelier'));
    }

    public function testThePageIsAnsweredAsTheFirstTime(): void
    {
        $first = $this->send(['session' => 'Matin']);
        $second = $this->send(['session' => 'Matin']);

        self::assertSame([303, 303], [$first->getStatusCode(), $second->getStatusCode()]);
        self::assertSame('/forms/atelier?sent=1', $second->headers->get('Location'));
        self::assertEquals(1, $this->entityManager->getConnection()->fetchOne('SELECT COUNT(*) FROM phil_form_entry'));
    }

    public function testAPageWithoutATokenHasNoKey(): void
    {
        self::assertSame(303, $this->send(['session' => 'Matin'], '')->getStatusCode());
        self::assertSame(303, $this->send(['session' => 'Matin'], '')->getStatusCode());
        self::assertSame([null, null], $this->entityManager->getConnection()->fetchFirstColumn('SELECT sent_key FROM phil_form_entry'));
    }

    public function testARefusedPageIsAnsweredAsTheFirstTimeOnlyWhenItsEntryIsKept(): void
    {
        $unknown = $this->send(['session' => 'Matin'], refusal: Signal::TokenReplayed);
        self::assertSame([422, 'replayed'], [$unknown->getStatusCode(), $unknown->getContent()]);

        $this->send(['session' => 'Matin']);
        self::assertSame(303, $this->send(['session' => 'Matin'], refusal: Signal::TokenReplayed)->getStatusCode());
        self::assertEquals(1, $this->entityManager->getConnection()->fetchOne('SELECT COUNT(*) FROM phil_form_entry'));
    }

    public function testOnlyAUsedTokenSaysThePageWasSent(): void
    {
        $other = $this->send(['session' => 'Matin'], refusal: Signal::HoneypotFilled);
        self::assertSame([422, 'refused'], [$other->getStatusCode(), $other->getContent()]);
    }

    public function testWithoutKeysOrTheirStoreEachPageIsAnEntry(): void
    {
        self::assertSame(422, $this->send(['session' => 'Matin'], refusal: Signal::TokenReplayed, sentForms: false)->getStatusCode());
        self::assertSame(303, $this->send(['session' => 'Matin'], sentKeys: false)->getStatusCode());
        self::assertSame(303, $this->send(['session' => 'Matin'], sentKeys: false)->getStatusCode());
        self::assertCount(2, $this->repository->entries($this->form));
    }

    /**
     * @param array<string, string> $values
     * @param ?Signal               $refusal what the spam protection refuses the page for
     */
    private function send(array $values, string $token = 'token', ?Signal $refusal = null, bool $sentKeys = true, bool $sentForms = true): Response
    {
        $factory = FormFactories::createFormFactoryBuilder()
            ->addExtension(new HttpFoundationExtension())
            ->addTypeExtension(new SpamProtectionOption())
            ->addTypeExtension(new class($refusal) extends AbstractTypeExtension {
                public function __construct(
                    private readonly ?Signal $refusal,
                ) {
                }

                #[Override]
                public function buildForm(FormBuilderInterface $builder, array $options): void
                {
                    $builder->add(SpamProtectionTypeExtension::TOKEN, HiddenType::class, ['mapped' => false]);

                    if ($this->refusal instanceof Signal) {
                        $error = new FormError('refused', cause: Inspection::clean()->with($this->refusal));
                        $builder->addEventListener(FormEvents::POST_SUBMIT, static fn (FormEvent $event): FormInterface => $event->getForm()->addError($error));
                    }
                }

                #[Override]
                public static function getExtendedTypes(): iterable
                {
                    return [EntryType::class];
                }
            })
            ->addType(new EntryType())
            ->getFormFactory();
        $controller = new FormController($this->repository, $this->submissions, $factory, new Environment(new ArrayLoader(['page' => "{{ replayed ? 'replayed' : 'refused' }}"])), 'page', sentKeys: $sentKeys ? new SentKeys('key') : null, sentForms: $sentForms ? $this->repository : null);

        return $controller(Request::create('/forms/atelier', 'POST', ['phil_form' => $values + [SpamProtectionTypeExtension::TOKEN => $token]]), 'atelier');
    }
}
