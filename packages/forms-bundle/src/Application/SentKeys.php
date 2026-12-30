<?php

declare(strict_types=1);

namespace Phil\FormsBundle\Application;

use InvalidArgumentException;
use Phil\FormsBundle\Domain\Model\Form;
use SensitiveParameter;

/**
 * Names a page sent, so that the same page sent twice is recognized: HMAC-SHA256 of the form, the token the page was
 * given and the values, in hexadecimal. The token is random and never kept: the values cannot be guessed from the key,
 * even with the secret.
 */
final readonly class SentKeys
{
    /** The usage label the key is derived under, by HKDF-SHA256, from the secret given. */
    public const string USAGE = 'phil_forms.sent_key';

    private string $key;

    public function __construct(
        #[SensitiveParameter]
        string $secret,
    ) {
        if ('' === $secret) {
            throw new InvalidArgumentException('The key of the pages sent cannot be empty.');
        }

        $this->key = hash_hkdf('sha256', $secret, 32, self::USAGE);
    }

    /**
     * @param array<array-key, mixed> $values
     */
    public function of(Form $form, #[SensitiveParameter] string $token, #[SensitiveParameter] array $values): string
    {
        return hash_hmac('sha256', json_encode([$form->id, $token, $values], \JSON_THROW_ON_ERROR | \JSON_INVALID_UTF8_SUBSTITUTE), $this->key);
    }
}
