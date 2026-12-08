<?php

declare(strict_types=1);

namespace Phil\FormsBundle\Tests\Unit\Domain;

use DateTimeImmutable;
use DateTimeZone;
use Phil\FormsBundle\Domain\Exception\InvalidEntry;
use Phil\FormsBundle\Domain\Exception\InvalidForm;
use Phil\FormsBundle\Domain\Field\FieldType;
use Phil\FormsBundle\Domain\Model\Entry;
use Phil\FormsBundle\Domain\Model\Form;
use Phil\FormsBundle\Domain\ValueObject\Field;
use Phil\FormsBundle\Tests\Unit\Fixtures\Forms;
use Phil\Url\Exception\InvalidUrl;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

#[CoversClass(Form::class)]
#[CoversClass(Entry::class)]
#[CoversClass(InvalidEntry::class)]
final class FormTest extends TestCase
{
    public function testAFormIsDefined(): void
    {
        $form = $this->form();

        self::assertSame([36, 'inscription', 'Inscription au tournoi', ['name', 'email', 'team', 'consent'], [], null, 30, true], [\strlen($form->id), $form->key, $form->title(), array_map(static fn (Field $field): string => $field->name, $form->fields()), $form->recipients(), $form->webhookUrl(), $form->retentionDays(), $form->isOpen()]);
        self::assertSame(365, Form::create('a', 'A', [Field::of('a', 'A', FieldType::Text)])->retentionDays());
        self::assertSame('a'.str_repeat('-', 63), Form::create('a'.str_repeat('-', 63), 'A', [Field::of('a', 'A', FieldType::Text)])->key);
        self::assertSame(str_repeat('é', 255), Form::create('0', str_repeat('é', 255), [Field::of('a', 'A', FieldType::Text)])->title());

        $form->rename(' Inscription ');
        $form->define([Field::of('email', 'Courriel', FieldType::Email, true)]);
        $form->notify(['info@example.com', 'info@example.com', 'jeux@example.com'], 'https://hooks.example.com/forms');
        $form->keepFor(3650);
        $form->close();
        self::assertSame(['Inscription', ['email'], ['info@example.com', 'jeux@example.com'], 'https://hooks.example.com/forms', 3650, false], [$form->title(), array_map(static fn (Field $field): string => $field->name, $form->fields()), $form->recipients(), $form->webhookUrl(), $form->retentionDays(), $form->isOpen()]);

        $form->open();
        $form->keepFor(1);
        $form->notify([]);
        self::assertSame([true, 1, [], null], [$form->isOpen(), $form->retentionDays(), $form->recipients(), $form->webhookUrl()]);
        $form->notify([], 'https://hooks.example.com/'.str_repeat('a', 1974));
        self::assertSame(Form::MAX_WEBHOOK_LENGTH, \strlen((string) $form->webhookUrl()));
        // A letter outside ASCII is written percent-encoded, six characters, before the length is counted.
        $form->notify([], 'https://hooks.example.com/'.str_repeat('é', 329));
        self::assertSame('https://hooks.example.com/'.str_repeat('%C3%A9', 329), $form->webhookUrl());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function webhooksOnTheServersNetwork(): iterable
    {
        foreach (['https://localhost:8080/hook' => 'https://localhost:8080/…', 'https://admin.localhost/' => null, 'https://LOCALHOST./' => null, 'https://Admin.LocalHost./x' => 'https://Admin.LocalHost./…'] as $url => $shown) {
            yield $url => [$url, $shown ?? $url];
        }
    }

    #[DataProvider('webhooksOnTheServersNetwork')]
    public function testAWebhookOnTheServersNetworkIsRefused(string $url, string $shown): void
    {
        $this->expectException(InvalidForm::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('"%s" points at the server\'s own network: a webhook goes to a public host.', $shown));

        Forms::registration()->notify([], $url);
    }

    /**
     * Read by `phil/url`, a webhook names its host: an IP address, public or not, a single name, a user name or a
     * password are refused, so that no address of the server's own network can be written.
     *
     * @return iterable<string, array{string, string}>
     */
    public static function webhooksWithoutAHostName(): iterable
    {
        foreach ([
            'https://127.0.0.1/x' => 'https://127.0.0.1/…', 'https://10.0.0.5/' => null, 'https://192.168.1.1/' => null,
            'https://172.16.0.1/' => null, 'https://169.254.169.254/latest/meta-data' => 'https://169.254.169.254/…',
            'https://0.0.0.0/' => null, 'https://[::1]/' => null, 'https://[fe80::1]/' => null, 'https://[fc00::1]/' => null,
            'https://[::ffff:127.0.0.1]/' => null, 'https://2130706433/' => null, 'https://0x7f000001/' => null,
            'https://127.1/' => null, 'https://8.8.8.8/x' => 'https://8.8.8.8/…', 'https://[2001:4860::8888]/' => null,
            'https://intranet/hook' => 'https://intranet/…', 'https://hooks.example.123/' => null,
            'https://user@127.0.0.1/' => 'https://127.0.0.1/…', 'https://user:secret@hooks.example.com/' => 'https://hooks.example.com/…',
            'https://@hooks.example.com/' => 'https://hooks.example.com/…', 'https://hooks.example.com:0/' => null,
            'https://hooks..example.com/' => null, 'https://-hooks.example.com/' => null,
        ] as $url => $shown) {
            yield $url => [$url, $shown ?? $url];
        }
    }

    #[DataProvider('webhooksWithoutAHostName')]
    public function testAWebhookWithoutAHostNameIsRefused(string $url, string $shown): void
    {
        try {
            Forms::registration()->notify([], $url);
            self::fail($url);
        } catch (InvalidForm $invalidForm) {
            self::assertSame(\sprintf('"%s" is not an https URL on a host name.', $shown), $invalidForm->getMessage());
            // The reason of phil/url, whose message shows the address by its origin at most.
            self::assertInstanceOf(InvalidUrl::class, $invalidForm->getPrevious());
        }
    }

    public function testAWebhookOnAPublicHostIsKeptInItsCanonicalForm(): void
    {
        $form = Forms::registration();

        foreach ([
            'https://hooks.example.com/forms' => null,
            'https://example.com:8443/x?y=1#z' => null,
            'https://1password.example/hook' => null,
            'https://hooks.example1/' => null,
            'https://4.example/' => null,
            'https://hooks.example.com' => 'https://hooks.example.com/',
            'HTTPS://Hooks.Example.COM:443/a/../forms' => 'https://hooks.example.com/forms',
            'https://hooks.example.com./forms?' => 'https://hooks.example.com/forms',
            'https://bücher.example/hook' => 'https://xn--bcher-kva.example/hook',
            " https://hooks.example.com/forms\n" => 'https://hooks.example.com/forms',
        ] as $url => $kept) {
            $form->notify([], $url);
            self::assertSame($kept ?? $url, $form->webhookUrl(), $url);
        }
    }

    public function testAStoredWebhookIsReadAgainByTheRulesOfNotify(): void
    {
        $form = Forms::registration();
        self::assertFalse($form->rereadWebhook());
        self::assertNull($form->webhookUrl());

        $form->notify([], 'https://hooks.example.com/forms');
        self::assertFalse($form->rereadWebhook());
        self::assertSame('https://hooks.example.com/forms', $form->webhookUrl());

        // As Doctrine loads a URL stored before the rules.
        $stored = new ReflectionProperty(Form::class, 'webhookUrl');
        $stored->setValue($form, 'HTTPS://Hooks.Example.COM:443/a/../forms');
        self::assertTrue($form->rereadWebhook());
        self::assertSame('https://hooks.example.com/forms', $form->webhookUrl());

        $stored->setValue($form, 'https://user:p4ss@hooks.example.com/forms');

        try {
            $form->rereadWebhook();
            self::fail('A user name is refused.');
        } catch (InvalidForm $invalidForm) {
            self::assertSame('"https://hooks.example.com/…" is not an https URL on a host name.', $invalidForm->getMessage());
            self::assertSame('https://user:p4ss@hooks.example.com/forms', $form->webhookUrl());
        }
    }

    public function testADefinitionAgainstTheRulesIsRefused(): void
    {
        $form = $this->form();

        foreach ([
            [static fn (): Form => Form::create('', 'A', [Field::of('a', 'A', FieldType::Text)]), 'A form key is 1 to 64 lower-case letters, digits or "-"; "" is not.'],
            [static fn (): Form => Form::create('-a', 'A', [Field::of('a', 'A', FieldType::Text)]), 'A form key is 1 to 64 lower-case letters, digits or "-"; "-a" is not.'],
            [static fn (): Form => Form::create('A', 'A', [Field::of('a', 'A', FieldType::Text)]), 'A form key is 1 to 64 lower-case letters, digits or "-"; "A" is not.'],
            [static fn (): Form => Form::create("a\n", 'A', [Field::of('a', 'A', FieldType::Text)]), "A form key is 1 to 64 lower-case letters, digits or \"-\"; \"a\n\" is not."],
            [static fn (): Form => Form::create('a'.str_repeat('b', 64), 'A', [Field::of('a', 'A', FieldType::Text)]), 'A form key is 1 to 64 lower-case letters, digits or "-"; "a'.str_repeat('b', 64).'" is not.'],
            [static fn (): Form => Form::create('a', ' ', [Field::of('a', 'A', FieldType::Text)]), 'A form title is 1 to 255 characters.'],
            [static fn (): Form => Form::create('a', str_repeat('é', 256), [Field::of('a', 'A', FieldType::Text)]), 'A form title is 1 to 255 characters.'],
            [static fn (): Form => Form::create('a', 'A', []), 'A form has at least one field.'],
            [static fn (): Form => Form::create('a', 'A', [Field::of('a', 'A', FieldType::Text), Field::of('a', 'B', FieldType::Email)]), 'A form has one field named "a".'],
            [static fn (): Form => Form::create('a', 'A', [Field::of('a', 'A', FieldType::Text)], 0), 'Entries are kept 1 to 3650 days.'],
            [static fn (): Form => Form::create('a', 'A', [Field::of('a', 'A', FieldType::Text)], 3651), 'Entries are kept 1 to 3650 days.'],
            [static function () use ($form): Form {
                $form->notify(['info@example.com', 'info']);

                return $form;
            }, 'The recipient 2 of the notifications is not an email address.'],
            [static function () use ($form): Form {
                $form->notify(['info@exemple.québec', 'info@example.com ']);

                return $form;
            }, 'The recipient 2 of the notifications is not an email address.'],
            [static function () use ($form): Form {
                $form->notify([], 'ftp://example.com');

                return $form;
            }, '"ftp://example.com" is not an https URL on a host name.'],
            [static function () use ($form): Form {
                $form->notify([], 'https://');

                return $form;
            }, '"https://" is not an https URL on a host name.'],
            [static function () use ($form): Form {
                $form->notify([], "https://exam\nple.com");

                return $form;
            }, '"https://example.com" is not an https URL on a host name.'],
            [static function () use ($form): Form {
                $form->notify([], 'https://hooks.example.com/a b');

                return $form;
            }, '"https://hooks.example.com/…" is not an https URL on a host name.'],
            [static function () use ($form): Form {
                $form->notify([], 'x https://example.com');

                return $form;
            }, '"x https:/…" is not an https URL on a host name.'],
            [static function () use ($form): Form {
                $form->notify([], 'https://'.str_repeat('a', 64).'.example/');

                return $form;
            }, '"https://'.str_repeat('a', 64).'.example/" is not an https URL on a host name.'],
            [static function () use ($form): Form {
                $form->notify([], 'https://hooks.example.com/'.str_repeat('a', 1975));

                return $form;
            }, 'A webhook URL is 2000 characters at most once written in full; "https://hooks.example.com/…" is 2001.'],
            [static function () use ($form): Form {
                $form->notify([], 'https://hooks.example.com/'.str_repeat('é', 330));

                return $form;
            }, 'A webhook URL is 2000 characters at most once written in full; "https://hooks.example.com/…" is 2006.'],
            [static function () use ($form): Form {
                $form->notify([], 'https://hooks.example.com/'.str_repeat('a', 2100));

                return $form;
            }, '"https://hooks.example.com/…" is not an https URL on a host name.'],
            [static function () use ($form): Form {
                $form->notify([], 'http://hooks.example.com/forms');

                return $form;
            }, '"http://hooks.example.com/…" is not an https URL on a host name.'],
        ] as [$call, $message]) {
            try {
                $call();
                self::fail($message);
            } catch (InvalidForm $invalidForm) {
                self::assertSame($message, $invalidForm->getMessage());
            }
        }

        self::assertSame([[], null], [$form->recipients(), $form->webhookUrl()]);
    }

    public function testAnEntryIsTakenAndKeptForTheRetention(): void
    {
        $entry = $this->form()->submit(['name' => ' Ada ', 'email' => 'ada@example.com', 'consent' => true, 'other' => 'ignored'], new DateTimeImmutable('2026-11-04 08:00', new DateTimeZone('America/Toronto')), 'fr');

        self::assertSame(['name' => 'Ada', 'email' => 'ada@example.com', 'team' => null, 'consent' => true], $entry->values);
        self::assertSame([36, 'inscription', 'fr', '2026-11-04T13:00:00+00:00', '2026-12-04T13:00:00+00:00'], [\strlen($entry->id), $entry->form->key, $entry->locale, $entry->submittedAt()->format('c'), $entry->purgeAfter()->format('c')]);
        self::assertNull($this->form()->submit(['name' => 'Ada', 'email' => 'ada@example.com', 'consent' => true], new DateTimeImmutable())->locale);
    }

    public function testRefusedValuesAreAllSaid(): void
    {
        try {
            $this->form()->accept(['email' => 'ada', 'team' => 'Rouge']);
            self::fail('The values were taken.');
        } catch (InvalidEntry $invalidEntry) {
            self::assertSame(['name' => 'required', 'email' => 'email', 'team' => 'choice', 'consent' => 'required'], $invalidEntry->errors);
            self::assertSame('The entry is refused: name: required, email: email, team: choice, consent: required.', $invalidEntry->getMessage());
        }

        $closed = $this->form();
        $closed->close();
        $this->expectExceptionObject(InvalidEntry::with(['form' => 'closed']));

        $closed->accept(['name' => 'Ada', 'email' => 'ada@example.com', 'consent' => true]);
    }

    private function form(): Form
    {
        return Form::create('inscription', ' Inscription au tournoi ', [
            Field::of('name', 'Nom', FieldType::Text, true),
            Field::of('email', 'Courriel', FieldType::Email, true),
            Field::of('team', 'Équipe', FieldType::Choice, choices: ['Bleue', 'Verte']),
            Field::of('consent', 'J’accepte le règlement', FieldType::Checkbox, true),
        ], 30);
    }
}
