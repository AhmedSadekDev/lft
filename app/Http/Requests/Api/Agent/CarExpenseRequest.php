<?php

namespace App\Http\Requests\Api\Agent;

use App\Http\Requests\Api\Agent\Concerns\MapsAgentExpenseNotes;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use App\Traits\ResponseTrait;
use Illuminate\Validation\ValidationException;

class CarExpenseRequest extends FormRequest
{
    use ResponseTrait, MapsAgentExpenseNotes;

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
            'value'     => 'required|numeric',
            'delivery_policy_id'  => 'required|exists:delivery_policies,id',
            'service_id'  => 'required|exists:services,id',
            'notes'     => 'sometimes',
            'image'         => 'sometimes|mimes:png,jpg,jpeg|max:10000',
            'images'        => 'sometimes|nullable|array|max:20',
            'images.*'      => ['nullable', new \App\Rules\UploadedImageOrBase64()],

        ];
    }

    protected function failedValidation(Validator $validator){
        $response = $this->validationError($validator->errors()->first());
        throw new ValidationException($validator, $response);
    }
}
