<?php

namespace App\Models;

use App\Support\EtaInvoiceType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CompanyFatoorah extends Model
{
    use HasFactory;

    protected $guarded = ['id', 'created_at', 'updated_at'];

    public function displayName(): string
    {
        return (string) ($this->company_name ?? $this->name ?? '');
    }

    public function itemCodeForType(string $invoiceType): string
    {
        $definition = EtaInvoiceType::definition($invoiceType);
        $column = $definition['code_column'];
        $code = trim((string) ($this->{$column} ?? ''));

        if ($code !== '') {
            return $code;
        }

        return trim((string) ($this->itemCode ?? ''));
    }

    /**
     * Invoice types exposed to the desktop client for user selection.
     *
     * @return list<array{key:string,label:string,has_vat:bool,item_code:string}>
     */
    public function invoiceTypesForDesktop(): array
    {
        $types = [];

        foreach (EtaInvoiceType::definitions() as $definition) {
            $itemCode = $this->itemCodeForType($definition['key']);
            if ($itemCode === '') {
                continue;
            }

            $types[] = [
                'key' => $definition['key'],
                'label' => $definition['label'],
                'has_vat' => $definition['has_vat'],
                'item_code' => $itemCode,
                'company_id' => $this->id,
            ];
        }

        return $types;
    }
}
