<?php

declare(strict_types=1);

namespace Phil\ContractsBundle\Domain\Template;

use Phil\ContractsBundle\Domain\Exception\ContractRefused;

/**
 * One version of a contract's text, with its fields written `{{ name }}`, the roles that sign it in order, how long they
 * have to sign and how long the contract lasts once signed.
 *
 * A contract keeps the document rendered from its template: changing a template, or its version, never changes a
 * contract already drafted.
 */
final readonly class ContractTemplate
{
    private const string CODE = '/\A[a-z0-9][a-z0-9_.-]{0,63}\z/';

    private const string ROLE = '/\A[a-z][a-z0-9_-]{0,31}\z/';

    private const string FIELD = '/\{\{\s*([A-Za-z][A-Za-z0-9_.]{0,63})\s*\}\}/';

    /**
     * @param list<string> $roles      the roles that sign, in the order a sequential contract asks them
     * @param int|null     $termMonths how many months the contract lasts once signed, `null` for no end
     */
    public function __construct(
        public string $code,
        public int $version,
        public string $title,
        public DocumentFormat $format,
        public string $body,
        public array $roles,
        public SigningOrder $order = SigningOrder::Sequential,
        public int $signingDays = 30,
        public ?int $termMonths = null,
    ) {
        if (1 !== preg_match(self::CODE, $code)) {
            throw ContractRefused::invalidTemplate($code, 'its code is 1 to 64 lowercase letters, digits, ".", "_" or "-"');
        }

        if ($version < 1) {
            throw ContractRefused::invalidTemplate($code, 'its version is 1 or more');
        }

        if ('' === trim($title) || mb_strlen($title) > 255) {
            throw ContractRefused::invalidTemplate($code, 'its title is 1 to 255 characters');
        }

        if ('' === trim($body)) {
            throw ContractRefused::invalidTemplate($code, 'its body is empty');
        }

        if ([] === $roles || \count(array_unique($roles)) !== \count($roles)) {
            throw ContractRefused::invalidTemplate($code, 'it names its signing roles, each once');
        }

        foreach ($roles as $role) {
            if (1 !== preg_match(self::ROLE, $role)) {
                throw ContractRefused::invalidTemplate($code, \sprintf('the role "%s" is not 1 to 32 lowercase letters, digits, "_" or "-"', $role));
            }
        }

        if ($signingDays < 1 || $signingDays > 366) {
            throw ContractRefused::invalidTemplate($code, 'its signers have 1 to 366 days to sign');
        }

        if (null !== $termMonths && ($termMonths < 1 || $termMonths > 120)) {
            throw ContractRefused::invalidTemplate($code, 'its term is 1 to 120 months');
        }
    }

    /**
     * @return list<string> the fields the body names, each once, in the order they first appear
     */
    public function fields(): array
    {
        preg_match_all(self::FIELD, $this->body, $matches);

        return array_values(array_unique($matches[1]));
    }

    /**
     * Fills every field of the body, escaped for its format, in one pass: a value that looks like a field stays as
     * written. Values for fields the body does not name are left out.
     *
     * @param array<string, string> $values
     */
    public function render(array $values): string
    {
        $missing = array_diff($this->fields(), array_keys($values));

        if ([] !== $missing) {
            throw ContractRefused::missingFields($this->code, $missing);
        }

        return (string) preg_replace_callback(self::FIELD, fn (array $field): string => $this->format->escape($values[$field[1]]), $this->body);
    }
}
