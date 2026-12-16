<?php

declare(strict_types=1);

namespace Phil\InboundMailBundle\Tests\Unit\Fixture;

/**
 * Raw messages for the tests: header fields, then a body.
 */
final class Mail
{
    /**
     * @param array<string, string|list<string>> $headers
     */
    public static function raw(array $headers = [], string $body = "Hello\r\n"): string
    {
        $headers += [
            'From' => 'Ada <ada@example.org>',
            'To' => 'support@example.com',
            'Subject' => 'Help',
            'Message-ID' => '<m1@example.org>',
            'Authentication-Results' => 'mx.example.com; dmarc=pass header.from=example.org',
        ];
        $lines = '';

        foreach ($headers as $name => $values) {
            foreach ((array) $values as $value) {
                $lines .= $name.': '.$value."\r\n";
            }
        }

        return $lines."\r\n".$body;
    }

    /**
     * A message with a text part and an attachment.
     *
     * @param array<string, string|list<string>> $headers
     */
    public static function withAttachment(string $content, array $headers = []): string
    {
        $body = "--b1\r\nContent-Type: text/plain\r\n\r\nSee attached.\r\n"
            ."--b1\r\nContent-Type: application/octet-stream\r\nContent-Disposition: attachment; filename=\"file.bin\"\r\n\r\n".$content."\r\n"
            ."--b1--\r\n";

        return self::raw($headers + ['Content-Type' => 'multipart/mixed; boundary="b1"'], $body);
    }
}
