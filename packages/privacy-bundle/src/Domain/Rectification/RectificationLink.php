<?php

declare(strict_types=1);

namespace Phil\PrivacyBundle\Domain\Rectification;

use Phil\PrivacyBundle\Domain\Exception\InvalidPrivacyValue;
use Phil\PrivacyBundle\Domain\Subject\ModuleName;

/**
 * Where a member corrects what one module keeps about them: the module's own form, named as the preferences show it.
 *
 * The address is a path of the site or an `http` or `https` address: the preferences page draws it as a link, and a
 * `javascript:` or protocol-relative address would run or leave the site from a trusted page.
 */
final readonly class RectificationLink
{
    public const int MAX_LABEL_BYTES = 200;

    public const int MAX_URL_BYTES = 2048;

    public function __construct(
        public ModuleName $module,
        public string $label,
        public string $url,
    ) {
        if ('' === trim($label) || \strlen($label) > self::MAX_LABEL_BYTES || 1 === preg_match('/[\x00-\x1F\x7F]/', $label)) {
            throw InvalidPrivacyValue::because(\sprintf('The rectification link of %s is named in 1 to 200 bytes, on one line.', $module->value));
        }

        if (\strlen($url) > self::MAX_URL_BYTES || !$this->isSafe($url)) {
            throw InvalidPrivacyValue::because(\sprintf('The rectification link of %s is a path of the site, such as "/account/profile", or an http or https address.', $module->value));
        }
    }

    private function isSafe(string $url): bool
    {
        if (1 === preg_match('/[\x00-\x20\x7F\\\\]/', $url)) {
            return false;
        }

        if (str_starts_with($url, '/')) {
            return !str_starts_with($url, '//');
        }

        return 1 === preg_match('#^https?://[^/?\#@]+(?:[/?\#]|$)#i', $url);
    }
}
