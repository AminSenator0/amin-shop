<?php

namespace App\Http\Requests\User;

use Illuminate\Foundation\Http\FormRequest;

class StoreExchangeMessageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // مالکیت و وضعیت تیکت در سرویس چک می‌شود
    }

    public function rules(): array
    {
        $maxPhotos = (int) config('exchange.max_photos', 5);

        return [
            'body' => ['nullable', 'string', 'max:2000'],
            'photos' => ['nullable', 'array', 'max:'.$maxPhotos],
            'photos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:5120'], // حداکثر ۵ مگابایت هر عکس
        ];
    }

    public function messages(): array
    {
        $maxPhotos = (int) config('exchange.max_photos', 5);

        return [
            'body.max' => 'متن پیام نباید بیش از ۲۰۰۰ کاراکتر باشد.',
            'photos.max' => "حداکثر {$maxPhotos} عکس می‌توانید ارسال کنید.",
            'photos.*.image' => 'فایل ارسالی باید عکس باشد.',
            'photos.*.mimes' => 'فرمت عکس باید jpg، png یا webp باشد.',
            'photos.*.max' => 'حجم هر عکس نباید بیش از ۵ مگابایت باشد.',
        ];
    }

    /**
     * حداقل متن یا یک عکس باید ارسال شود.
     */
    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $hasBody = trim((string) $this->input('body', '')) !== '';
            $hasPhotos = ! empty($this->file('photos'));

            if (! $hasBody && ! $hasPhotos) {
                $validator->errors()->add('body', 'متن پیام یا حداقل یک عکس الزامی است.');
            }
        });
    }
}