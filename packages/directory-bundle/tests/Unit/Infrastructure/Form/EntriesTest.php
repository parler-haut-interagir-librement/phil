<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Tests\Unit\Infrastructure\Form;

use Phil\Contact\ContactCard;
use Phil\Contact\ContactCardArray;
use Phil\Contact\Email;
use Phil\DirectoryBundle\Application\Genre;
use Phil\DirectoryBundle\Domain\ValueObject\ListingContact;
use Phil\DirectoryBundle\Infrastructure\Form\ListingContactType;
use Phil\DirectoryBundle\Infrastructure\Form\ListingType;
use Phil\DirectoryBundle\Infrastructure\Form\PriceLineType;
use Phil\DirectoryBundle\Infrastructure\Form\WrittenEntries;
use Phil\MoneyBundle\Application\AcceptedCurrencies;
use Phil\MoneyBundle\Infrastructure\Form\MoneyType;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\Forms;
use Symfony\Component\Translation\Loader\ArrayLoader;
use Symfony\Component\Translation\Translator;

/**
 * The contact cards and the prices in the form of a listing.
 */
#[CoversClass(ListingType::class)]
#[CoversClass(ListingContactType::class)]
#[CoversClass(PriceLineType::class)]
#[CoversClass(WrittenEntries::class)]
final class EntriesTest extends TestCase
{
    public function testEmptyEntriesFollowThoseWritten(): void
    {
        $form = $this->form();
        self::assertSame([[0], [0, 1, 2]], [array_keys($form->get('contacts')->all()), array_keys($form->get('prices')->all())]);

        $written = $this->form($this->draft());
        self::assertSame([[0, 1, 2], [0, 1, 2, 3, 4]], [array_keys($written->get('contacts')->all()), array_keys($written->get('prices')->all())]);
        self::assertSame([1, 2, null], array_map(static fn (FormInterface $entry): mixed => $entry->get('position')->getData(), $written->get('contacts')->all()));
        self::assertSame([1, 2, null, null, null], array_map(static fn (FormInterface $entry): mixed => $entry->get('position')->getData(), $written->get('prices')->all()));
        self::assertSame(['min' => 1], $form->get('prices')->get('0')->get('position')->getConfig()->getOption('attr'));
        self::assertSame(['maxlength' => 255], $form->get('prices')->get('0')->get('label')->getConfig()->getOption('attr'));
        self::assertSame(['maxlength' => 255], $form->get('prices')->get('0')->get('note')->getConfig()->getOption('attr'));
        self::assertSame([[], []], [ListingType::fromContent([], $this->genre())['contacts'], ListingType::fromContent([], $this->genre())['prices']]);
        self::assertArrayNotHasKey('contacts', ListingType::fromContent($this->draft(), new Genre('club', 'clubs', 'Clubs')));
        self::assertArrayNotHasKey('prices', ListingType::fromContent($this->draft(), new Genre('club', 'clubs', 'Clubs')));
    }

    public function testNothingIsAskedForInAnEntry(): void
    {
        $form = $this->form();

        foreach (['contacts' => ['card', 'public', 'account', 'position', 'remove'], 'prices' => ['label', 'amount', 'free', 'note', 'position', 'remove']] as $list => $fields) {
            $entry = $form->get($list)->get('0');
            self::assertSame($fields, array_keys($entry->all()));
            self::assertFalse($form->get($list)->getConfig()->getRequired());
            self::assertFalse($entry->getConfig()->getErrorBubbling());

            foreach ($entry->all() as $field) {
                self::assertFalse($field->getConfig()->getRequired(), $field->getName());
            }
        }
    }

