<?php

namespace App\Http\Requests\User;

use Illuminate\Foundation\Http\FormRequest;

class SubmitExchangeTrackingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // مالکیت و وضعیت تیکت در سرویس چک می‌شود
    }

    public function rules(): array
    {
        return [
            'tracking_code' => ['required', 'string', 'min:5', 'max:50'],
        ];
    }

    public function messages(): array
    {
        return [
            'tracking_code.required' => 'کد رهگیری پستی را وارد کنید.',
            'tracking_code.min' => 'کد رهگیری معتبر نیست.',
            'tracking_code.max' => 'کد رهگیری معتبر نیست.',
        ];
    }
}