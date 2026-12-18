<?php

declare(strict_types=1);

namespace Phil\UrlBundle\Tests\Unit\Infrastructure;

use Phil\UrlBundle\Application\Link\EmailLink;
use Phil\UrlBundle\Application\Link\Link;
use Phil\UrlBundle\Application\Link\LinkKinds;
use Phil\UrlBundle\Application\Link\PhoneLink;
use Phil\UrlBundle\Application\Link\WebLink;
use Phil\UrlBundle\Infrastructure\Form\LinkTransformer;
use Phil\UrlBundle\Infrastructure\Form\LinkType;
use Phil\UrlBundle\Tests\Unit\Fixtures\PageLink;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Exception\TransformationFailedException;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\Forms;
use Symfony\Component\OptionsResolver\Exception\InvalidOptionsException;

#[CoversClass(LinkType::class)]
#[CoversClass(LinkTransformer::class)]
final class LinkTypeTest extends TestCase
{
    public function testALinkIsSetByItsKindAndItsAttributes(): void
    {
        $form = $this->forms()->create(LinkType::class, null, ['download' => true, 'anchor' => true, 'rel' => ['nofollow']]);
        $form->submit(['kind' => 'url', 'value' => 'example.com/guide.pdf', 'text' => 'Guide', 'new_window' => '1', 'title' => 'The guide', 'aria_label' => 'Download the guide', 'download' => '1', 'anchor' => 'p2']);

        self::assertTrue($form->isValid());
        $link = $form->getData();
        self::assertInstanceOf(Link::class, $link);
        self::assertSame(
            ['url', 'https://example.com/guide.pdf#p2', 'Guide', true, 'The guide', 'Download the guide', true, 'p2', ['nofollow']],
            [$link->kind, $link->href, $link->text, $link->newWindow, $link->title, $link->ariaLabel, $link->download, $link->anchor, $link->rel],
        );
    }

    public function testTheFieldOffersItsKinds(): void
    {
        $form = $this->forms()->create(LinkType::class);
        $kind = $form->get('kind')->getConfig();

        self::assertSame(['phil_url.link.url' => 'url', 'phil_url.link.email' => 'email', 'phil_url.link.phone' => 'phone', 'phil_url.link.sms' => 'sms', 'Page' => 'page'], $kind->getOption('choices'));
        self::assertSame(['kind', 'value', 'text', 'new_window', 'title', 'aria_label'], array_keys($form->all()));
        self::assertSame(['phil_url.link.kind', 'phil_url.link.value', true, 'phil_url.link.text', false, 'phil_url.link.new_window', false, 'phil_url.link.title', false, 'phil_url.link.aria_label', false], [
            $kind->getOption('label'), $form->get('value')->getConfig()->getOption('label'), $form->get('value')->getConfig()->getOption('required'),
            $form->get('text')->getConfig()->getOption('label'), $form->get('text')->getConfig()->getOption('required'),
            $form->get('new_window')->getConfig()->getOption('label'), $form->get('new_window')->getConfig()->getOption('required'),
            $form->get('title')->getConfig()->getOption('label'), $form->get('title')->getConfig()->getOption('required'),
            $form->get('aria_label')->getConfig()->getOption('label'), $form->get('aria_label')->getConfig()->getOption('required'),
        ]);
        self::assertSame(['This link leads nowhere: its address is not of its kind.', false, null], [$form->getConfig()->getOption('invalid_message'), $form->getConfig()->getOption('error_bubbling'), $form->getConfig()->getOption('data_class')]);

        $chosen = $this->forms()->create(LinkType::class, null, ['kinds' => ['page', 'email'], 'download' => true, 'anchor' => true, 'required' => false]);
        self::assertSame(['phil_url.link.email' => 'email', 'Page' => 'page'], $chosen->get('kind')->getConfig()->getOption('choices'));
        self::assertSame([false, 'phil_url.link.download', false, 'phil_url.link.anchor', false], [
            $chosen->get('value')->getConfig()->getOption('required'),
            $chosen->get('download')->getConfig()->getOption('label'), $chosen->get('download')->getConfig()->getOption('required'),
            $chosen->get('anchor')->getConfig()->getOption('label'), $chosen->get('anchor')->getConfig()->getOption('required'),
        ]);
    }

    public function testAValueOfAnotherKindIsInvalid(): void
    {
        $form = $this->forms()->create(LinkType::class);
        $form->submit(['kind' => 'phone', 'value' => 'javascript:alert(1)']);

        self::assertFalse($form->isValid());
        self::assertNull($form->getData());
        self::assertSame('This link leads nowhere: its address is not of its kind.', $form->getErrors()[0]->getMessage());
    }

    public function testAnEmptyValueIsNoLink(): void
    {
        $form = $this->forms()->create(LinkType::class, null, ['required' => false]);
        $form->submit(['kind' => 'url', 'value' => '  ']);

        self::assertTrue($form->isValid());
        self::assertNull($form->getData());
    }

    public function testALinkIsShownInItsFields(): void
    {
        $link = new Link('email', 'ada@example.com', 'mailto:ada@example.com', 'Ada', true, 'Write', 'Write to Ada', false, 'x', []);
        $form = $this->forms()->create(LinkType::class, $link, ['anchor' => true, 'download' => true]);

        self::assertSame(['email', 'ada@example.com', 'Ada', true, 'Write', 'Write to Ada', false, 'x'], array_map(static fn (FormInterface $child): mixed => $child->getData(), array_values($form->all())));
    }

    public function testTheTransformerReadsWhatTheFieldsGive(): void
    {
        $transformer = new LinkTransformer($this->kinds(), []);

        self::assertSame([], $transformer->transform(null));
        self::assertNull($transformer->reverseTransform(null));
        self::assertNull($transformer->reverseTransform(['kind' => 'url']));
        self::assertNull($transformer->reverseTransform(['kind' => 'url', 'value' => '  ']));
        self::assertNull($transformer->reverseTransform(['kind' => 'url', 'value' => 42]));
        self::assertSame([false, false], [$transformer->reverseTransform(['kind' => 'page', 'value' => '1', 'new_window' => 'yes', 'download' => 1])?->newWindow, $transformer->reverseTransform(['kind' => 'page', 'value' => '1', 'download' => 1])?->download]);
        self::assertSame('Page 1', $transformer->reverseTransform(['kind' => 'page', 'value' => '1', 'text' => 3])?->text);

        $this->expectException(TransformationFailedException::class);
        $this->expectExceptionMessageIsOrContains('This link leads nowhere: its address is not of its kind.');

        $transformer->reverseTransform(['value' => '1']);
    }

    public function testOnlyKnownRelationsAreOptions(): void
    {
        $this->expectException(InvalidOptionsException::class);

        $this->forms()->create(LinkType::class, null, ['rel' => ['opener']]);
    }

    private function kinds(): LinkKinds
    {
        return new LinkKinds([new WebLink(), new EmailLink(), new PhoneLink(), new PhoneLink(sms: true), new PageLink()]);
    }

    private function forms(): FormFactoryInterface
    {
        return Forms::createFormFactoryBuilder()->addType(new LinkType($this->kinds()))->getFormFactory();
    }
}
