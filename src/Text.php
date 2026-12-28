<?php

declare(strict_types=1);

namespace Trysac\UblInvoiceValidator;

/**
 * Text helpers used to keep messages short.
 */
final class Text
{
    /**
     * Cuts the text to at most $max bytes without splitting a UTF-8 character.
     *
     * @param string $input the text to cut
     * @param int $max maximum length in bytes
     *
     * @return string the text or its valid prefix
     */
    public static function excerpt(string $input, int $max = 200): string
    {
        if (strlen($input) <= $max) {
            return $input;
        }
        $cut = substr($input, 0, max(0, $max));
        if (1 === preg_match('//u', $input)) {
            while ('' !== $cut && 1 !== preg_match('//u', $cut)) {
                $cut = substr($cut, 0, -1);
            }
        }

        return $cut;
    }
}
