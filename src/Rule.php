<?php

declare(strict_types=1);

namespace Trysac\UblInvoiceValidator;

/**
 * An extra validation rule added with Validator::withRule().
 */
interface Rule
{
    /**
     * Returns the stable code of the rule.
     */
    public function code(): string;

    /**
     * Checks a parsed invoice and returns its problems.
     *
     * @return list<Problem>
     */
    public function check(\DOMDocument $document): array;
}