    public function testTheFieldsOfAnEntryAreNamed(): void
    {
        $form = $this->form();

        foreach ([
            'contacts' => ['card' => false, 'public' => 'contact_public', 'account' => 'contact_account', 'position' => 'position', 'remove' => 'entry_remove'],
            'prices' => ['label' => 'price_label', 'amount' => 'price_amount', 'free' => 'price_free', 'note' => 'price_note', 'position' => 'position', 'remove' => 'entry_remove'],
        ] as $list => $labels) {
            $entry = $form->get($list)->get('0');
            self::assertSame([false, false, 'phil_directory'], [$form->get($list)->getConfig()->getOption('label'), $entry->getConfig()->getOption('label'), $entry->getConfig()->getOption('translation_domain')]);
            self::assertFalse($form->get($list)->getConfig()->hasAttribute('prototype'));

            foreach ($labels as $name => $label) {
                self::assertSame(false === $label ? false : 'phil_directory.'.$label, $entry->get($name)->getConfig()->getOption('label'));
            }
        }
    }

    public function testWhatIsNoEntryIsNotRead(): void
    {
        self::assertSame([['position' => 1], []], WrittenEntries::ordered([null, [], 'x', ['position' => 1]], static fn (array $entry): array => $entry));
        self::assertSame([], WrittenEntries::ordered(null, static fn (array $entry): array => $entry));
    }

    public function testAFormSaysWhatItAskedForOnly(): void
    {
        $hours = ['timezone' => 'America/Toronto', 'week' => [1 => '09:00-17:00'], 'specials' => []];
        $card = ContactCardArray::from(ContactCard::of('Ada'));
        $text = ['excerptTitle' => 'A', 'slug' => 'a', 'excerptDescription' => 'B', 'bodySource' => 'C'];
        $draft = ['fields' => ['founded' => 1902], 'categories' => ['a'], 'openingHours' => $hours, 'contact' => $card, 'location' => '45.5,-73.6', 'related' => ['heard_on' => ['x']]] + $text;
        $all = new Genre('shop', 'shops', 'Shops', 'shop', 'shops', true);

        $form = ListingType::fromContent($draft, $all);
        self::assertSame(['A', 'a', 'B', 'C'], [$form['excerptTitle'], $form['slug'], $form['excerptDescription'], $form['bodySource']]);
        self::assertEqualsCanonicalizing(['address' => null, 'bodyFormat' => 'markdown'] + $draft, ListingType::toContent(['secret' => 'x'] + $form));
        self::assertSame(['fields' => [], 'categories' => [], 'openingHours' => null], \array_slice(ListingType::fromContent([], $all), 0, 3));

        foreach ([null, new Genre('club', 'clubs', 'Clubs')] as $plain) {
            self::assertSame(['excerptTitle', 'slug', 'excerptDescription', 'bodySource', 'contact', 'address', 'location', 'related'], array_keys(ListingType::fromContent($draft, $plain)));
        }

        $empty = array_fill_keys(['excerptTitle', 'slug', 'excerptDescription', 'bodySource', 'bodyFormat', 'contact', 'address', 'location'], null);
        self::assertSame($empty, ListingType::toContent(['contact' => ContactCard::of()]));
        self::assertSame(['openingHours' => null] + $empty, ListingType::toContent(['openingHours' => null]));
    }

    public function testThePricesAreRankedWhateverTheirKeys(): void
    {
        $form = ListingType::fromContent(['prices' => [4 => ['label' => 'A', 'free' => true], 'x' => ['label' => 'B', 'free' => true]]], $this->genre());
        self::assertIsArray($form['prices']);
        self::assertSame([0, 1], array_keys($form['prices']));
        self::assertSame([1, 2], array_column($form['prices'], 'position'));
    }

    public function testTheDraftComesBackAsItWas(): void
    {
        $draft = $this->draft();
        $form = $this->form($draft);
        $values = [];

        foreach (['contacts', 'prices'] as $list) {
            foreach ($form->get($list)->all() as $name => $entry) {
                $values[$list][$name] = $this->values($entry);
            }
        }

        $form->submit(['excerptTitle' => 'A'] + $values);
        self::assertSame('', (string) $form->getErrors(true));
        $content = $this->content($form);
        self::assertSame([$draft['contacts'], $draft['prices']], [$content['contacts'], $content['prices']]);
    }

