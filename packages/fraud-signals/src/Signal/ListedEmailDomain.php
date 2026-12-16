<?php

declare(strict_types=1);

namespace Phil\FraudSignals\Signal;

use Phil\FraudSignals\Contract\SignalInterface;
use Phil\FraudSignals\DomainList;
use Phil\FraudSignals\Exception\InvalidConfiguration;
use Phil\FraudSignals\Finding;
use Phil\FraudSignals\Submission;
use Phil\FraudSignals\Weight;

/**
 * An email address whose domain is on a list the application keeps, such as disposable address services. Named
 * `email.<list>`, such as `email.disposable`.
 */
final readonly class ListedEmailDomain implements SignalInterface
{
    /**
     * @param string $list the name of the list, lowercase letters, digits and hyphens, 32 characters at most
     */
    public function __construct(private string $list, private DomainList $domains, private int $weight)
    {
        if (1 !== preg_match('/^[a-z0-9][a-z0-9-]{0,31}$/D', $list)) {
            throw new InvalidConfiguration('The name of a list is 1 to 32 lowercase letters, digits and hyphens.');
        }

        Weight::check($weight, 1, 100, 'weight of a signal');
    }

    public function name(): string
    {
        return 'email.'.$this->list;
    }

    public function inspect(Submission $submission): ?Finding
    {
        if (null === $submission->email || !$this->domains->containsEmail($submission->email)) {
            return null;
        }

        return new Finding(
            $this->name(),
            'email.domain-listed',
            \sprintf('The domain of the email address is on the list %s.', $this->list),
            ['list' => $this->list],
            $this->weight,
        );
    }
}
