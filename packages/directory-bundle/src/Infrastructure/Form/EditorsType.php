<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Infrastructure\Form;

use DateTimeImmutable;
use Override;
use Phil\DirectoryBundle\Domain\Model\Listing;
use Phil\IndexingConsent\Indexing;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The editors of a listing — a user to add, by their identifier, and editors to remove —, and who finds it: listed,
 * kept out of search engines, or reachable only by its address —, and whether what it lists is closed, since when.
 *
 * @extends AbstractType<array{add?: ?string, remove?: list<string>, indexing?: Indexing, closed?: bool, closedOn?: ?DateTimeImmutable}>
 */
final class EditorsType extends AbstractType
{
    private readonly FormErrors $errors;

    public function __construct(?TranslatorInterface $translator = null)
    {
        $this->errors = new FormErrors($translator);
    }

    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var list<string> $editors */
        $editors = $options['editors'];
        $latest = $options['latest_closing'];

        $builder
            ->add('add', TextType::class, ['label' => 'phil_directory.editor_to_add', 'required' => false])
            ->add('remove', ChoiceType::class, [
                'label' => 'phil_directory.editors_to_remove',
                'choices' => array_combine($editors, $editors),
                'multiple' => true,
                'expanded' => true,
                'required' => false,
            ])
            ->add('indexing', EnumType::class, [
                'label' => 'phil_directory.indexing',
                'class' => Indexing::class,
                'data' => $options['indexing'],
                'expanded' => true,
                'choice_label' => static fn (Indexing $indexing): string => 'phil_directory.indexing_'.$indexing->value,
            ])
            ->add('closed', CheckboxType::class, ['label' => 'phil_directory.closed', 'required' => false, 'data' => $options['closed']])
            ->add('closedOn', DateType::class, [
                'label' => 'phil_directory.closed_on',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'required' => false,
                'data' => $options['closed_on'],
                'attr' => $latest instanceof DateTimeImmutable ? ['max' => $latest->format('Y-m-d')] : [],
            ]);

        $builder->addEventListener(FormEvents::POST_SUBMIT, function (FormEvent $event) use ($latest): void {
            $add = $event->getForm()->get('add');
            $user = $add->getData();

            if (\is_string($user) && \strlen($user) > Listing::MAX_USER_BYTES) {
                $add->addError($this->errors->error('phil_directory.editor_too_long'));
            }

            $closedOn = $event->getForm()->get('closedOn');
            $day = $closedOn->getData();

            if ($latest instanceof DateTimeImmutable && $day instanceof DateTimeImmutable && $day->format('Y-m-d') > $latest->format('Y-m-d')) {
                $closedOn->addError($this->errors->error('phil_directory.closed_later'));
            }
        });
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['editors' => [], 'indexing' => Indexing::Listed, 'closed' => false, 'closed_on' => null, 'latest_closing' => null, 'translation_domain' => 'phil_directory'])
            ->setAllowedTypes('editors', 'string[]')
            ->setAllowedTypes('closed', 'bool')
            ->setAllowedTypes('closed_on', ['null', DateTimeImmutable::class])
            ->setAllowedTypes('latest_closing', ['null', DateTimeImmutable::class])
            ->setAllowedTypes('indexing', Indexing::class);
    }
}
