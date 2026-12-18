<?php

declare(strict_types=1);

namespace Phil\UrlBundle\Infrastructure\Form;

use Override;
use Phil\UrlBundle\Application\Link\Link;
use Phil\UrlBundle\Application\Link\LinkKinds;
use Symfony\Component\Form\DataTransformerInterface;
use Symfony\Component\Form\Exception\TransformationFailedException;

/**
 * The fields of `LinkType` to and from a `Link`.
 *
 * @internal
 *
 * @implements DataTransformerInterface<Link|null, array<string, mixed>>
 */
final readonly class LinkTransformer implements DataTransformerInterface
{
    /**
     * @param list<string> $rel the relations the field adds to every link
     */
    public function __construct(
        private LinkKinds $kinds,
        private array $rel,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    #[Override]
    public function transform(mixed $value): array
    {
        if (!$value instanceof Link) {
            return [];
        }

        return [
            'kind' => $value->kind,
            'value' => $value->value,
            'text' => $value->text,
            'new_window' => $value->newWindow,
            'title' => $value->title,
            'aria_label' => $value->ariaLabel,
            'download' => $value->download,
            'anchor' => $value->anchor,
        ];
    }

    #[Override]
    public function reverseTransform(mixed $value): ?Link
    {
        $fields = \is_array($value) ? $value : [];
        $text = static fn (string $field): ?string => \is_string($fields[$field] ?? null) ? $fields[$field] : null;
        $kind = $text('kind');
        $address = $text('value');

        if (null === $address || '' === trim($address)) {
            return null;
        }

        $link = null === $kind ? null : $this->kinds->link(
            $kind,
            $address,
            $text('text'),
            true === ($fields['new_window'] ?? null),
            $text('title'),
            $text('aria_label'),
            true === ($fields['download'] ?? null),
            $text('anchor'),
            $this->rel,
        );

        if (!$link instanceof Link) {
            throw new TransformationFailedException('This link leads nowhere: its address is not of its kind.');
        }

        return $link;
    }
}