    public function testTheRankOrdersTheEntriesAndTheBoxRemovesOne(): void
    {
        $form = $this->form();
        $free = static fn (string $label, string $position): array => ['label' => $label, 'free' => '1', 'position' => $position];
        $form->submit(['prices' => [
            $free('Sans rang', ''), $free('Trois', '3'), $free('Un', '1'), $free('Aussi trois', '3'), ['remove' => '1'] + $free('Retirée', '2'),
            ['label' => ' ', 'position' => '1', 'amount' => ['amount' => '', 'currency' => 'USD']], 'x',
        ], 'contacts' => 'x']);

        $content = $this->content($form);
        self::assertIsArray($content['prices']);
        self::assertSame(['Un', 'Trois', 'Aussi trois', 'Sans rang'], array_column($content['prices'], 'label'));
        self::assertSame([], $content['contacts']);
    }

    public function testAnEntryThatSaysTooLittleIsRefusedOnItsField(): void
    {
        $form = $this->form();
        $form->submit([
            'contacts' => [['account' => 'ada'], ['card' => ['emails' => ['x']]], ['card' => ['name' => 'Ada'], 'account' => str_repeat('a', 256)], ['card' => ['name' => 'Ada'], 'account' => str_repeat('a', 255)]],
            'prices' => [
                ['free' => '1'],
                ['label' => 'A'],
                ['label' => 'A', 'amount' => ['amount' => '0', 'currency' => 'CAD']],
                ['label' => 'A', 'amount' => ['amount' => 'x', 'currency' => 'CAD']],
                ['label' => 'A', 'amount' => ['amount' => '1', 'currency' => 'CAD'], 'free' => '1'],
                ['label' => str_repeat('é', 256), 'note' => str_repeat('é', 256), 'free' => '1'],
                ['label' => str_repeat('é', 255), 'note' => str_repeat('é', 255), 'free' => '1'],
            ],
        ]);

        self::assertSame([
            ['contact_empty'], ['This value is not a valid email address.'], ['editor_too_long'], [],
        ], $this->errors($form->get('contacts')));
        self::assertCount(1, $form->get('contacts')->get('2')->get('account')->getErrors());
        self::assertSame([
            ['price_label_empty'], ['price_amount_empty'], ['price_amount_empty'], ['This value is not a valid money amount.'], ['price_free_amount'], ['words_long', 'words_long'], [],
        ], $this->errors($form->get('prices')));
        self::assertCount(1, $form->get('prices')->get('4')->get('amount')->getErrors());
        $long = $form->get('prices')->get('5')->get('label')->getErrors()[0];
        self::assertSame(['%max%' => 255], $long->getMessageParameters());
    }

    public function testACurrencyTheSiteNoLongerOffersStaysOfferedToItsAmount(): void
    {
        $draft = ['prices' => [['label' => 'A', 'amount' => '5', 'currency' => 'EUR'], ['label' => 'B', 'amount' => '5', 'currency' => 'USD'], ['label' => 'C', 'free' => true]]];
        $entries = $this->form($draft)->get('prices')->all();

        self::assertSame([['CAD', 'USD', 'EUR'], ['CAD', 'USD'], ['CAD', 'USD'], ['CAD', 'USD']], array_map(static fn (FormInterface $entry): mixed => $entry->get('amount')->getConfig()->getOption('currencies'), \array_slice($entries, 0, 4)));
        self::assertSame(['phil_directory.price_amount', false], [$entries[0]->get('amount')->getConfig()->getOption('label'), $entries[0]->get('amount')->getConfig()->getRequired()]);

        // With one currency, an amount in another one keeps its own.
        $form = $this->form($draft, ['CAD']);
        self::assertSame(['CAD', 'EUR'], $form->get('prices')->get('0')->get('amount')->getConfig()->getOption('currencies'));
    }

