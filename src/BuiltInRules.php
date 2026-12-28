<?php

declare(strict_types=1);

namespace Trysac\UblInvoiceValidator;

/**
 * The structure and arithmetic rules every validator applies.
 */
final class BuiltInRules implements Rule
{
    /** Namespace of the UBL Invoice root element. */
    public const NS_INVOICE = 'urn:oasis:names:specification:ubl:schema:xsd:Invoice-2';

    /** Namespace of the UBL common aggregate components. */
    public const NS_CAC = 'urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2';

    /** Namespace of the UBL common basic components. */
    public const NS_CBC = 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2';

    /**
     * Returns the code of this rule set.
     */
    public function code(): string
    {
        return 'BUILT-IN';
    }

    /**
     * Checks required elements, line amounts, taxes, totals and currencies.
     *
     * @return list<Problem>
     */
    public function check(\DOMDocument $document): array
    {
        $root = $document->documentElement;
        if (null === $root) {
            return [];
        }
        $problems = [];

        try {
            $this->checkInvoice($document, $root, $problems);
        } catch (UblException) {
            $problems[] = new Problem('NUMBER-RANGE', 'a number is outside the supported range', '/Invoice', null, null, $root->getLineNo());
        }

        return $problems;
    }

    /**
     * @param list<Problem> $problems
     */
    private function checkInvoice(\DOMDocument $document, \DOMElement $root, array &$problems): void
    {
        $rootPath = self::pathOf($root);
        foreach (['ID', 'IssueDate', 'DocumentCurrencyCode'] as $name) {
            if (null === self::first($root, self::NS_CBC, $name)) {
                $problems[] = self::required($rootPath . '/cbc:' . $name, $root->getLineNo());
            }
        }
        self::checkCurrencies($document, $root, $problems);
        $lineSum = self::checkLines($root, $rootPath, $problems);
        self::checkTaxTotals($root, $problems);
        self::checkTotals($root, $rootPath, $lineSum, $problems);
    }

    /**
     * @param list<Problem> $problems
     */
    private static function checkCurrencies(\DOMDocument $document, \DOMElement $root, array &$problems): void
    {
        $nodes = new \DOMXPath($document)->query('//*[@currencyID]');
        if (false === $nodes) {
            return;
        }
        $reference = self::textOf(self::first($root, self::NS_CBC, 'DocumentCurrencyCode'));
        $taxCurrency = self::textOf(self::first($root, self::NS_CBC, 'TaxCurrencyCode'));
        foreach ($nodes as $node) {
            if (!$node instanceof \DOMElement) {
                continue;
            }
            $currency = $node->getAttribute('currencyID');
            if ('' === $reference) {
                $reference = $currency;
            }
            if ($currency === $reference) {
                continue;
            }
            if ('' !== $taxCurrency && $currency === $taxCurrency && self::insideTaxTotal($node)) {
                continue;
            }
            $problems[] = new Problem('CURRENCY-MIX', 'currencyID differs from the document currency', self::pathOf($node), $reference, $currency, $node->getLineNo());
        }
    }

    private static function insideTaxTotal(\DOMElement $node): bool
    {
        $current = $node->parentNode;
        while ($current instanceof \DOMElement) {
            if ('TaxTotal' === $current->localName && self::NS_CAC === $current->namespaceURI) {
                return true;
            }
            $current = $current->parentNode;
        }

        return false;
    }

    /**
     * @param list<Problem> $problems
     */
    private static function checkLines(\DOMElement $root, string $rootPath, array &$problems): ?Decimal
    {
        $lines = self::children($root, self::NS_CAC, 'InvoiceLine');
        if ([] === $lines) {
            $problems[] = self::required($rootPath . '/cac:InvoiceLine', $root->getLineNo());

            return null;
        }
        $sum = Decimal::parse('0');
        $reliable = true;
        foreach ($lines as $line) {
            $idElement = self::first($line, self::NS_CBC, 'ID');
            $identifier = null === $idElement ? null : trim($idElement->textContent);
            $amountElement = self::first($line, self::NS_CBC, 'LineExtensionAmount');
            if (null === $amountElement) {
                $problems[] = self::required(self::pathOf($line) . '/cbc:LineExtensionAmount', $line->getLineNo());
                $reliable = false;

                continue;
            }
            $amount = self::number($amountElement, $problems);
            if (null === $amount) {
                $reliable = false;

                continue;
            }
            $sum = $sum->add($amount);
            $expected = self::expectedLineAmount($line, $problems);
            if (null !== $expected) {
                self::compare('LINE-AMOUNT', $expected, [$amountElement, $amount], $problems, $identifier);
            }
        }

        return $reliable ? $sum : null;
    }

