<?php

namespace App\Support;

/**
 * Keep ETA money fields within 5 decimals and stable across PHP JSON encode/decode.
 */
class EtaMoney
{
    /** @var list<string> */
    public const KEYS = [
        'quantity',
        'salesTotal',
        'total',
        'valueDifference',
        'totalTaxableFees',
        'netTotal',
        'itemsDiscount',
        'amountEGP',
        'amountSold',
        'currencyExchangeRate',
        'amount',
        'rate',
        'totalSalesAmount',
        'totalDiscountAmount',
        'netAmount',
        'extraDiscountAmount',
        'totalItemsDiscountAmount',
        'totalAmount',
        'grossWeight',
        'netWeight',
    ];

    public static function round(float|int|string|null $amount): int|float
    {
        $rounded = round((float) $amount, 5);
        if (abs($rounded - (int) round($rounded)) < 0.0000001) {
            return (int) round($rounded);
        }

        return round((float) number_format($rounded, 5, '.', ''), 5);
    }

    public static function normalizeDocument(mixed $token): mixed
    {
        if (is_array($token)) {
            $isList = array_is_list($token);
            $out = [];
            foreach ($token as $key => $value) {
                if (! $isList && is_string($key) && in_array($key, self::KEYS, true) && is_numeric($value)) {
                    $out[$key] = self::round($value);
                } else {
                    $out[$key] = self::normalizeDocument($value);
                }
            }

            return $out;
        }

        return $token;
    }
}
