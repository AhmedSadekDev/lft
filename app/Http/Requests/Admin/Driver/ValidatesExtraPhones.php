<?php

namespace App\Http\Requests\Admin\Driver;

use App\Models\Driver;

trait ValidatesExtraPhones
{
    protected function prepareForValidation()
    {
        $phones = $this->input('extra_phones');
        if (is_array($phones)) {
            $this->merge([
                'extra_phones' => array_values(array_filter(
                    array_map(fn ($phone) => is_scalar($phone) ? trim((string) $phone) : $phone, $phones),
                    fn ($phone) => $phone !== null && $phone !== ''
                )),
            ]);
        }
    }

    private function extraPhoneRules(?int $ignoreId = null): array
    {
        if (! Driver::extraPhonesReady()) {
            return [];
        }

        return [
            'extra_phones' => 'nullable|array|max:10',
            'extra_phones.*' => ['required', 'numeric', 'digits_between:9,12', 'distinct', 'different:phone', 'unique:drivers,phone'.($ignoreId ? ','.$ignoreId : '')],
        ];
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            if (! Driver::extraPhonesReady()) {
                return;
            }

            $current = $this->route('driver');
            $ignoreId = $current instanceof Driver ? $current->id : $current;
            $candidates = ['phone' => $this->input('phone')];
            foreach ((array) $this->input('extra_phones', []) as $i => $phone) {
                $candidates['extra_phones.'.$i] = $phone;
            }

            foreach ($candidates as $field => $phone) {
                if (! is_scalar($phone) || ! ctype_digit((string) $phone) || $validator->errors()->has($field)) {
                    continue;
                }
                $taken = Driver::query()
                    ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
                    ->where('extra_phones', 'like', '%"'.$phone.'"%')
                    ->exists();
                if ($taken) {
                    $validator->errors()->add($field, 'رقم الهاتف '.$phone.' مسجل لسائق آخر.');
                }
            }
        });
    }
}
