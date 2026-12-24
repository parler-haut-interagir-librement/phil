<?php

declare(strict_types=1);

namespace Phil\RoadmapBundle\Tests\Unit\Integration\Notifications;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\Loader\PhpFileLoader;
use Symfony\Component\Translation\Translator;

#[CoversNothing]
final class NotificationMessagesTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, string, string}>
     */
    public static function moves(): iterable
    {
        yield 'later to now' => ['fr', 'later', 'now', 'Il est passé de « Plus tard » à « Maintenant ».'];
        yield 'now to next' => ['fr', 'now', 'next', 'Il est passé de « Maintenant » à « Bientôt ».'];
        yield 'next to later, in English' => ['en', 'next', 'later', 'It moved from "Next" to "Later".'];
        yield 'later to now, in English' => ['en', 'later', 'now', 'It moved from "Later" to "Now".'];
    }

    #[DataProvider('moves')]
    public function testAMoveNamesTheColumnsAsThePageDoes(string $locale, string $from, string $to, string $expected): void
    {
        $translator = new Translator($locale);
        $translator->addLoader('php', new PhpFileLoader());

        $files = glob(\dirname(__DIR__, 4)."/translations/phil_notifications*.{$locale}.php");
        self::assertIsArray($files);

        foreach ($files as $file) {
            $translator->addResource('php', $file, $locale, explode('.', basename($file))[0]);
        }

        self::assertSame($expected, $translator->trans('phil_roadmap.item_moved.body', ['%subject%' => 'Dark mode', '%from%' => $from, '%to%' => $to], 'phil_notifications'));
    }
}
