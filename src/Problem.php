<?php

declare(strict_types=1);

namespace Trysac\UblInvoiceValidator;

/**
 * One problem found in a document.
 */
final readonly class Problem
{
    /** Stable rule code such as TOTAL-PAYABLE. */
    public string $rule;

    /** Human readable message, at most 200 characters. */
    public string $message;

    /** XPath-like path of the element concerned. */
    public string $path;

    /** Expected value, when the rule computes one. */
    public ?string $expected;

    /** Actual value found in the document. */
    public ?string $actual;

    /** Line of the element in the source, when known. */
    public ?int $line;

    /** Identifier of the invoice line concerned, when any. */
    public ?string $identifier;

    /**
     * Creates a problem.
     *
     * @param string $rule rule code
     * @param string $message message, truncated to 200 characters
     * @param string $path path of the element
     * @param null|string $expected expected value
     * @param null|string $actual actual value
     * @param null|int $line source line
     * @param null|string $identifier identifier of the line concerned
     */
    public function __construct(
        string $rule,
        string $message,
        string $path,
        ?string $expected = null,
        ?string $actual = null,
        ?int $line = null,
        ?string $identifier = null,
    ) {
        $this->rule = $rule;
        $this->message = Text::excerpt($message);
        $this->path = Text::excerpt($path);
        $this->expected = null === $expected ? null : Text::excerpt($expected, 50);
        $this->actual = null === $actual ? null : Text::excerpt($actual, 50);
        $this->line = $line;
        $this->identifier = null === $identifier ? null : Text::excerpt($identifier, 50);
    }
}
