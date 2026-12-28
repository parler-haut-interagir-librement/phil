<?php

declare(strict_types=1);

namespace Phil\SmsBundle\Domain;

/**
 * The keywords a recipient answers with: STOP withdraws their consent, START gives it again, HELP asks who writes.
 *
 * A keyword is the whole message, in any case, accents and surrounding punctuation ignored: "stop", "Arrêt !" and
 * " AIDE." are keywords, "please stop" is a message. The words that stop the texts hold those of the FCC in the
 * United States, 47 CFR 64.1200(a)(10), and those the Canadian Common Short Code policies recommend, sections 3.1.8 and
 * 3.2.2.
 */
enum Keyword: string
{
    case Stop = 'stop';
    case Start = 'start';
    case Help = 'help';

    private const array WORDS = [
        'STOP' => self::Stop,
        'STOPALL' => self::Stop,
        'STOP ALL' => self::Stop,
        'UNSUBSCRIBE' => self::Stop,
        'CANCEL' => self::Stop,
        'END' => self::Stop,
        'QUIT' => self::Stop,
        'REVOKE' => self::Stop,
        'OPT OUT' => self::Stop,
        'OPT-OUT' => self::Stop,
        'OPTOUT' => self::Stop,
        'ARRET' => self::Stop,
        'ARRET TOUT' => self::Stop,
        'FIN' => self::Stop,
        'ANNULER' => self::Stop,
        'QUITTER' => self::Stop,
        'DESABONNER' => self::Stop,
        'START' => self::Start,
        'UNSTOP' => self::Start,
        'ABONNER' => self::Start,
        'HELP' => self::Help,
        'INFO' => self::Help,
        'AIDE' => self::Help,
    ];

    /**
     * The longest message read for a keyword, in bytes: anything longer is a message.
     */
    private const int LONGEST = 40;

    public static function fromMessage(string $message): ?self
    {
        if (\strlen($message) > self::LONGEST) {
            return null;
        }

        // A phone may send an accent as a mark of its own after the letter: "E" then U+0302 for "Ê".
        $words = preg_replace(['/^[\s.!?¡¿]+|[\s.!?¡¿]+$|\p{Mn}+/u', '/\s+/u'], ['', ' '], $message) ?? '';

        return self::WORDS[strtr(mb_strtoupper($words, 'UTF-8'), ['Ê' => 'E', 'É' => 'E', 'È' => 'E'])] ?? null;
    }
}
