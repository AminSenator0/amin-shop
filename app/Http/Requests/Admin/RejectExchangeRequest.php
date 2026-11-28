<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class RejectExchangeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // میدلور ادمین سطح دسترسی را تضمین می‌کند
    }

    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'reason.required' => 'دلیل رد درخواست را وارد کنید.',
            'reason.min' => 'دلیل رد خیلی کوتاه است.',
            'reason.max' => 'دلیل رد نباید بیش از ۵۰۰ کاراکتر باشد.',
        ];
    }
}