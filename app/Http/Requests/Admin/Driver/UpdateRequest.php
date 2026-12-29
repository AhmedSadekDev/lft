<?php

namespace App\Http\Requests\Admin\Driver;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class UpdateRequest extends FormRequest
{
    use ValidatesExtraPhones;

    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize()
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules()
    {
        return [
            'name'             => 'required|string|max:255',
            'phone'            => 'required|digits_between:9,12|numeric|unique:drivers,phone,'. $this->driver->id,
            'national_id'      => 'nullable|string|max:20',
            'passport_number'  => 'nullable|string|max:50',
            'ownership'        => 'nullable|in:company,external',
        ] + $this->extraPhoneRules($this->driver->id);
    }

    /**
     * Get custom attributes for validator errors.
     *
     * @return array<string, mixed>
     */
    public function attributes()
    {
        return [
            'name'             => __('admin.name'),
            'phone'            => __('admin.phone'),
            'extra_phones'     => 'أرقام الهاتف الإضافية',
            'extra_phones.*'   => 'رقم الهاتف الإضافي',
            'national_id'      => __('admin.national_id'),
            'passport_number'  => __('admin.passport_number'),
        ];
    }

    /**
     * Get the response for a failed validation attempt.
     *
     * @param  array<string, mixed>  $errors
     * @return \Illuminate\Http\RedirectResponse
     */
    protected function failedValidation(Validator $validator){
        throw new HttpResponseException(redirect()->back()->withErrors($validator->errors())->withInput());
    }

}