    /**
     * @param list<Problem> $problems
     */
    private static function expectedLineAmount(\DOMElement $line, array &$problems): ?Decimal
    {
        $quantityElement = self::first($line, self::NS_CBC, 'InvoicedQuantity');
        $price = self::first($line, self::NS_CAC, 'Price');
        $priceElement = null === $price ? null : self::first($price, self::NS_CBC, 'PriceAmount');
        if (null === $quantityElement || null === $price || null === $priceElement) {
            return null;
        }
        $base = self::first($price, self::NS_CBC, 'BaseQuantity');
        if (null !== $base) {
            $baseValue = self::number($base, $problems);
            if (null === $baseValue || !$baseValue->equals(Decimal::parse('1'))) {
                return null;
            }
        }
        $quantity = self::number($quantityElement, $problems);
        $unitPrice = self::number($priceElement, $problems);
        if (null === $quantity || null === $unitPrice) {
            return null;
        }
        $expected = $quantity->mul($unitPrice);
        foreach (self::children($line, self::NS_CAC, 'AllowanceCharge') as $charge) {
            $indicator = self::first($charge, self::NS_CBC, 'ChargeIndicator');
            $amountElement = self::first($charge, self::NS_CBC, 'Amount');
            if (null === $indicator || null === $amountElement) {
                return null;
            }
            $amount = self::number($amountElement, $problems);
            if (null === $amount) {
                return null;
            }
            $kind = strtolower(trim($indicator->textContent));
            if ('true' === $kind) {
                $expected = $expected->add($amount);
            } elseif ('false' === $kind) {
                $expected = $expected->sub($amount);
            } else {
                return null;
            }
        }

        return $expected;
    }

    /**
     * @param list<Problem> $problems
     */
    private static function checkTaxTotals(\DOMElement $root, array &$problems): void
    {
        foreach (self::children($root, self::NS_CAC, 'TaxTotal') as $total) {
            $subtotals = self::children($total, self::NS_CAC, 'TaxSubtotal');
            $sum = Decimal::parse('0');
            $sumValid = true;
            foreach ($subtotals as $subtotal) {
                $taxableElement = self::first($subtotal, self::NS_CBC, 'TaxableAmount');
                $taxElement = self::first($subtotal, self::NS_CBC, 'TaxAmount');
                $category = self::first($subtotal, self::NS_CAC, 'TaxCategory');
                $percentElement = null === $category ? null : self::first($category, self::NS_CBC, 'Percent');
                $tax = null === $taxElement ? null : self::number($taxElement, $problems);
                if (null === $tax) {
                    $sumValid = false;
                } else {
                    $sum = $sum->add($tax);
                }
                $taxable = null === $taxableElement ? null : self::number($taxableElement, $problems);
                $percent = null === $percentElement ? null : self::number($percentElement, $problems);
                if (null !== $taxElement && null !== $tax && null !== $taxable && null !== $percent) {
                    self::compare('TAX-CALC', $taxable->mulPercent($percent), [$taxElement, $tax], $problems);
                }
            }
            $totalElement = self::first($total, self::NS_CBC, 'TaxAmount');
            if ([] !== $subtotals && $sumValid && null !== $totalElement) {
                $declared = self::number($totalElement, $problems);
                if (null !== $declared) {
                    self::compare('TAX-SUM', $sum, [$totalElement, $declared], $problems);
                }
            }
        }
    }

    /**
     * @param list<Problem> $problems
     */
    private static function checkTotals(\DOMElement $root, string $rootPath, ?Decimal $lineSum, array &$problems): void
    {
        $totals = self::first($root, self::NS_CAC, 'LegalMonetaryTotal');
        if (null === $totals) {
            $problems[] = self::required($rootPath . '/cac:LegalMonetaryTotal', $root->getLineNo());

            return;
        }
        $totalsPath = self::pathOf($totals);
        foreach (['LineExtensionAmount', 'PayableAmount'] as $name) {
            if (null === self::first($totals, self::NS_CBC, $name)) {
                $problems[] = self::required($totalsPath . '/cbc:' . $name, $totals->getLineNo());
            }
        }
        $zero = Decimal::parse('0');
        $lineExtension = self::money($totals, 'LineExtensionAmount', $problems);
        $taxExclusive = self::money($totals, 'TaxExclusiveAmount', $problems);
        $taxInclusive = self::money($totals, 'TaxInclusiveAmount', $problems);
        $payable = self::money($totals, 'PayableAmount', $problems);
        $allowance = self::money($totals, 'AllowanceTotalAmount', $problems);
        $charge = self::money($totals, 'ChargeTotalAmount', $problems);
        $prepaid = self::money($totals, 'PrepaidAmount', $problems);
        $rounding = self::money($totals, 'PayableRoundingAmount', $problems);

        if (null !== $lineSum && null !== $lineExtension) {
            self::compare('TOTAL-LINES', $lineSum, $lineExtension, $problems);
        }
        if (null !== $lineExtension && null !== $taxExclusive) {
            $expected = $lineExtension[1]->sub(null === $allowance ? $zero : $allowance[1])->add(null === $charge ? $zero : $charge[1]);
            self::compare('TOTAL-TAXEXCL', $expected, $taxExclusive, $problems);
        }
        $tax = self::documentTax($root, $problems);
        if (null !== $taxExclusive && null !== $taxInclusive && null !== $tax) {
            self::compare('TOTAL-TAXINCL', $taxExclusive[1]->add($tax), $taxInclusive, $problems);
        }
        if (null !== $taxInclusive && null !== $payable) {
            $expected = $taxInclusive[1]->sub(null === $prepaid ? $zero : $prepaid[1])->add(null === $rounding ? $zero : $rounding[1]);
            self::compare('TOTAL-PAYABLE', $expected, $payable, $problems);
        }
    }

