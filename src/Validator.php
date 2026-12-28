<?php

declare(strict_types=1);

namespace Trysac\UblInvoiceValidator;

/**
 * Validates UBL 2.1 invoices: structure first, then the arithmetic.
 */
final readonly class Validator
{
    /** Default maximum input size in bytes. */
    public const DEFAULT_MAX_BYTES = 5000000;

    private const MAX_PARSE_PROBLEMS = 20;

    /**
     * Creates a validator.
     *
     * @param int $maxBytes maximum size of the input in bytes
     * @param null|SchemaSet $schemas optional XSD schema
     * @param list<Rule> $rules extra rules
     *
     * @throws UblException when maxBytes is below 1
     */
    public function __construct(
        private int $maxBytes = self::DEFAULT_MAX_BYTES,
        private ?SchemaSet $schemas = null,
        private array $rules = [],
    ) {
        if ($maxBytes < 1) {
            throw new UblException('INVALID-LIMIT', 'maxBytes must be at least 1');
        }
    }

    /**
     * Returns a new validator that also applies the rule.
     */
    public function withRule(Rule $rule): self
    {
        return new self($this->maxBytes, $this->schemas, [...$this->rules, $rule]);
    }

    /**
     * Returns a new validator that also validates against the schema.
     */
    public function withSchemas(SchemaSet $schemas): self
    {
        return new self($this->maxBytes, $schemas, $this->rules);
    }

    /**
     * Validates an invoice document; never throws on bad input, reports problems instead.
     *
     * @param string $xml the UBL invoice
     */
    public function validate(string $xml): ValidationResult
    {
        if (strlen($xml) > $this->maxBytes) {
            return new ValidationResult([new Problem('INPUT-SIZE', 'input is larger than the allowed size', '/', (string) $this->maxBytes, (string) strlen($xml))]);
        }
        if (str_contains($xml, "\0") || 1 !== preg_match('//u', $xml)) {
            return new ValidationResult([new Problem('XML-PARSE', 'the input must be UTF-8 encoded', '/', null, null, 1)]);
        }
        if (1 === preg_match('/<!DOCTYPE/i', $xml)) {
            return new ValidationResult([self::doctypeProblem()]);
        }
        [$document, $parseProblems] = self::parse($xml);
        if (null === $document) {
            return new ValidationResult($parseProblems);
        }
        if (null !== $document->doctype) {
            return new ValidationResult([self::doctypeProblem()]);
        }
        $root = $document->documentElement;
        if (null === $root || 'Invoice' !== $root->localName || BuiltInRules::NS_INVOICE !== $root->namespaceURI) {
            return new ValidationResult([new Problem('ROOT-ELEMENT', 'the root element must be a UBL 2.1 Invoice', '/', 'Invoice', null === $root ? null : $root->localName, 1)]);
        }
        $problems = null === $this->schemas ? [] : $this->schemas->validate($document);
        foreach ([new BuiltInRules(), ...$this->rules] as $rule) {
            try {
                $problems = [...$problems, ...$rule->check($document)];
            } catch (\Throwable) {
                $problems[] = new Problem('RULE-ERROR', 'rule ' . $rule->code() . ' failed', '/');
            }
        }
        // Problems are ordered by source line; problems without a line come last (stable sort).
        usort($problems, static fn(Problem $a, Problem $b): int => ($a->line ?? PHP_INT_MAX) <=> ($b->line ?? PHP_INT_MAX));

        return new ValidationResult($problems);
    }

    private static function doctypeProblem(): Problem
    {
        return new Problem('XML-DOCTYPE', 'a DOCTYPE declaration is not allowed', '/', null, null, 1);
    }

    /**
     * @return array{0: null|\DOMDocument, 1: list<Problem>}
     */
    private static function parse(string $xml): array
    {
        if ('' === trim($xml)) {
            return [null, [new Problem('XML-PARSE', 'the document is empty', '/', null, null, 1)]];
        }
        $previous = libxml_use_internal_errors(true);
        libxml_clear_errors();
        $document = new \DOMDocument();
        $problems = [];

        try {
            $loaded = $document->loadXML($xml, LIBXML_NONET);
            foreach (libxml_get_errors() as $error) {
                if ($error->level >= LIBXML_ERR_ERROR && count($problems) < self::MAX_PARSE_PROBLEMS) {
                    $problems[] = new Problem('XML-PARSE', trim($error->message), '/', null, null, max(1, $error->line));
                }
            }
            if (!$loaded && [] === $problems) {
                $problems[] = new Problem('XML-PARSE', 'the document could not be parsed', '/', null, null, 1);
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        return [$loaded && [] === $problems ? $document : null, $problems];
    }
}
