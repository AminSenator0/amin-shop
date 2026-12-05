<?php

namespace App\Http\Requests\Admin;

use DOMDocument;
use DOMElement;
use Illuminate\Foundation\Http\FormRequest;

class EnamadSettingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'code' => ['nullable', 'string', 'max:8000'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if (! $this->filled('code')) {
                return;
            }

            if (! str_contains($this->input('code'), 'trustseal.enamad.ir')) {
                $validator->errors()->add(
                    'code',
                    'کد واردشده متعلق به اینماد نیست؛ کد را از پنل کاربری اینماد (بخش دسترسی‌ها و امکانات) کپی کنید.'
                );

                return;
            }

            if ($this->sanitize($this->input('code')) === null) {
                $validator->errors()->add(
                    'code',
                    'ساختار کد اینماد معتبر نیست؛ فقط یک لینک (a) حاوی یک تصویر (img) از دامنه enamad.ir قابل قبول است.'
                );
            }
        });
    }

    public function cleanCode(): string
    {
        if (! $this->filled('code')) {
            return '';
        }

        return $this->sanitize($this->input('code')) ?? '';
    }

    /**
     * فقط تگ <a> حاوی <img> از دامنه enamad.ir نگه می‌دارد و
     * طبق اعلام رسمی اینماد، attribute مخرب rel را حذف می‌کند.
     */
    private function sanitize(string $code): ?string
    {
        $prev = libxml_use_internal_errors(true);

        $dom = new DOMDocument();
        $loaded = $dom->loadHTML(
            '<?xml encoding="UTF-8">' . $code,
            LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
        );

        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        if (! $loaded) {
            return null;
        }

        // حذف هر تگی غیر از a و img
        $toRemove = [];
        foreach ($dom->getElementsByTagName('*') as $node) {
            if (! in_array(strtolower($node->nodeName), ['a', 'img'], true)) {
                $toRemove[] = $node;
            }
        }
        foreach ($toRemove as $node) {
            $node->parentNode->removeChild($node);
        }

        $anchors = $dom->getElementsByTagName('a');
        $imgs = $dom->getElementsByTagName('img');

        if ($anchors->length !== 1 || $imgs->length !== 1) {
            return null;
        }

        $anchor = $anchors->item(0);
        $img = $imgs->item(0);

        if ($img->parentNode !== $anchor) {
            return null;
        }

        $hrefHost = strtolower((string) parse_url($anchor->getAttribute('href'), PHP_URL_HOST));
        $srcHost = strtolower((string) parse_url($img->getAttribute('src'), PHP_URL_HOST));

        if (! $this->isEnamadHost($hrefHost) || ! $this->isEnamadHost($srcHost)) {
            return null;
        }

        $this->filterAttributes($anchor, ['href', 'target', 'referrerpolicy', 'title']);
        $this->filterAttributes($img, ['src', 'alt', 'style', 'referrerpolicy', 'code']);

        // طبق اعلام اینماد، rel="noopener noreferrer" باعث عدم نمایش لوگو می‌شود
        if ($anchor->hasAttribute('rel')) {
            $anchor->removeAttribute('rel');
        }

        return trim($dom->saveHTML());
    }

    private function isEnamadHost(string $host): bool
    {
        return $host === 'enamad.ir' || str_ends_with($host, '.enamad.ir');
    }

    private function filterAttributes(DOMElement $node, array $allowed): void
    {
        $toRemove = [];

        foreach ($node->attributes as $attr) {
            if (! in_array(strtolower($attr->nodeName), $allowed, true)) {
                $toRemove[] = $attr->nodeName;
            }
        }

        foreach ($toRemove as $name) {
            $node->removeAttribute($name);
        }
    }
}