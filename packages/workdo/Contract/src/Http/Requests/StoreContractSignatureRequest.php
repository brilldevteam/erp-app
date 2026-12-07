<?php

namespace Workdo\Contract\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreContractSignatureRequest extends FormRequest
{
    public function authorize()
    {
        return true;
    }

    public function rules()
    {
        return [
            'signature_data' => ['required', 'string', 'min:10', 'max:65000', 'regex:/\Adata:image\/(png|jpeg);base64,[A-Za-z0-9+\/]+=*\z/'],
            'signature_type' => 'required|in:digital,drawn',
        ];
    }

    public function messages()
    {
        return [
            'signature_data.required' => __('Signature is required.'),
            'signature_data.string' => __('Signature must be a valid string.'),
            'signature_data.regex' => __('Signature is not valid.'),
            'signature_data.max' => __('Signature is too large.'),
            'signature_data.min' => __('Signature data is too short.'),
            'signature_type.required' => __('Signature type is required.'),
            'signature_type.in' => __('Signature type must be either digital or drawn.'),
        ];
    }
}
