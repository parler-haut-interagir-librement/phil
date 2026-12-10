<?php

declare(strict_types=1);

namespace Phil\EasyReadBundle\Infrastructure\Form;

use Override;
use Phil\EasyRead\Audience;
use Phil\EasyRead\Exception\InvalidVersion;
use Phil\EasyRead\Level;
use Phil\EasyRead\Text;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * A new version: its level, its locale, its audience — who it is written for and the barriers between them and the
 * source, one per line —, then its text. The data is an array with the keys `level`, a `Level`, `locale`, `audience`,
 * `barriers`, a list of strings, and `text`, ready for `EasyRead::draft()`; the bounds of the library are checked on
 * submission, each on its field.
 *
 * Options: `levels`, the levels offered, both by default; `locales`, the locales offered, those of the configuration
 * `phil_easy_read.locales` by default.
 *
 * @extends AbstractType<array{level: ?Level, locale: ?string, audience: ?string, barriers: list<string>, text: ?string}>
 */
final class DraftType extends AbstractType
{
    /** Stands for the description while the barriers are checked, so that each error goes to its own field. */
    private const string DESCRIPTION_CHECKED_APART = 'audience';

    private readonly FormErrors $errors;

    /**
     * @param list<string> $locales
     */
    public function __construct(
        private readonly array $locales = ['fr', 'en'],
        ?TranslatorInterface $translator = null,
    ) {
        $this->errors = new FormErrors($translator);
    }

    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var list<Level> $levels */
        $levels = $options['levels'];
        /** @var list<string> $locales */
        $locales = $options['locales'];

        $builder
            ->add('level', EnumType::class, [
                'class' => Level::class,
                'choices' => $levels,
                'choice_label' => static fn (Level $level): string => 'level.'.$level->value,
                'label' => 'form.level',
                'expanded' => true,
            ])
            ->add('locale', ChoiceType::class, [
                'choices' => array_combine($locales, $locales),
                'choice_translation_domain' => false,
                'label' => 'form.locale',
            ])
            ->add('audience', TextType::class, [
                'label' => 'form.audience',
                'help' => 'form.audience.help',
                'attr' => ['maxlength' => Text::MAX_LINE],
            ])
            ->add('barriers', TextareaType::class, [
                'label' => 'form.barriers',
                'help' => 'form.barriers.help',
            ])
            ->add('text', TextareaType::class, [
                'label' => 'form.text',
                'attr' => ['maxlength' => Text::MAX_BODY, 'rows' => 12],
            ]);

        $builder->get('barriers')->addModelTransformer(new LinesTransformer());
        $builder->addEventListener(FormEvents::POST_SUBMIT, $this->check(...));
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'levels' => Level::cases(),
            'locales' => $this->locales,
            'translation_domain' => FormErrors::DOMAIN,
        ]);
        $resolver->setAllowedTypes('levels', Level::class.'[]');
        $resolver->setAllowedTypes('locales', 'string[]');
    }

    private function check(FormEvent $event): void
    {
        $form = $event->getForm();
        /** @var array{audience?: ?string, barriers?: list<string>, text?: ?string} $data */
        $data = $form->getData() ?? [];

        try {
            Text::line($data['audience'] ?? '', 'The description of an audience');
        } catch (InvalidVersion) {
            $form->get('audience')->addError($this->errors->error('form.error.audience'));
        }

        try {
            new Audience(self::DESCRIPTION_CHECKED_APART, $data['barriers'] ?? []);
        } catch (InvalidVersion) {
            $form->get('barriers')->addError($this->errors->error('form.error.barriers'));
        }

        try {
            Text::body($data['text'] ?? '');
        } catch (InvalidVersion) {
            $form->get('text')->addError($this->errors->error('form.error.text'));
        }
    }
}
