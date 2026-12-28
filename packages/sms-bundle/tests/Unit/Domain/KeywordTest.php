<?php

declare(strict_types=1);

namespace Phil\SmsBundle\Tests\Unit\Domain;

use Phil\SmsBundle\Domain\Keyword;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Keyword::class)]
final class KeywordTest extends TestCase
{
    /**
     * @return iterable<string, array{string, ?Keyword}>
     */
    public static function messages(): iterable
    {
        foreach (['STOP', 'stop', 'Stop', 'STOPALL', 'UNSUBSCRIBE', 'CANCEL', 'END', 'QUIT', 'ARRET', 'ARRÊT', 'arrêt', 'Arrêt !', 'DÉSABONNER', 'désabonner', 'DESABONNER', 'ARRÉT', 'ARRÈT', ' stop. ', "stop\n", '¡STOP!', 'stop?!', "Arre\u{302}t !", "DE\u{301}SABONNER", "de\u{301}sabonner", "ARRE\u{301}T", 'REVOKE', 'revoke', 'Revoke.', 'OPT OUT', 'opt out', "Opt\u{A0}out!", "opt \n out", 'OPT-OUT', 'optout', 'FIN', 'Fin', 'ANNULER', 'annuler.', 'QUITTER', 'ARRET TOUT', 'Arrêt tout', "arre\u{302}t \u{A0}tout !", 'STOP ALL', 'stop  all'] as $message) {
            yield 'stop: '.json_encode($message, \JSON_UNESCAPED_UNICODE) => [$message, Keyword::Stop];
        }

        foreach (['START', 'start', 'UNSTOP', 'ABONNER', 'abonner'] as $message) {
            yield 'start: '.$message => [$message, Keyword::Start];
        }

        foreach (['HELP', 'help', 'INFO', 'AIDE', ' Aide. ', '¿aide?'] as $message) {
            yield 'help: '.$message => [$message, Keyword::Help];
        }

        foreach (['', ' ', 'please stop', 'stop it', 'STOP STOP', 'S T O P', 'yes', 'stopp', 'xstop', 'stop,', 'aide-moi', "caf\xE9", 'ARRÈTE', "\xE9 stop", 'opt', 'out', 'opt in', 'opt out now', 'o p t out', 'revoked', "\u{302}", 'Je veux annuler', 'finir', 'fin de semaine', 'tout', 'stop tout'] as $message) {
            yield 'message: '.bin2hex($message) => [$message, null];
        }

        yield 'the longest message read' => [str_repeat(' ', 36).'STOP', Keyword::Stop];
        yield 'a longer message' => [str_repeat(' ', 37).'STOP', null];
    }

    #[DataProvider('messages')]
    public function testAKeywordIsTheWholeMessage(string $message, ?Keyword $keyword): void
    {
        self::assertSame($keyword, Keyword::fromMessage($message));
    }
}
