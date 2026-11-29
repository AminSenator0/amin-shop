@props(['content' => ''])

@php
    $html = trim((string) $content);
    $hasTags = $html !== '' && strip_tags($html) !== $html;
@endphp

@if($html !== '')
    <div class="rich-description">
        @if($hasTags)
            {{-- HTML ساخته‌شده با ادیتور — پاک‌سازی مجدد هنگام خروجی (دفاع دولایه) --}}
            {!! sanitize_rich_text($html) !!}
        @else
            {{-- توضیحات قدیمی متن‌ساده --}}
            <p>{!! nl2br(e($html)) !!}</p>
        @endif
    </div>

    <style>
        .rich-description {
            direction: rtl;
            text-align: right;
            color: #52525b;
            font-size: 0.875rem;
            line-height: 1.9;
            word-break: break-word;
        }
        .rich-description p {
            margin: 0 0 0.75rem;
        }
        .rich-description p:last-child {
            margin-bottom: 0;
        }
        .rich-description h2,
        .rich-description h3,
        .rich-description h4 {
            color: #18181b;
            font-weight: 800;
            line-height: 1.5;
            margin: 1.25rem 0 0.5rem;
        }
        .rich-description h2:first-child,
        .rich-description h3:first-child,
        .rich-description h4:first-child {
            margin-top: 0;
        }
        .rich-description h2 { font-size: 1.125rem; }
        .rich-description h3 { font-size: 1rem; }
        .rich-description h4 { font-size: 0.9375rem; }
        .rich-description ul,
        .rich-description ol {
            margin: 0 0 0.75rem;
            padding-right: 1.5rem;
        }
        .rich-description ul { list-style: disc; }
        .rich-description ol { list-style: decimal; }
        .rich-description li {
            margin-bottom: 0.25rem;
        }
        .rich-description li::marker {
            color: #0f766e;
        }
        .rich-description a {
            color: #0f766e;
            font-weight: 600;
            text-decoration: underline;
            text-underline-offset: 3px;
            transition: color 0.2s ease;
        }
        .rich-description a:hover {
            color: #115e59;
        }
        .rich-description strong,
        .rich-description b {
            color: #27272a;
            font-weight: 700;
        }
        .rich-description blockquote {
            margin: 0.75rem 0;
            padding: 0.625rem 1rem;
            border-right: 3px solid #0f766e;
            background: #f4f4f5;
            border-radius: 0.5rem;
            color: #3f3f46;
        }
    </style>
@endif