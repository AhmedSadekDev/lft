<?php

namespace App\Http\Requests\Api\Agent;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use App\Traits\ResponseTrait;
use Illuminate\Validation\ValidationException;

class unloadingBookingSailRequest extends FormRequest
{
    use ResponseTrait;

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
            'booking_container_id'  => 'required|exists:booking_containers,id',
            'sail_of_number'  => 'required',
            'image'         => 'sometimes|nullable',
            'images'        => 'sometimes|nullable|array|max:20',
            'images.*'      => ['nullable', new \App\Rules\UploadedImageOrBase64()],
            'unloading_image' => 'sometimes|nullable',
            'unloading_image_sail' => 'sometimes|nullable',
        ];
    }

    protected function failedValidation(Validator $validator){
        $response = $this->validationError($validator->errors()->first());
        throw new ValidationException($validator, $response);
    }
}