    /**
     * @param list<Problem> $problems
     */
    private static function documentTax(\DOMElement $root, array &$problems): ?Decimal
    {
        $totals = self::children($root, self::NS_CAC, 'TaxTotal');
        if ([] === $totals) {
            return Decimal::parse('0');
        }
        $currency = self::textOf(self::first($root, self::NS_CBC, 'DocumentCurrencyCode'));
        foreach ($totals as $total) {
            $element = self::first($total, self::NS_CBC, 'TaxAmount');
            if (null === $element) {
                continue;
            }
            if ('' !== $currency && $element->getAttribute('currencyID') !== $currency) {
                continue;
            }

            return self::number($element, $problems);
        }

        return null;
    }

    /**
     * @param list<Problem> $problems
     *
     * @return null|array{\DOMElement, Decimal}
     */
    private static function money(\DOMElement $parent, string $name, array &$problems): ?array
    {
        $element = self::first($parent, self::NS_CBC, $name);
        if (null === $element) {
            return null;
        }
        $value = self::number($element, $problems);

        return null === $value ? null : [$element, $value];
    }

    /**
     * @param array{\DOMElement, Decimal} $actual
     * @param list<Problem> $problems
     */
    private static function compare(string $rule, Decimal $expected, array $actual, array &$problems, ?string $identifier = null): void
    {
        [$element, $value] = $actual;
        if ($expected->within($value, Decimal::parse('0.01'))) {
            return;
        }
        $problems[] = new Problem(
            $rule,
            $element->localName . ' differs from the computed value',
            self::pathOf($element),
            $expected->toMoney(),
            trim($element->textContent),
            $element->getLineNo(),
            $identifier,
        );
    }

    /**
     * @param list<Problem> $problems
     */
    private static function number(\DOMElement $element, array &$problems): ?Decimal
    {
        $text = trim($element->textContent);

        try {
            return Decimal::parse($text);
        } catch (UblException) {
            $path = self::pathOf($element);
            foreach ($problems as $existing) {
                if ('NUMBER-FORMAT' === $existing->rule && $path === $existing->path) {
                    return null;
                }
            }
            $problems[] = new Problem('NUMBER-FORMAT', 'not a supported decimal number', $path, null, $text, $element->getLineNo());

            return null;
        }
    }

    private static function required(string $path, int $line): Problem
    {
        return new Problem('REQUIRED', 'required element is missing: ' . $path, $path, null, null, $line);
    }

    private static function textOf(?\DOMElement $element): string
    {
        return null === $element ? '' : trim($element->textContent);
    }

    private static function first(\DOMElement $parent, string $namespace, string $name): ?\DOMElement
    {
        return self::children($parent, $namespace, $name)[0] ?? null;
    }

    /**
     * @return list<\DOMElement>
     */
    private static function children(\DOMElement $parent, string $namespace, string $name): array
    {
        $found = [];
        foreach ($parent->childNodes as $child) {
            if ($child instanceof \DOMElement && $child->namespaceURI === $namespace && $child->localName === $name) {
                $found[] = $child;
            }
        }

        return $found;
    }

    private static function pathOf(\DOMNode $node): string
    {
        $parts = [];
        $current = $node;
        while ($current instanceof \DOMElement) {
            $name = match ($current->namespaceURI) {
                self::NS_CBC => 'cbc:',
                self::NS_CAC => 'cac:',
                default => '',
            } . $current->localName;
            $position = 0;
            $total = 0;
            $parent = $current->parentNode;
            if ($parent instanceof \DOMElement) {
                foreach ($parent->childNodes as $sibling) {
                    if ($sibling instanceof \DOMElement && $sibling->localName === $current->localName && $sibling->namespaceURI === $current->namespaceURI) {
                        ++$total;
                        if ($sibling->isSameNode($current)) {
                            $position = $total;
                        }
                    }
                }
            }
            if ($total > 1) {
                $name .= '[' . $position . ']';
            }
            array_unshift($parts, $name);
            $current = $current->parentNode;
        }

        return '/' . implode('/', $parts);
    }
}
