<?php

declare(strict_types=1);

namespace Phil\UrlBundle\Infrastructure\Form;

use Override;
use Phil\Url\TrackingParameters;
use Phil\Url\TypedUrl;
use Phil\UrlBundle\Application\AcceptedUrlTypes;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\UrlType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * A web address in one text field, to and from a `TypedUrl`: its kind is detected among the `types` the field
 * accepts — every international kind by default —, and an address of no accepted kind is invalid. An address typed
 * without its scheme is read as `https://`. With `strip_tracking`, the tracking parameters — `utm_*`, `fbclid`… — are
 * taken out of the address before it is kept.
 *
 * @extends AbstractType<TypedUrl|null>
 */
final class TypedUrlType extends AbstractType
{
    /**
     * @param bool $allowLocalhost whether `localhost` and the names under `.localhost` are read as addresses, in
     *                             development and tests: `phil_url.allow_localhost`
     */
    public function __construct(
        private readonly bool $allowLocalhost = false,
        private readonly TrackingParameters $tracking = new TrackingParameters(),
    ) {
    }

    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->addModelTransformer(new TypedUrlTransformer(AcceptedUrlTypes::sets($options['types']), $this->allowLocalhost, true === $options['strip_tracking'] ? $this->tracking : null));
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => null,
            'default_protocol' => 'https',
            'invalid_message' => 'This address is not one of the accepted kinds.',
            'attr' => ['inputmode' => 'url'],
        ]);

        $resolver
            ->define('types')
            ->default(null)
            ->info('The kinds accepted: an EnumSet, an enum class, cases, or a list of these; every international kind by default.');
        $resolver
            ->define('strip_tracking')
            ->default(false)
            ->allowedTypes('bool')
            ->info('Whether the tracking parameters, utm_* and the click identifiers, are taken out of the address saved.');
    }

    #[Override]
    public function getParent(): string
    {
        return UrlType::class;
    }
}
