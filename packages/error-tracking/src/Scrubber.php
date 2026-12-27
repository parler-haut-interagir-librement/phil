<?php

declare(strict_types=1);

namespace Phil\ErrorTracking;

use Phil\ErrorTracking\Exception\InvalidOption;

/**
 * Removes personal data and secrets from an event before it is written anywhere:
 *
 * - a header or a tag whose name looks sensitive — `Authorization`, `Cookie`, `X-Api-Key`, `password`, `token`… — keeps
 *   its name and loses its value;
 * - every value of the query of the request's address is filtered, whatever its name: a query carries search terms,
 *   reset links and invitations; the `Referer` and `Origin` headers are addresses and are filtered the same way;
 * - the path segment that follows a declared token path prefix — `/reset-password/reset/` for
 *   `/reset-password/reset/{token}` — is filtered in the request's address, in `Referer` and in `Origin`: a token in the
 *   path survives the filtering of the query, so the routes that carry one are declared rather than guessed;
 * - in every text — messages, other headers, other tags, the path of the address — e-mail addresses, accented or not,
 *   written with `@` or `%40`, credentials of an address, `Bearer` and `Basic` tokens and the value of a pair with a sensitive name —
 *   `name=value`, `name: value`, PHP's `'name' => 'value'`, JSON, escaped or not — are filtered, a quoted value whole;
 * - a header whose value is an address or a path is filtered as an address, and so is the file of a frame that is one:
 *   the frame of a script written in a page holds the address of that page.
 *
 * Names are matched case-insensitively on a part of the name, so that `X-Csrf-Token` and `user_password` are
 * filtered; a name such as `author` is filtered too, on the safe side. The frames of files are left as they are: they
 * hold paths and function names, never arguments.
 */
