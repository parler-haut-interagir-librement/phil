<?php

declare(strict_types=1);

namespace Phil\QrAttendance\Room;

use Phil\QrAttendance\Base64Url;
use Phil\QrAttendance\Exception\InvalidQrAttendance;
use Phil\QrAttendance\KeyId;
use SensitiveParameter;

/**
 * The secret that keys the HMAC of the room codes. The server that shows the code and the server that reads it share
 * it; no device needs it, since an attendee's scan is sent to the server.
 *
 * 32 to 64 bytes. Its secret stays out of dumps and stack traces.
 */
final readonly class RoomKey
{
    public const int MIN_BYTES = 32;

    public const int MAX_BYTES = 64;

    /**
     * The key of the MAC, derived from the secret under a label of its own, so that the secret shared with another use
     * never makes a MAC that passes for a room code.
     */
    private string $macKey;

    private function __construct(
        public KeyId $id,
        #[SensitiveParameter]
        private string $secret,
    ) {
        $this->macKey = hash_hkdf('sha256', $secret, 32, 'phil_qr_attendance.room_code');
    }

    /**
     * A new key of 32 random bytes.
     *
     * @throws InvalidQrAttendance
     */
    public static function generate(string $id): self
    {
        return new self(KeyId::of($id), random_bytes(self::MIN_BYTES));
    }

    /**
     * @throws InvalidQrAttendance
     */
    public static function of(string $id, #[SensitiveParameter] string $secret): self
    {
        if (\strlen($secret) < self::MIN_BYTES || \strlen($secret) > self::MAX_BYTES) {
            throw InvalidQrAttendance::because(\sprintf('A room key is %d to %d bytes.', self::MIN_BYTES, self::MAX_BYTES));
        }

        return new self(KeyId::of($id), $secret);
    }

    /**
     * A key from its secret in URL-safe base64 without padding, as {@see self::toBase64()} writes it.
     *
     * @throws InvalidQrAttendance
     */
    public static function fromBase64(string $id, #[SensitiveParameter] string $secret): self
    {
        return self::of($id, Base64Url::decode($secret) ?? throw InvalidQrAttendance::because('A room key is written in URL-safe base64 without padding.'));
    }

    /**
     * The secret in URL-safe base64 without padding, to store in a secret vault.
     */
    public function toBase64(): string
    {
        return Base64Url::encode($this->secret);
    }

    /**
     * The first 16 bytes of the HMAC-SHA256 of a message, under the key derived from the secret by HKDF-SHA256 with
     * the label `phil_qr_attendance.room_code`.
     */
    public function mac(string $message): string
    {
        return substr(hash_hmac('sha256', $message, $this->macKey, true), 0, 16);
    }

    /**
     * @return array{id: string}
     */
    public function __debugInfo(): array
    {
        return ['id' => $this->id->value];
    }
}
