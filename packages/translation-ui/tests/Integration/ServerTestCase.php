<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Tests\Integration;

use Override;
use Phil\TranslationMemory\LanguageTag;
use Phil\TranslationMemory\SegmentState;
use Phil\TranslationUi\Tests\Functional\ApplicationTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The pages on a real server, which refuses what SQLite accepts and may take one key for another.
 */
abstract class ServerTestCase extends ApplicationTestCase
{
    /**
     * The environment of the kernel, and the variable with the address of its server.
     *
     * @return array{string, string}
     */
    abstract protected static function server(): array;

    #[Override]
    protected function environment(): string
    {
        [$environment, $variable] = static::server();

        if (\in_array(getenv($variable), [false, ''], true)) {
            self::markTestSkipped(\sprintf('Set %s to run this test against a real server (phil-dev services up).', $variable));
        }

        return $environment;
    }

    public function testATextIsTranslatedAndApproved(): void
    {
        $target = "Une salle à l’étage 🎭\n<b>lundi</b> ".str_repeat('é', 60_000);
        $response = $this->send($this->get(self::ADMIN.'/documents/article:1/fr?key=p1/text')->filter('form'), 'save', ['target' => $target]);
        self::assertSame(303, $response->getStatusCode());
        $this->send($this->get(self::ADMIN.'/documents/article:1/fr?key=p1/text')->filter('form')->first(), 'approve');

        $segment = $this->translations()->segment('article:1', LanguageTag::of('fr'), 'p1/text');
        self::assertSame([$target, SegmentState::Reviewed], [$segment->target, $segment->state]);
    }

    /**
     * PostgreSQL refuses a null character: it never reaches it.
     */
    #[DataProvider('places')]
    public function testANullCharacterIsRefusedBeforeTheServer(string $field, int $status): void
    {
        $form = $this->get(self::ADMIN.'/documents/article:1/fr?key=p1/text')->filter('form');
        $fields = ['_csrf_token' => 'csrf-token', 'key' => 'p1/text', 'action' => 'save', 'target' => 'Salle', 'shown' => $form->filter('[name=shown]')->attr('value')];
        $response = $this->post(self::ADMIN.'/documents/article:1/fr', [...$fields, $field => ($fields[$field] ?? '')."\0"]);

        self::assertSame($status, $response->getStatusCode());
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function places(): iterable
    {
        yield 'in the text' => ['target', 422];
        yield 'in the key' => ['key', 404];
        yield 'in the state shown' => ['shown', 409];
        yield 'in the return' => ['return', 303];
    }

    /**
     * Keys that differ by case alone are two contents and two texts; those that differ by an accent or a final space are
     * none.
     */
    public function testOneKeyIsNotTakenForAnother(): void
    {
        $this->translate('fr', 'p1/text', 'Une salle');
        $this->translate('fr', 'p1/text', 'Une autre', 'Article:1');
        self::assertSame('Une salle', $this->translations()->segment('article:1', LanguageTag::of('fr'), 'p1/text')->target);
        self::assertSame('Une autre', $this->translations()->segment('Article:1', LanguageTag::of('fr'), 'p1/text')->target);

        foreach (['Article:1/fr?key=p1/text', 'article:1%20/fr?key=p1/text', 'articl%C3%A9:1/fr?key=p1/text', 'article:1/fr?key=P1/text', 'article:1/fr?key=p1/text%20', 'article:1/fr?key=p1/t%C3%A9xt'] as $other) {
            $this->get(self::ADMIN.'/documents/'.$other);
            self::assertSame(404, $this->answer()->getStatusCode(), $other);
        }
    }
}
