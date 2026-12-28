<?php

declare(strict_types=1);

namespace Trysac\UblInvoiceValidator;

/**
 * Outcome of a validation: the list of problems in document order.
 */
final readonly class ValidationResult implements \Countable
{
    /**
     * The problems found, in document order.
     *
     * @var list<Problem>
     */
    public array $problems;

    /**
     * Creates a result.
     *
     * @param list<Problem> $problems the problems found
     */
    public function __construct(array $problems)
    {
        $this->problems = $problems;
    }

    /**
     * Tells whether no problem was found.
     */
    public function isValid(): bool
    {
        return [] === $this->problems;
    }

    /**
     * Returns the number of problems.
     */
    public function count(): int
    {
        return count($this->problems);
    }

    /**
     * Returns the rule codes of the problems, in order.
     *
     * @return list<string>
     */
    public function rules(): array
    {
        return array_values(array_map(static fn(Problem $p): string => $p->rule, $this->problems));
    }

    /**
     * Returns the problems of one rule.
     *
     * @return list<Problem>
     */
    public function forRule(string $rule): array
    {
        return array_values(array_filter($this->problems, static fn(Problem $p): bool => $p->rule === $rule));
    }
}
