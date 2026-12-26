<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Application\Signature;

use Phil\ActivitypubBundle\Domain\Exception\SignatureRefused;
use SodiumException;

/**
 * One signature of RFC 9421: what the `Signature-Input` header says it covers, and the text it signs.
 *
 * A request carries a single one, as Mastodon requires: a second, that anybody may add to a captured request, would
 * leave open which of the two speaks for it (RFC 9421, section 7.2.6). The parameters of a component, such as `;sf` or
 * `;req`, are refused: no server of the Fediverse sends them.
 */
final readonly class MessageSignature
{
    private const string LABEL = 'sig1';

    private const string KEY = '[a-z*][a-z0-9_.*-]*+';

    private const string STRING = '"(?:[\x20\x21\x23-\x5B\x5D-\x7E]|\\\\["\\\\])*+"';

    private const string INTEGER = '(?:0|-?[1-9][0-9]{0,14}+)';

    /**
     * @param list<string>              $components the names of the covered components, in their order
     * @param array<string, string|int> $parameters in their order, which the signature covers
     */
    private function __construct(
        public array $components,
        public array $parameters,
        public string $signature = '',
        private string $label = self::LABEL,
    ) {
    }

    /**
     * @param list<string> $components
     */
    public static function covering(array $components, int $created, string $keyId): self
    {
        return new self($components, ['created' => $created, 'keyid' => $keyId, 'alg' => HttpSignatureVerifier::RSA]);
    }

    /**
     * @param string $input     the `Signature-Input` header
     * @param string $signature the `Signature` header
     *
     * @throws SignatureRefused when the headers do not hold one signature, whole and of the same label
     */
    public static function parse(string $input, string $signature): self
    {
        $parameter = ';[ ]*+'.self::KEY.'=(?:'.self::STRING.'|'.self::INTEGER.')';

        if (1 !== preg_match('/^('.self::KEY.')=\([ ]*+((?:'.self::STRING.'(?:[ ]++|(?=\))))*+)\)((?:'.$parameter.')*+)$/D', $input, $parts)) {
            throw SignatureRefused::because('the Signature-Input header does not describe one signature');
        }

        [, $label, $names, $written] = $parts;

        if (1 !== preg_match('/^'.preg_quote($label, '/').'=:([A-Za-z0-9+\/]++={0,2}+):$/D', $signature, $value)) {
            throw SignatureRefused::because(\sprintf('the Signature header does not hold the signature "%s" alone', $label));
        }

        try {
            $bytes = sodium_base642bin($value[1], \SODIUM_BASE64_VARIANT_ORIGINAL);
        } catch (SodiumException) {
            throw SignatureRefused::because('the signature is not base64');
        }

        preg_match_all('/'.self::STRING.'/', $names, $strings);
        preg_match_all('/;[ ]*+('.self::KEY.')=('.self::STRING.'|'.self::INTEGER.')/', $written, $pairs, \PREG_SET_ORDER);

        $components = array_map(self::text(...), $strings[0]);
        $parameters = [];

        foreach ($pairs as [, $name, $value]) {
            $parameters[$name] = '"' === $value[0] ? self::text($value) : (int) $value;
        }

        if (\count($parameters) !== \count($pairs) || \count(array_unique($components)) !== \count($components)) {
            throw SignatureRefused::because('a component or a parameter is named twice');
        }

        return new self($components, $parameters, $bytes, $label);
    }

    public function signedBy(string $signature): self
    {
        return new self($this->components, $this->parameters, $signature, $this->label);
    }

    /**
     * @return array{Signature-Input: string, Signature: string}
     */
    public function toHeaders(): array
    {
        return [
            'Signature-Input' => $this->label.'='.$this->serialized(),
            'Signature' => $this->label.'=:'.sodium_bin2base64($this->signature, \SODIUM_BASE64_VARIANT_ORIGINAL).':',
        ];
    }

    public function covers(string $component): bool
    {
        return \in_array($component, $this->components, true);
    }

    /**
     * The signature base of RFC 9421, section 2.5.
     *
     * @param string                $origin  the scheme and the authority of the target, as `https://example.com`
     * @param string                $target  its path and query
     * @param array<string, string> $headers by lowercase name
     *
     * @throws SignatureRefused when a covered component is unknown or not in the request
     */
    public function base(string $method, string $origin, string $target, array $headers): string
    {
        [$scheme, $authority] = explode('://', $origin);
        [$path, $query] = [...explode('?', $target, 2), ''];
        $derived = [
            '@method' => $method,
            '@target-uri' => $origin.$target,
            '@authority' => $authority,
            '@scheme' => $scheme,
            '@request-target' => $target,
            '@path' => $path,
            '@query' => '?'.$query,
        ];
        $lines = '';

        foreach ($this->components as $name) {
            $value = str_starts_with($name, '@') ? ($derived[$name] ?? null) : ($headers[$name] ?? null);

            // A line break would let one value pass for two components.
            if (null === $value || 1 === preg_match('/[\r\n]/', $value)) {
                throw SignatureRefused::because(\sprintf('the covered component "%s" cannot be read in the request', $name));
            }

            $lines .= $this->quoted($name).': '.$value."\n";
        }

        return $lines.'"@signature-params": '.$this->serialized();
    }

    private function serialized(): string
    {
        $text = '('.implode(' ', array_map($this->quoted(...), $this->components)).')';

        foreach ($this->parameters as $name => $value) {
            $text .= ';'.$name.'='.(\is_int($value) ? $value : $this->quoted($value));
        }

        return $text;
    }

    private static function text(string $quoted): string
    {
        return stripslashes(substr($quoted, 1, -1));
    }

    private function quoted(string $value): string
    {
        return '"'.addcslashes($value, '"\\').'"';
    }
}
