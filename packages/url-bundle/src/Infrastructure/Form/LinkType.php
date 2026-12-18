<?php

declare(strict_types=1);

namespace Phil\UrlBundle\Infrastructure\Form;

use Override;
use Phil\UrlBundle\Application\Link\Link;
use Phil\UrlBundle\Application\Link\LinkKind;
use Phil\UrlBundle\Application\Link\LinkKinds;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * A link as an editor sets it, to and from a `Link`: its kind — a web address, an e-mail address, a phone number, a
 * text message, or a kind of the application such as a page or a file — and its value, then the text shown, a new
 * window, a title and a name for screen readers; a download and an anchor when the field asks for them. A value that is
 * none of its kind makes the field invalid.
 *
 * @extends AbstractType<Link|null>
 */
final class LinkType extends AbstractType
{
    public function __construct(
        private readonly LinkKinds $kinds,
    ) {
    }

    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var list<string>|null $names */
        $names = $options['kinds'];
        $kinds = $this->kinds->offered($names);

        $builder
            ->add('kind', ChoiceType::class, [
                'label' => 'phil_url.link.kind',
                'choices' => array_combine(array_map(static fn (LinkKind $kind): string => $kind->label(), $kinds), array_keys($kinds)),
            ])
            ->add('value', TextType::class, ['label' => 'phil_url.link.value', 'required' => $options['required']])
            ->add('text', TextType::class, ['label' => 'phil_url.link.text', 'required' => false])
            ->add('new_window', CheckboxType::class, ['label' => 'phil_url.link.new_window', 'required' => false])
            ->add('title', TextType::class, ['label' => 'phil_url.link.title', 'required' => false])
            ->add('aria_label', TextType::class, ['label' => 'phil_url.link.aria_label', 'required' => false]);

        if (true === $options['download']) {
            $builder->add('download', CheckboxType::class, ['label' => 'phil_url.link.download', 'required' => false]);
        }

        if (true === $options['anchor']) {
            $builder->add('anchor', TextType::class, ['label' => 'phil_url.link.anchor', 'required' => false]);
        }

        /** @var list<string> $rel */
        $rel = $options['rel'];
        $builder->addModelTransformer(new LinkTransformer($this->kinds, $rel));
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => null,
            'invalid_message' => 'This link leads nowhere: its address is not of its kind.',
            'error_bubbling' => false,
        ]);

        $resolver->define('kinds')->default(null)->allowedTypes('string[]', 'null')
            ->info('The names of the kinds offered, in the order of declaration; every kind by default.');
        $resolver->define('download')->default(false)->allowedTypes('bool')
            ->info('Whether the editor may make the link a download.');
        $resolver->define('anchor')->default(false)->allowedTypes('bool')
            ->info('Whether the editor may add an anchor, the part after #.');
        $resolver->define('rel')->default([])->allowedTypes('string[]')
            ->allowedValues(static fn (array $rel): bool => array_all($rel, static fn (mixed $relation): bool => \in_array($relation, LinkKinds::RELATIONS, true)))
            ->info('The relations added to every link of the field: nofollow, sponsored, ugc, external or me.');
    }
}
