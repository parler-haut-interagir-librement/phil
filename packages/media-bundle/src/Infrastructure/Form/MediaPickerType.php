<?php

declare(strict_types=1);

namespace Phil\MediaBundle\Infrastructure\Form;

use Override;
use Phil\MediaBundle\Domain\Exception\InvalidMedia;
use Phil\MediaBundle\Domain\Model\Media;
use Phil\MediaBundle\Domain\Repository\MediaRepository;
use Phil\MediaBundle\Domain\ValueObject\MediaId;
use Phil\MediaBundle\Infrastructure\Admin\ExplorerAccess;
use Phil\MediaBundle\Infrastructure\Admin\MediaAdminController;
use Phil\MediaBundle\Infrastructure\EasyAdmin\MediaAdmin;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Exception\TransformationFailedException;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * A field that holds a medium: a hidden input with its identifier, the chosen file's name and thumbnail, a button that
 * opens the explorer's picker in a dialog, and one that empties the field. Its data is a `MediaId`, as a column of
 * type `phil_media` keeps it; `collection` opens the picker on a collection. Pair it with the `MediaFile` constraint
 * to limit what may be chosen. On a page of an EasyAdmin dashboard the picker is the explorer grafted on that
 * dashboard, so that a `MediaField` needs no import of the explorer's own routes.
 *
 * With the explorer's access, a medium the user may not use in the explorer is neither shown nor taken: another
 * identifier written into the hidden input is refused, and the name and thumbnail of a medium of a collection closed to
 * the user stay hidden. The medium the field already held is kept and shown.
 *
 * @extends AbstractType<MediaId|null>
 */
final class MediaPickerType extends AbstractType
{
    public function __construct(
        private readonly MediaRepository $media,
        private readonly UrlGeneratorInterface $urls,
        private readonly ?RequestStack $requests = null,
        private readonly ?ExplorerAccess $access = null,
    ) {
    }

    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $held = null;
        $builder->addEventListener(FormEvents::PRE_SUBMIT, static function (FormEvent $event) use (&$held): void {
            $held = self::idOf($event->getForm()->getData());
        });
        $builder->addModelTransformer(new CallbackTransformer(
            static fn (mixed $value): string => self::idOf($value) ?? '',
            function (mixed $value) use (&$held): ?MediaId {
                if (!\is_string($value) || '' === $value) {
                    return null;
                }

                try {
                    $id = MediaId::fromString($value);
                } catch (InvalidMedia $invalidMedia) {
                    throw new TransformationFailedException($invalidMedia->getMessage(), previous: $invalidMedia, invalidMessage: 'This is not a medium.');
                }

                if ($id->value !== $held && !$this->mayUse($this->media->get($id->value))) {
                    throw new TransformationFailedException(\sprintf('The medium %s is closed to the user.', $id->value), invalidMessage: 'This is not a medium.');
                }

                return $id;
            },
        ));
    }

    #[Override]
    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        $value = $form->getViewData();
        $media = \is_string($value) ? $this->media->get($value) : null;
        $collection = $options['collection'];

        // The data of a field whose input was refused is still the medium it held.
        $view->vars['media'] = $media instanceof Media && ($media->id === self::idOf($form->getData()) || $this->mayUse($media)) ? $media : null;
        $view->vars['picker_url'] = $this->urls->generate($this->pickerRoute(), \is_string($collection) ? ['picker' => 1, 'collection' => $collection] : ['picker' => 1]);
    }

    /**
     * Whether the user may choose the medium: without the explorer's access, any medium; an unknown one is left to the
     * `MediaFile` constraint.
     */
    private function mayUse(?Media $media): bool
    {
        return !$this->access instanceof ExplorerAccess || !$media instanceof Media || $this->access->isGranted($media);
    }

    private static function idOf(mixed $data): ?string
    {
        return match (true) {
            $data instanceof MediaId => $data->value,
            $data instanceof Media => $data->id,
            default => null,
        };
    }

    private function pickerRoute(): string
    {
        $request = $this->requests?->getCurrentRequest();

        return $request instanceof Request ? MediaAdmin::routes($request)['index'] : MediaAdminController::INDEX_ROUTE;
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['collection' => null, 'data_class' => null, 'invalid_message' => 'This is not a medium.']);
        $resolver->setAllowedTypes('collection', ['null', 'string']);
    }

    #[Override]
    public function getParent(): string
    {
        return HiddenType::class;
    }

    #[Override]
    public function getBlockPrefix(): string
    {
        return 'phil_media_picker';
    }
}
