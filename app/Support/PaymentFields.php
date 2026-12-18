<?php

namespace App\Support;

/**
 * Hinahanap ang certificate fields na nagpi-print ng payment data (OR number, halaga, petsa ng bayad, atbp.) gamit ang
 * pangalan at label na naka-save sa request. Ang ganitong certificate ay mapi-print lang kapag may naka-record nang
 * bayad.
 */
final class PaymentFields
{
    private const PATTERN = '/(\bofficial receipt\b|\breceipt (no|number|date)\b|^o ?r (no|number|num|date)\b|\bamount (paid|received|collected)\b|\bpaid (amount|at|on|date)\b|\bdate (paid|of payment)\b|^payment$|\bpayment (date|amount|no|number|reference)\b|\bfee paid\b)/';

    /** "OR" na naka-capital ay official receipt; hindi ang salitang "or". */
    private const RECEIPT = '/\bO\.?R\.? ?(No|Number|Num|#|Date)/';

    /** True kapag isa sa mga pangalan ay mukhang payment field. */
    public static function matches(?string ...$names): bool
    {
        foreach ($names as $name) {
            $words = trim(preg_replace('/[^a-z0-9]+/', ' ', mb_strtolower((string) $name)));
            if (preg_match(self::PATTERN, $words) || preg_match(self::RECEIPT, (string) $name)) {
                return true;
            }
        }

        return false;
    }

    /** @param  iterable<array<string, mixed>|null>  $fields  field snapshots */
    public static function usedIn(iterable $fields): bool
    {
        foreach ($fields as $field) {
            if (is_array($field) && self::matches(...array_map(fn ($key) => is_string($field[$key] ?? null) ? $field[$key] : null, ['name', 'label']))) {
                return true;
            }
        }

        return false;
    }
}
