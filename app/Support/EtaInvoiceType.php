<?php

namespace App\Support;

/**
 * Desktop ETA invoice type keys selected by the user before prepare/sign/submit.
 */
class EtaInvoiceType
{
    public const LOCAL_VAT = 'local_vat';

    public const EXPORT_NO_VAT = 'export_no_vat';

    public const TRANSIT_NO_VAT = 'transit_no_vat';

    public const VAT_RATE = 14.0;

    /**
     * @return array<string, array{key:string,label:string,has_vat:bool,code_column:string}>
     */
    public static function definitions(): array
    {
        return [
            self::LOCAL_VAT => [
                'key' => self::LOCAL_VAT,
                'label' => 'نقل محلي (قيمة مضافة)',
                'has_vat' => true,
                'code_column' => 'item_code_local_vat',
            ],
            self::EXPORT_NO_VAT => [
                'key' => self::EXPORT_NO_VAT,
                'label' => 'نقل صادر بدون قيمة مضافة',
                'has_vat' => false,
                'code_column' => 'item_code_export_no_vat',
            ],
            self::TRANSIT_NO_VAT => [
                'key' => self::TRANSIT_NO_VAT,
                'label' => 'نقل ترانزيت بدون قيمة مضافة',
                'has_vat' => false,
                'code_column' => 'item_code_transit_no_vat',
            ],
        ];
    }

    public static function isValid(?string $type): bool
    {
        return is_string($type) && isset(self::definitions()[$type]);
    }

    /**
     * @return array{key:string,label:string,has_vat:bool,code_column:string}
     */
    public static function definition(string $type): array
    {
        return self::definitions()[$type];
    }

    public static function hasVat(string $type): bool
    {
        return (bool) (self::definitions()[$type]['has_vat'] ?? false);
    }

    /**
     * @return list<string>
     */
    public static function keys(): array
    {
        return array_keys(self::definitions());
    }
}