    public function testTheFieldsOfAnAmountAreNamedForAScreenReader(): void
    {
        $translator = new Translator('fr');
        $translator->addLoader('array', new ArrayLoader());
        $translator->addResource('array', ['phil_directory.price_currency' => 'Devise'], 'fr', 'phil_directory');

        foreach (['Devise' => $translator, 'phil_directory.price_currency' => null] as $label => $given) {
            $amount = $this->form(translator: $given)->createView()['prices'][0]['amount'];
            self::assertSame('listing_prices_0_amount', $amount->vars['id']);
            self::assertSame(['id' => 'listing_prices_0_amount_label'], $amount->vars['label_attr']);
            self::assertIsArray($amount['amount']->vars['attr']);
            self::assertSame('listing_prices_0_amount_label', $amount['amount']->vars['attr']['aria-labelledby'] ?? null);
            self::assertIsArray($amount['currency']->vars['attr']);
            self::assertSame($label, $amount['currency']->vars['attr']['aria-label'] ?? null);
        }

        self::assertArrayNotHasKey('currency', $this->form(currencies: ['CAD'])->createView()['prices'][0]['amount']->children);
    }

    /**
     * @return array{contacts: list<array<string, mixed>>, prices: list<array<string, mixed>>}
     */
    private function draft(): array
    {
        return [
            'contacts' => [
                ListingContact::of(ContactCard::of('Ada', emails: [Email::of('ada@example.org')]), true, 'ada')->toArray(),
                ListingContact::of(ContactCard::of(title: 'Presse'))->toArray(),
            ],
            'prices' => [
                ['label' => 'Adulte', 'free' => false, 'amount' => '25.50', 'currency' => 'USD', 'note' => 'Taxes comprises'],
                ['label' => 'Enfant', 'free' => true, 'amount' => null, 'currency' => null, 'note' => null],
            ],
        ];
    }

    private function genre(): Genre
    {
        return new Genre('club', 'clubs', 'Clubs', contacts: true, prices: true);
    }

    /**
     * @param array<string, mixed>|null $draft
     * @param list<string>              $currencies
     *
     * @return FormInterface<array<string, mixed>|null>
     */
    private function form(?array $draft = null, array $currencies = ['CAD', 'USD'], ?Translator $translator = null): FormInterface
    {
        return $this->factory($currencies, $translator)->create(ListingType::class, null === $draft ? null : ListingType::fromContent($draft, $this->genre()), ['contacts' => true, 'prices' => true]);
    }

    /**
     * @param list<string> $currencies
     */
    private function factory(array $currencies, ?Translator $translator): FormFactoryInterface
    {
        $accepted = AcceptedCurrencies::of($currencies);

        return Forms::createFormFactoryBuilder()->addTypes([new MoneyType($accepted), new PriceLineType($accepted, $translator)])->getFormFactory();
    }

    /**
     * @param FormInterface<array<string, mixed>|null> $form
     *
     * @return array<string, mixed>
     */
    private function content(FormInterface $form): array
    {
        return ListingType::toContent($form->getData() ?? []);
    }

    /**
     * What a browser would send of a field left as it is.
     *
     * @param FormInterface<mixed> $field
     */
    private function values(FormInterface $field): mixed
    {
        return $field->getConfig()->getCompound() ? array_map($this->values(...), $field->all()) : (true === $field->getData() ? '1' : (false === $field->getData() ? null : $field->getViewData()));
    }

    /**
     * @param FormInterface<mixed> $list
     *
     * @return list<list<string>> the errors of each entry, without the prefix of their keys
     */
    private function errors(FormInterface $list): array
    {
        $errors = [];

        foreach ($list->all() as $entry) {
            $messages = [];

            foreach ($entry->getErrors(true) as $error) {
                $messages[] = str_replace('phil_directory.', '', $error->getMessage());
            }

            $errors[] = $messages;
        }

        return $errors;
    }
}