final readonly class Scrubber
{
    public const string FILTERED = '[Filtered]';

    public const string EMAIL = '[email]';

    /**
     * An e-mail address, `%s` being the letters, marks and digits it may hold. An accent is also read where JSON escapes
     * it (`\u00e9`) or, in the domain, where an address of the web encodes it (`%%C3%%A9`).
     */
    private const string EMAIL_PATTERN = '(?:[%1$s._%%+-]|\\\\+u[0-9a-f]{4})[%1$s._%%+-]*(?:\\\\+u[0-9a-f]{4}[%1$s._%%+-]*)*'
        .'(?:@|%%40)(?:[%1$s-]|\\\\+u[0-9a-f]{4}|%%[89a-f][0-9a-f])+(?:\.(?:[%1$s-]|\\\\+u[0-9a-f]{4}|%%[89a-f][0-9a-f])+)+';

    /**
     * The parts of a name that make it sensitive.
     */
    public const array DEFAULT_FIELDS = [
        'pass', 'secret', 'token', 'jwt', 'api-key', 'api_key', 'apikey', 'access-key', 'access_key', 'auth', 'oidc',
        'assertion', 'credential', 'session', 'cookie', 'csrf', 'xsrf', 'private-key', 'private_key',
        'signature', 'card', 'cvv', 'iban', 'ssn',
    ];

    /**
     * The headers, by lower-case name, that hold an address, whatever its scheme.
     */
    public const array ADDRESS_HEADERS = ['referer', 'origin'];

    private string $pattern;

    /** A pair whose name is sensitive: the name and its separator, the quote that opens the value if any, the value. */
    private string $pair;

    /**
     * @param list<string> $fields            parts of a name that make it sensitive, beside the defaults
     * @param list<string> $tokenPathPrefixes path prefixes such as `/reset-password/reset/`, each followed by a token
     *
     * @throws InvalidOption when a prefix is not one or more path segments between slashes
     */
    public function __construct(
        array $fields = [],
        private array $tokenPathPrefixes = [],
    ) {
        foreach ($tokenPathPrefixes as $prefix) {
            if (1 !== preg_match('~^/(?:[^/\s?#]+/)+$~D', $prefix)) {
                throw InvalidOption::because(\sprintf('"%s" is not a token path prefix: expected one or more path segments between slashes, such as "/reset-password/reset/".', $prefix));
            }
        }

        $sensitive = implode('|', array_map(static fn (string $field): string => preg_quote($field, '/'), [...self::DEFAULT_FIELDS, ...$fields]));
        $this->pattern = '/'.$sensitive.'/i';
        // A quoted value ends at the quote that opened it, escaped as that one was, or with the text: a message is cut.
        $this->pair = '/((?<![\w.-])(?=[\w.-]*(?:'.$sensitive.'))[\w.-]+\\\\*["\']?\]?\s*(?:=>|[=:])\s*)'
            .'(?|(\\\\*["\'])(?:(?!(?<!\\\\)\2).)*+|()[^\s&,;"\']+)/is';
    }

    public function scrub(ErrorEvent $event): ErrorEvent
    {
        $exceptions = array_map(fn (ExceptionRecord $exception): ExceptionRecord => new ExceptionRecord($exception->type, $this->text($exception->message), array_map($this->frame(...), $exception->frames)), $event->exceptions);
        $request = $event->request;
        $context = [];
        $headers = [];

        foreach ($event->context as $key => $value) {
            $context[$key] = $this->isSensitive($key) ? self::FILTERED : (\is_string($value) ? $this->text($value) : $value);
        }

        foreach ($request->headers ?? [] as $name => $value) {
            $headers[$name] = match (true) {
                $this->isSensitive($name) => self::FILTERED,
                \in_array($name, self::ADDRESS_HEADERS, true) || 1 === preg_match('~^(?:https?:/)?/~i', $value) => $this->url($value),
                default => $this->text($value),
            };
        }

        return $event->with($exceptions, $request instanceof RequestSummary ? new RequestSummary($request->method, $this->url($request->url), $request->route, $headers, $request->clientAddress, $request->extraHeaders) : null, $context);
    }

    public function isSensitive(string $name): bool
    {
        return 1 === preg_match($this->pattern, $name);
    }

    /**
     * A text with its e-mail addresses, credentials, tokens and sensitive pairs filtered.
     */
    public function text(string $text): string
    {
        // The credentials of an address go first, whole up to the last `@` of the authority, with or without a password:
        // a token alone in the user name (`https://ghp_x@host`) would otherwise survive, or be only half taken by the
        // e-mail pattern.
        $text = $this->withoutEmails((string) preg_replace('~(://)[^/\s?#]*@~', '$1'.self::FILTERED.'@', $text));
        $text = (string) preg_replace('/\b(bearer|basic|token)(\s+)(?!=)[a-z0-9._~+\/=-]+/i', '$1$2'.self::FILTERED, $text);

        return (string) preg_replace($this->pair, '$1$2'.self::FILTERED, $text);
    }

    /**
     * `preg_replace()` refuses a text that is not valid UTF-8: each of its bytes past ASCII is then taken for a letter.
     */
    private function withoutEmails(string $text): string
    {
        return preg_replace('/'.\sprintf(self::EMAIL_PATTERN, '\p{L}\p{M}\p{N}\x{FFFD}').'/iu', self::EMAIL, $text)
            ?? (string) preg_replace('/'.\sprintf(self::EMAIL_PATTERN, 'a-z0-9\x80-\xFF').'/i', self::EMAIL, $text);
    }

    /**
     * An address with every value of its query filtered, the segment after each declared token path prefix filtered and
     * its fragment dropped.
     */
    public function url(string $url): string
    {
        $address = substr($url, 0, strcspn($url, '#'));
        $mark = strpos($address, '?');

        if (false === $mark) {
            return $this->text($this->path($address));
        }

        $names = [];

        foreach (explode('&', substr($address, $mark + 1)) as $pair) {
            $name = substr($pair, 0, strcspn($pair, '='));

            if ('' !== $name) {
                $names[] = $name.'='.self::FILTERED;
            }
        }

        return $this->text($this->path(substr($address, 0, $mark)).'?'.implode('&', $names));
    }

    /**
     * An address without its query, the segment after each declared prefix its path starts with filtered. A prefix
     * matches where the path starts only, after the scheme and the host: `/shop/p/x` is not under `/p/`. Where one
     * declared prefix starts another (`/p/` and `/p/x/`), the segment after each is filtered.
     */
    private function path(string $address): string
    {
        $start = 1 === preg_match('~^[a-z][a-z0-9+.-]*://[^/]*~i', $address, $origin) ? \strlen($origin[0]) : 0;
        $path = substr($address, $start);
        $segments = explode('/', $path);

        foreach ($this->tokenPathPrefixes as $prefix) {
            if (0 === strncasecmp($path, $prefix, \strlen($prefix))) {
                $segments[substr_count($prefix, '/')] = self::FILTERED;
            }
        }

        return substr($address, 0, $start).implode('/', $segments);
    }

    private function frame(Frame $frame): Frame
    {
        return 1 === preg_match('~^https?://~i', $frame->file) ? new Frame($this->url($frame->file), $frame->line, $frame->function, $frame->inApp) : $frame;
    }
}
