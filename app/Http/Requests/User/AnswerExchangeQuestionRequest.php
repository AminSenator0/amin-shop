<?php

namespace App\Http\Requests\User;

use Illuminate\Foundation\Http\FormRequest;

class AnswerExchangeQuestionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // مالکیت تیکت در کنترلر/سرویس چک می‌شود
    }

    public function rules(): array
    {
        return [
            'question_key' => ['required', 'string', 'max:50'],
            'value' => ['required', 'string', 'max:100'],
        ];
    }

    public function messages(): array
    {
        return [
            'question_key.required' => 'سوال مشخص نشده است.',
            'value.required' => 'یکی از گزینه‌ها را انتخاب کنید.',
        ];
    }
}