<?php

declare(strict_types=1);

namespace Phil\FormsAutosaveBundle\Application;

use Phil\FormsAutosaveBundle\Domain\ValueObject\DraftKey;
use SensitiveParameter;

/**
 * Derives the names of drafts with a secret of the application, so that neither the browser's storage nor the table
 * tells which form, subject or user a draft belongs to: a key for each form, subject and user, and a hash for each
 * owner on the server.
 *
 * No algorithm prefix, unlike the sealed drafts (DM-1): these names are lookup pseudonyms of a fixed length, which a
 * prefix would lengthen, and a new algorithm means deriving every name again, not reading the old ones beside it. The
 * names under a replaced secret are still given, so that the drafts kept under them are found until they expire.
 */
final readonly class DraftKeys
{
    /** The usage label the key is derived under, by HKDF-SHA256, from the secret given. */
    public const string USAGE = 'phil_forms_autosave.draft_key';

    /** How many replaced secrets are read. */
    public const int MAX_PREVIOUS = 3;

    /** The key of this usage alone: no other usage of the same secret gives the same hash. */
    private string $key;

    /** @var list<string> */
    private array $previousKeys;

    /** The length of a key: 32 URL-safe characters, 192 bits of the keyed hash. */
    public const int LENGTH = 32;

    /**
     * @param list<string> $previousSecrets the secrets `$secret` replaced, newest first
     */
    public function __construct(
        #[SensitiveParameter]
        string $secret,
        #[SensitiveParameter]
        array $previousSecrets = [],
    ) {
        $this->key = $this->derive($secret);
        $this->previousKeys = array_map($this->derive(...), $previousSecrets);
    }

    /**
     * The key of a form, filled for a subject — the record it edits, null for a new one — by a user, null for a visitor.
     */
    public function key(string $form, ?string $subject, ?string $user): DraftKey
    {
        return self::keyUnder($this->key, $form, $subject, $user);
    }

    /**
     * The keys the same form, subject and user had under the replaced secrets, newest first.
     *
     * @return list<DraftKey>
     */
    public function previousKeys(string $form, ?string $subject, ?string $user): array
    {
        return array_map(static fn (string $key): DraftKey => self::keyUnder($key, $form, $subject, $user), $this->previousKeys);
    }

    /**
     * The hash a user's drafts are kept under on the server, 64 hexadecimal digits.
     */
    public function owner(string $user): string
    {
        return self::ownerUnder($this->key, $user);
    }

    /**
     * Every hash a user's drafts may be kept under: the current one, then those under the replaced secrets, newest first.
     *
     * @return non-empty-list<string>
     */
    public function owners(string $user): array
    {
        return array_map(static fn (string $key): string => self::ownerUnder($key, $user), [$this->key, ...$this->previousKeys]);
    }

    private function derive(#[SensitiveParameter] string $secret): string
    {
        return hash_hkdf('sha256', $secret, 32, self::USAGE);
    }

    private static function keyUnder(#[SensitiveParameter] string $key, string $form, ?string $subject, ?string $user): DraftKey
    {
        $hash = hash_hmac('sha256', json_encode(['key', $form, $subject, $user], \JSON_THROW_ON_ERROR), $key, true);

        return DraftKey::of(substr(sodium_bin2base64($hash, \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING), 0, self::LENGTH));
    }

    private static function ownerUnder(#[SensitiveParameter] string $key, string $user): string
    {
        return hash_hmac('sha256', json_encode(['owner', $user], \JSON_THROW_ON_ERROR), $key);
    }
}
