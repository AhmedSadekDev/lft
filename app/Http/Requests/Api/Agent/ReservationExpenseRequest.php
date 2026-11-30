<?php

namespace App\Http\Requests\Api\Agent;

use App\Http\Requests\Api\Agent\Concerns\MapsAgentExpenseNotes;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use App\Traits\ResponseTrait;
use Illuminate\Validation\ValidationException;

class ReservationExpenseRequest extends FormRequest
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
            'value'     => 'required|numeric|min:0.01',
            'booking_id'  => 'required|exists:bookings,id',
            // 'service_category_id'  => 'required|exists:service_categories,id',
            'service_id'  => 'required|exists:services,id',
            'notes'     => 'sometimes',
            'image'         => 'sometimes|mimes:png,jpg,jpeg|max:10000',
            'images'        => 'sometimes|nullable|array|max:20',
            'images.*'      => ['nullable', new \App\Rules\UploadedImageOrBase64()],
            'booking_container_id' => 'required|exists:booking_containers,id',
            'type_id' => 'required|integer|in:0,1,2'

        ];
    }

    protected function failedValidation(Validator $validator){
        $response = $this->validationError($validator->errors()->first());
        throw new ValidationException($validator, $response);
    }
}
