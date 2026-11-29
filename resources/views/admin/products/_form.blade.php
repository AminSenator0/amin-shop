@php
    $product = $product ?? null;
    $isEdit = isset($product);
    $apparelCategoryIds = $categories->filter(
        fn ($category) => (bool) preg_match('/(پوشاک|کفش|لباس|پیراهن|کت|هودی|شلوار)/u', $category->name)
    )->pluck('id')->values();

    $existingAttributes = $product
        ? $product->attributeValues->map(fn($av) => [
            'id' => $av->product_attribute_id,
            'name' => $av->attribute->name,
            'value' => $av->value,
        ])->values()
        : collect();

    // ساخت داده فیلدهای سفارشی برای نمایش (حالت ویرایش / old بعد از خطای اعتبارسنجی)
    $customFields = old('custom_fields', $isEdit && $product->relationLoaded('customFields') ? $product->customFields->sortBy('sort_order')->map(function ($f) {
        $optionRows = $f->optionDetails->map(fn ($o) => [
            'value' => $o->value,
            'stock' => $o->hasCustomStock() ? $o->stock : '',
            'price' => $o->hasCustomPrice() ? $o->price : '',
            'image' => $o->image ?? '',
        ])->values()->toArray();

        // سازگاری با داده قدیمی: فیلد select بدون جزئیات → گزینه‌ها به‌صورت ردیف value-only نمایش داده شوند
        if ($optionRows === [] && is_array($f->options) && $f->options !== []) {
            $optionRows = array_map(fn ($v) => ['value' => $v, 'stock' => '', 'price' => '', 'image' => ''], $f->options);
        }

        return [
            'label' => $f->label,
            'type' => $f->type,
            'display_type' => $f->display_type ?: 'buttons',
            'options' => is_array($f->options) ? implode("\n", $f->options) : ($f->options ?? ''),
            'option_rows' => $optionRows,
            'is_required' => $f->is_required,
            'sort_order' => $f->sort_order,
        ];
    })->values()->toArray() : []);

    // تصاویر گالری محصول (برای انتخاب تصویر گزینه — فقط در ویرایش)
    $galleryImages = $isEdit
        ? $product->images()->orderBy('sort_order')->pluck('path')->toArray()
        : [];
@endphp

@if($errors->any())
    <div class="admin-alert-error mb-6">
        <svg class="mt-0.5 h-5 w-5 shrink-0 text-rose-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
        <div>
            <p class="font-bold">لطفاً خطاهای فرم را بررسی کنید:</p>
            <ul class="mt-1 list-inside list-disc text-sm">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    </div>
@endif

<div class="space-y-8">
    <x-admin.form-section title="اطلاعات اصلی">
        <div>
            <label class="admin-field-label" for="category_id">دسته‌بندی <span class="text-rose-500">*</span></label>
            <select name="category_id" id="category_id" class="admin-select w-full" required>
                <option value="">انتخاب دسته‌بندی...</option>
                @foreach($categories as $cat)
                    <option value="{{ $cat->id }}" @selected(old('category_id', $product?->category_id ?? '') == $cat->id)>{{ $cat->name }}</option>
                @endforeach
            </select>
            @error('category_id')<p class="admin-field-error">{{ $message }}</p>@enderror
            @if($categories->isEmpty())
                <p class="admin-field-hint text-amber-600">هنوز دسته‌بندی فعالی وجود ندارد. <a href="{{ route('admin.categories.create') }}" class="font-bold underline">ایجاد دسته‌بندی</a></p>
            @endif
        </div>
        <div>
            <label class="admin-field-label" for="brand_id">برند</label>
            <select name="brand_id" id="brand_id" class="admin-select w-full">
                <option value="">بدون برند</option>
                @foreach($brands as $brand)
                    <option value="{{ $brand->id }}" @selected(old('brand_id', $product?->brand_id ?? '') == $brand->id)>{{ $brand->name }}</option>
                @endforeach
            </select>
            @error('brand_id')<p class="admin-field-error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="admin-field-label" for="name">نام محصول <span class="text-rose-500">*</span></label>
            <input type="text" name="name" id="name" value="{{ old('name', $product?->name ?? '') }}" class="admin-input w-full" placeholder="مثلاً: گوشی سامسونگ گلکسی S24" required>
            @error('name')<p class="admin-field-error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="admin-field-label" for="slug">نشانی اینترنتی (اسلاگ)</label>
            <input type="text" name="slug" id="slug" value="{{ old('slug', $product?->slug ?? '') }}" placeholder="خالی بگذارید تا خودکار ساخته شود" dir="ltr" class="admin-input w-full text-left">
            @error('slug')<p class="admin-field-error">{{ $message }}</p>@enderror
            <p class="admin-field-hint">فقط حروف انگلیسی کوچک، اعداد و خط تیره</p>
        </div>
        <div>
            <label class="admin-field-label" for="sku">کد SKU <span class="text-rose-500">*</span></label>
            <input type="text" name="sku" id="sku" value="{{ old('sku', $product?->sku ?? '') }}" class="admin-input w-full" placeholder="مثلاً: PRD-001" dir="ltr" required>
            @error('sku')<p class="admin-field-error">{{ $message }}</p>@enderror
        </div>
    </x-admin.form-section>

    <x-admin.form-section title="گزینه‌های خرید">
        <div>
            <label class="admin-field-label" for="sizes">سایزهای موجود</label>
            <textarea name="sizes" id="sizes" rows="3" class="admin-input w-full resize-y" placeholder="هر سایز در یک خط&#10;مثلاً: S&#10;M&#10;L&#10;XL">{{ old('sizes', isset($product) && $product->sizes ? implode("\n", $product->sizes) : '') }}</textarea>
            @error('sizes')<p class="admin-field-error">{{ $message }}</p>@enderror
            <p class="admin-field-hint">اختیاری — اگر خالی باشد، انتخاب سایز در فروشگاه نمایش داده نمی‌شود</p>
        </div>
        <div>
            <label class="admin-field-label" for="colors">رنگ‌های موجود</label>
            <textarea name="colors" id="colors" rows="3" class="admin-input w-full resize-y" placeholder="هر رنگ در یک خط&#10;مثلاً: مشکی&#10;سفید&#10;آبی">{{ old('colors', isset($product) && $product->colors ? implode("\n", $product->colors) : '') }}</textarea>
            @error('colors')<p class="admin-field-error">{{ $message }}</p>@enderror
            <p class="admin-field-hint">اختیاری — اگر خالی باشد، انتخاب رنگ در فروشگاه نمایش داده نمی‌شود</p>
        </div>

        {{-- موجودی واریانت‌ها (سایز + رنگ) --}}
        <div class="md:col-span-2">
            <div class="rounded-lg border border-zinc-200 bg-white" id="variants-card" style="display: none;">
                <div class="border-b border-zinc-100 bg-zinc-50 px-4 py-3">
                    <strong class="text-sm font-semibold text-zinc-800">موجودی بر اساس سایز و رنگ</strong>
                    <p class="mt-0.5 text-xs text-zinc-500">برای هر ترکیب، موجودی جداگانه وارد کنید.</p>
                </div>
                <div class="p-4">
                    <div id="variants-matrix" class="overflow-x-auto"></div>
                </div>
            </div>
        </div>

        <x-admin.size-chart-editor
            :value="$product?->size_chart"
            :apparel-category-ids="$apparelCategoryIds"
        />
        @error('size_chart')<p class="admin-field-error md:col-span-2">{{ $message }}</p>@enderror
    </x-admin.form-section>

    {{-- مشخصات فنی (Attributes) - فقط اگه Attribute توی دیتابیس باشه --}}
    @if($attributes->isNotEmpty())
    <x-admin.form-section title="مشخصات فنی (اختیاری)">
        <div class="md:col-span-2">
            <p class="text-xs text-zinc-500 mb-3">اگه می‌خوای این محصول مشخصات فنی داشته باشه، اضافه کن. در غیر این صورت خالی بذار.</p>
            
            <div id="attributes-container" class="space-y-3">
                @foreach($existingAttributes as $idx => $attr)
                    <div class="attribute-row flex gap-3 items-start" data-index="{{ $idx }}">
                        <select name="attributes[{{ $idx }}][attribute_id]" class="admin-select flex-1 min-w-0">
                            <option value="">انتخاب ویژگی...</option>
                            @foreach($attributes as $a)
                                <option value="{{ $a->id }}" @selected($attr['id'] == $a->id)>{{ $a->name }}</option>
                            @endforeach
                        </select>
                        <input type="text" name="attributes[{{ $idx }}][value]" value="{{ $attr['value'] }}" 
                            class="admin-input flex-1 min-w-0" placeholder="مقدار (مثلاً: ۸ گیگابایت)">
                        <button type="button" class="text-rose-500 hover:text-rose-700 p-2 shrink-0 transition-colors remove-attr-btn" title="حذف">
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                        </button>
                    </div>
                @endforeach
            </div>

            <button type="button" id="add-attribute-btn" class="mt-4 inline-flex items-center gap-2 text-sm font-medium text-emerald-700 hover:text-emerald-800 transition-colors">
                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                افزودن ویژگی
            </button>

            @error('attributes')<p class="admin-field-error mt-2">{{ $message }}</p>@enderror
            @error('attributes.*.attribute_id')<p class="admin-field-error mt-1">{{ $message }}</p>@enderror
            @error('attributes.*.value')<p class="admin-field-error mt-1">{{ $message }}</p>@enderror
        </div>
    </x-admin.form-section>
    @endif
       
    <x-admin.form-section title="قیمت و موجودی">
        <div>
            <label class="admin-field-label" for="price">قیمت (تومان)</label>
            <input type="text" name="price" id="price" value="{{ old('price', $product ? format_number($product->price, false) : '') }}" data-price-input class="admin-input w-full" placeholder="خالی = از گزینه‌ها" dir="ltr" inputmode="numeric">
            @error('price')<p class="admin-field-error">{{ $message }}</p>@enderror
            <p class="admin-field-hint">اگر خالی بگذارید، از حداقل قیمت گزینه‌های فیلدهای سفارشی محاسبه می‌شود</p>
        </div>
        <div>
            <label class="admin-field-label" for="compare_price">قیمت قبل از تخفیف (تومان)</label>
            <input type="text" name="compare_price" id="compare_price" value="{{ old('compare_price', $product?->compare_price ? format_number($product->compare_price, false) : '') }}" data-price-input class="admin-input w-full" placeholder="اختیاری" dir="ltr" inputmode="numeric">
            @error('compare_price')<p class="admin-field-error">{{ $message }}</p>@enderror
            <p class="admin-field-hint">برای نمایش خط‌خورده روی فروشگاه</p>
        </div>
        <div>
            <label class="admin-field-label" for="stock">موجودی کل</label>
            <x-admin.number-stepper
                name="stock"
                id="stock"
                :value="old('stock', $product?->stock ?? 0)"
                :min="0"
                class="w-full max-w-[12rem]"
            />
            @error('stock')<p class="admin-field-error">{{ $message }}</p>@enderror
            <p class="admin-field-hint" id="stock-hint">اگر خالی بگذارید، از مجموع موجودی گزینه‌ها محاسبه می‌شود.</p>
        </div>
        <div>
            <label class="admin-field-label" for="weight">وزن (گرم)</label>
            <input type="text" name="weight" id="weight" value="{{ old('weight', $product?->weight ? to_persian_digits((string) $product->weight) : '') }}" data-numeric-input class="admin-input w-full" placeholder="اختیاری" dir="ltr" inputmode="numeric">
            @error('weight')<p class="admin-field-error">{{ $message }}</p>@enderror
            <p class="admin-field-hint">برای محاسبه هزینه ارسال</p>
        </div>
    </x-admin.form-section>

    <x-admin.form-section title="تصاویر">
        <div class="md:col-span-2">
            <label class="admin-field-label">مدیریت تصاویر @unless($isEdit)<span class="text-rose-500">*</span>@endunless</label>
            <x-admin.product-image-manager :product="$product" :required="! $isEdit" />
            <p class="admin-field-hint mt-2">فرمت‌های مجاز: JPG، PNG، WebP — حداکثر ۲ مگابایت برای هر تصویر</p>
        </div>
    </x-admin.form-section>

    <x-admin.form-section title="توضیحات">
        <div class="md:col-span-2">
            <label class="admin-field-label" for="short_description">توضیح کوتاه</label>
            <input type="text" name="short_description" id="short_description" value="{{ old('short_description', $product?->short_description ?? '') }}" class="admin-input w-full" placeholder="خلاصه‌ای کوتاه برای نمایش در لیست محصولات" maxlength="500">
            @error('short_description')<p class="admin-field-error">{{ $message }}</p>@enderror
        </div>
                <div class="md:col-span-2">
            <label class="admin-field-label" for="card_text">متن کارت محصول (اختیاری)</label>
            <input type="text" name="card_text" id="card_text" value="{{ old('card_text', $product?->card_text ?? '') }}" class="admin-input w-full" placeholder="مثلاً: ارسال رایگان یا موجودی محدود" maxlength="100">
            @error('card_text')<p class="admin-field-error">{{ $message }}</p>@enderror
                        <p class="admin-field-hint">اگر پر شود، زیر قیمت در صفحه محصول (هم محصول عادی و هم صفحه پیش‌فروش) نمایش داده می‌شود؛ اگر خالی بماند، چیزی اضافه نمی‌شود.</p>
        </div>
        <div class="md:col-span-2">
            <label class="admin-field-label" for="description">توضیحات کامل</label>
            <textarea name="description" id="description" rows="5" class="admin-input w-full resize-y" placeholder="جزئیات، مشخصات و ویژگی‌های محصول...">{{ old('description', $product?->description ?? '') }}</textarea>

            {{-- ═══ ادیتور متن غنی (بدون وابستگی خارجی — سازگار با CSP) ═══ --}}
            <div id="rich-editor" class="rte-wrap" dir="rtl">
                <div id="rich-editor-toolbar" class="rte-toolbar" role="toolbar" aria-label="ابزار قالب‌بندی متن">
                    <button type="button" class="rte-btn" data-rte-cmd="bold" title="پررنگ"><span class="rte-glyph" style="font-weight:800">B</span></button>
                    <button type="button" class="rte-btn" data-rte-cmd="italic" title="مورب"><span class="rte-glyph" style="font-style:italic">I</span></button>
                    <button type="button" class="rte-btn" data-rte-cmd="underline" title="زیرخط"><span class="rte-glyph" style="text-decoration:underline">U</span></button>
                    <button type="button" class="rte-btn" data-rte-cmd="strikeThrough" title="خط‌خورده"><span class="rte-glyph" style="text-decoration:line-through">S</span></button>
                    <span class="rte-sep"></span>
                    <button type="button" class="rte-btn rte-btn-wide" data-rte-cmd="h2" title="تیتر بزرگ">تیتر ۲</button>
                    <button type="button" class="rte-btn rte-btn-wide" data-rte-cmd="h3" title="تیتر کوچک">تیتر ۳</button>
                    <button type="button" class="rte-btn rte-btn-wide" data-rte-cmd="p" title="متن عادی">متن</button>
                    <span class="rte-sep"></span>
                    <button type="button" class="rte-btn" data-rte-cmd="insertUnorderedList" title="لیست نقطه‌ای">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M9 6h11M9 12h11M9 18h11"/><circle cx="4.5" cy="6" r="1.3" fill="currentColor" stroke="none"/><circle cx="4.5" cy="12" r="1.3" fill="currentColor" stroke="none"/><circle cx="4.5" cy="18" r="1.3" fill="currentColor" stroke="none"/></svg>
                    </button>
                    <button type="button" class="rte-btn" data-rte-cmd="insertOrderedList" title="لیست شماره‌دار">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M10 6h10M10 12h10M10 18h10"/><text x="3" y="8" font-size="7" fill="currentColor" stroke="none" font-weight="700">1</text><text x="3" y="14" font-size="7" fill="currentColor" stroke="none" font-weight="700">2</text><text x="3" y="20" font-size="7" fill="currentColor" stroke="none" font-weight="700">3</text></svg>
                    </button>
                    <span class="rte-sep"></span>
                    <button type="button" class="rte-btn" data-rte-cmd="createLink" title="لینک‌دار کردن متن انتخاب‌شده">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M13.19 8.688a4.5 4.5 0 011.242 7.244l-4.5 4.5a4.5 4.5 0 01-6.364-6.364l1.757-1.757m13.35-.622l1.757-1.757a4.5 4.5 0 00-6.364-6.364l-4.5 4.5a4.5 4.5 0 001.242 7.244"/></svg>
                    </button>
                    <button type="button" class="rte-btn" data-rte-cmd="unlink" title="حذف لینک">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M13.19 8.688a4.5 4.5 0 011.242 7.244l-4.5 4.5a4.5 4.5 0 01-6.364-6.364l1.757-1.757m13.35-.622l1.757-1.757a4.5 4.5 0 00-6.364-6.364l-4.5 4.5a4.5 4.5 0 001.242 7.244"/><path d="M4 4l16 16"/></svg>
                    </button>
                    <button type="button" class="rte-btn" data-rte-cmd="removeFormat" title="حذف قالب‌بندی">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>
                <div id="rich-editor-area" class="rte-area" contenteditable="true" data-placeholder="جزئیات، مشخصات و ویژگی‌های محصول..."></div>
            </div>

            @error('description')<p class="admin-field-error">{{ $message }}</p>@enderror
            <p class="admin-field-hint">می‌توانید متن را پررنگ یا زیرخط‌دار کنید، تیتر و لیست بسازید و روی متن انتخاب‌شده لینک بگذارید.</p>
        </div>
    </x-admin.form-section>

    <x-admin.form-section title="بهینه‌سازی موتور جستجو (SEO)">
        <div>
            <label class="admin-field-label" for="meta_title">عنوان SEO</label>
            <input type="text" name="meta_title" id="meta_title" value="{{ old('meta_title', $product?->meta_title ?? '') }}" class="admin-input w-full" placeholder="عنوانی برای نتایج گوگل">
            @error('meta_title')<p class="admin-field-error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="admin-field-label" for="meta_description">توضیح SEO</label>
            <input type="text" name="meta_description" id="meta_description" value="{{ old('meta_description', $product?->meta_description ?? '') }}" class="admin-input w-full" placeholder="توضیح کوتاه برای موتورهای جستجو">
            @error('meta_description')<p class="admin-field-error">{{ $message }}</p>@enderror
        </div>
    </x-admin.form-section>

    {{-- ═══ فیلدهای سفارشی محصول ═══ --}}
    <x-admin.form-section title="فیلدهای سفارشی (قبل از سبد)">
        <div class="md:col-span-2">
            <p class="text-xs text-zinc-500 mb-3">
                این فیلدها در صفحه محصول، <strong>قبل از دکمه «افزودن به سبد»</strong> به مشتری نمایش داده می‌شوند. برای فیلدهای «لیست کشویی» می‌توانید برای هر گزینه موجودی، قیمت و تصویر جداگانه تعریف کنید (خالی = از محصول).
            </p>

            <div id="custom-fields-container" class="space-y-3">
                @forelse($customFields as $index => $field)
                    <div class="custom-field-row rounded-lg border border-zinc-200 bg-white p-4" data-index="{{ $index }}">
                        <div class="grid grid-cols-1 md:grid-cols-12 gap-3">
                            <div class="md:col-span-4">
                                <label class="admin-field-label">عنوان فیلد <span class="text-rose-500">*</span></label>
                                <input type="text" name="custom_fields[{{ $index }}][label]" value="{{ $field['label'] ?? '' }}" class="admin-input w-full" placeholder="مثال: جنس پارچه" required>
                            </div>
                            <div class="md:col-span-3">
                                <label class="admin-field-label">نوع فیلد <span class="text-rose-500">*</span></label>
                                <select name="custom_fields[{{ $index }}][type]" class="admin-select w-full cf-type" required>
                                    <option value="text" {{ ($field['type'] ?? 'text') == 'text' ? 'selected' : '' }}>متن تک‌خطی</option>
                                    <option value="email" {{ ($field['type'] ?? '') == 'email' ? 'selected' : '' }}>ایمیل</option>
                                    <option value="password" {{ ($field['type'] ?? '') == 'password' ? 'selected' : '' }}>رمز عبور</option>
                                    <option value="select" {{ ($field['type'] ?? '') == 'select' ? 'selected' : '' }}>انتخاب از گزینه‌ها</option>
                                </select>
                            </div>
                            <div class="md:col-span-2">
                                <label class="admin-field-label">ترتیب</label>
                                <input type="number" name="custom_fields[{{ $index }}][sort_order]" value="{{ $field['sort_order'] ?? $index }}" class="admin-input w-full" min="0">
                            </div>
                            <div class="md:col-span-3 flex items-end gap-3">
                                <label class="flex items-center gap-2 cursor-pointer mb-2">
                                    <input type="checkbox" name="custom_fields[{{ $index }}][is_required]" value="1" class="admin-checkbox" {{ !empty($field['is_required']) ? 'checked' : '' }}>
                                    <span class="text-sm text-zinc-700">اجباری</span>
                                </label>
                                <button type="button" class="text-rose-500 hover:text-rose-700 p-2 transition-colors remove-cf-btn" title="حذف فیلد">
                                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                </button>
                            </div>

                            {{-- ═══ بخش گزینه‌ها (فقط برای type=select) ═══ --}}
                            <div class="md:col-span-12 cf-options {{ ($field['type'] ?? 'text') !== 'select' ? 'hidden' : '' }}">
                                <div class="rounded-lg border border-indigo-100 bg-indigo-50/40 p-4 space-y-4">
                                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 items-end">
                                        <div>
                                            <label class="admin-field-label">حالت نمایش گزینه‌ها</label>
                                            <select name="custom_fields[{{ $index }}][display_type]" class="admin-select w-full">
                                                <option value="buttons" @selected(($field['display_type'] ?? 'buttons') === 'buttons')>دکمه‌ای</option>
                                                <option value="dropdown" @selected(($field['display_type'] ?? '') === 'dropdown')>کشویی (دراپ‌داون)</option>
                                                <option value="swatches" @selected(($field['display_type'] ?? '') === 'swatches')>سواتچ (مربع‌های رنگی)</option>
                                            </select>
                                        </div>
                                        <p class="sm:col-span-2 text-xs text-zinc-500 leading-5 pb-1">
                                            موجودی و قیمت هر گزینه اختیاری است؛ خالی = از محصول استفاده می‌شود.
                                        </p>
                                    </div>

                                    <div class="cf-option-rows space-y-2" data-cf-index="{{ $index }}">
                                        @foreach(($field['option_rows'] ?? []) as $optIndex => $opt)
                                            @include('admin.products._custom-field-option-row', [
                                                'cfIndex' => $index,
                                                'optIndex' => $optIndex,
                                                'opt' => $opt,
                                                'galleryImages' => $galleryImages,
                                            ])
                                        @endforeach
                                    </div>

                                    <button type="button" class="cf-add-option inline-flex items-center gap-1.5 text-sm font-medium text-indigo-600 hover:text-indigo-800 transition-colors">
                                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                                        افزودن گزینه
                                    </button>
                                </div>
                            </div>
                            {{-- ═══ پایان بخش گزینه‌ها ═══ --}}
                        </div>
                    </div>
                @empty
                    <div class="text-center py-6 text-zinc-400 text-sm" id="no-custom-fields">
                        هنوز فیلد سفارشی تعریف نشده است.
                    </div>
                @endforelse
            </div>

            <button type="button" id="add-custom-field-btn" class="mt-4 inline-flex items-center gap-2 text-sm font-medium text-emerald-700 hover:text-emerald-800 transition-colors">
                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                افزودن فیلد سفارشی
            </button>

            @error('custom_fields')<p class="admin-field-error mt-2">{{ $message }}</p>@enderror
            @error('custom_fields.*.label')<p class="admin-field-error mt-1">عنوان فیلدها نمی‌تواند خالی باشد.</p>@enderror
        </div>
    </x-admin.form-section>
    {{-- ═══ پایان فیلدهای سفارشی ═══ --}}

    {{-- قالب ردیف گزینه (برای JS — با placeholder جایگزین می‌شود) --}}
    <template id="cf-option-row-template">
        @include('admin.products._custom-field-option-row', [
            'cfIndex' => '__CF__',
            'optIndex' => '__OPT__',
            'opt' => [],
            'galleryImages' => $galleryImages,
        ])
    </template>

    <section class="admin-form-section">
        <h3 class="admin-form-section-title">تنظیمات نمایش</h3>
        <div class="flex flex-wrap gap-6">
            <label class="flex items-center gap-2.5 cursor-pointer">
                <input type="checkbox" name="is_active" value="1" id="is_active" class="admin-checkbox" @checked(old('is_active', $product?->is_active ?? true))>
                <span class="text-sm font-medium text-zinc-700">فعال — نمایش در فروشگاه</span>
            </label>
            <label class="flex items-center gap-2.5 cursor-pointer">
                <input type="checkbox" name="is_featured" value="1" id="is_featured" class="admin-checkbox" @checked(old('is_featured', $product?->is_featured ?? false))>
                <span class="text-sm font-medium text-zinc-700">ویژه — نمایش در بخش محصولات ویژه</span>
            </label>
        </div>
    </section>
</div>

@push('scripts')
<script>
    
(function() {
    function faToEnDigits(s) {
        return String(s)
            .replace(/[۰-۹]/g, d => '۰۱۲۳۴۵۶۷۸۹'.indexOf(d))
            .replace(/[٠-٩]/g, d => '٠١٢٣٤٥٦٧٨٩'.indexOf(d));
    }

    function faWords(n) {
        if (n === 0) return 'صفر';
        const y = ['','یک','دو','سه','چهار','پنج','شش','هفت','هشت','نه','ده','یازده','دوازده','سیزده','چهارده','پانزده','شانزده','هفده','هجده','نوزده'];
        const d = ['','','بیست','سی','چهل','پنجاه','شصت','هفتاد','هشتاد','نود'];
        const s = ['','صد','دویست','سیصد','چهارصد','پانصد','ششصد','هفتصد','هشتصد','نهصد'];
        function three(x) {
            let w = [];
            const h = Math.floor(x / 100), r = x % 100;
            if (h) w.push(s[h]);
            if (r) {
                if (r < 20) w.push(y[r]);
                else { const t = Math.floor(r / 10), o = r % 10; w.push(d[t] + (o ? ' و ' + y[o] : '')); }
            }
            return w.join(' و ');
        }
        const scales = [[1e9, 'میلیارد'], [1e6, 'میلیون'], [1e3, 'هزار']];
        let parts = [];
        for (const [v, name] of scales) {
            if (n >= v) { parts.push(three(Math.floor(n / v)) + ' ' + name); n %= v; }
        }
        if (n) parts.push(three(n));
        return parts.join(' و ');
    }

    document.addEventListener('input', function (e) {
        const t = e.target;
        if (!t.matches || !t.matches('input[name="price"], input[name="compare_price"], input[name*="[price]"]')) return;
        let hint = t.parentElement.querySelector('.price-live-hint');
        if (!hint) {
            hint = document.createElement('p');
            hint.className = 'admin-field-hint price-live-hint';
            hint.style.cssText = 'font-weight:700;color:#059669;min-height:16px;margin-top:3px';
            t.parentElement.appendChild(hint);
        }
        const raw = faToEnDigits(t.value).replace(/[^\d]/g, '');
        if (!raw) { hint.textContent = ''; return; }
        const n = parseInt(raw, 10);
        const formatted = Number(n).toLocaleString('fa-IR') + ' تومان';
        hint.textContent = n >= 1000 ? formatted + ' (' + faWords(n) + ' تومان)' : formatted;
    });
    // ─── Variants Logic ─────────────────────────────
    const sizesInput = document.querySelector('textarea[name="sizes"]');
    const colorsInput = document.querySelector('textarea[name="colors"]');
    const variantsCard = document.getElementById('variants-card');
    const matrixContainer = document.getElementById('variants-matrix');
    const stockHint = document.getElementById('stock-hint');

    const existingVariants = @json(
        ($product ?? null)
            ? $product->variants->keyBy(fn($v) => ($v->size ?? '_') . '|' . ($v->color ?? '_'))
            : []
    );

    function parseLines(input) {
        if (!input || !input.value) return [];
        return input.value.split(/[\r\n,،]+/).map(s => s.trim()).filter(s => s);
    }

    function buildMatrix() {
        const sizes = parseLines(sizesInput);
        const colors = parseLines(colorsInput);

        if (sizes.length === 0 && colors.length === 0) {
            variantsCard.style.display = 'none';
            matrixContainer.innerHTML = '';
            if (stockHint) stockHint.style.display = 'none';
            return;
        }

        variantsCard.style.display = 'block';
        if (stockHint) stockHint.style.display = 'block';

        let html = '<table class="min-w-full text-sm"><thead><tr class="border-b border-zinc-200">';
        html += '<th class="py-2 px-3 text-right font-medium text-zinc-600">سایز</th>';
        html += '<th class="py-2 px-3 text-right font-medium text-zinc-600">رنگ</th>';
        html += '<th class="py-2 px-3 text-right font-medium text-zinc-600">موجودی</th>';
        html += '</tr></thead><tbody class="divide-y divide-zinc-100">';

        const combinations = [];
        if (sizes.length > 0 && colors.length > 0) {
            sizes.forEach(size => colors.forEach(color => combinations.push({size, color})));
        } else if (sizes.length > 0) {
            sizes.forEach(size => combinations.push({size, color: null}));
        } else if (colors.length > 0) {
            colors.forEach(color => combinations.push({size: null, color}));
        }

        combinations.forEach(({size, color}) => {
            const key = (size ?? '_') + '|' + (color ?? '_');
            const existing = existingVariants[key] ?? null;
            const stock = existing ? existing.stock : 0;

            html += `<tr>
                <td class="py-2 px-3 text-zinc-700">${size ?? '-'}</td>
                <td class="py-2 px-3 text-zinc-700">${color ?? '-'}</td>
                <td class="py-2 px-3">
                    <input type="number" name="variant_stock[${key}]" value="${stock}" min="0"
                        class="admin-input w-28 text-left" dir="ltr">
                    <input type="hidden" name="variant_size[${key}]" value="${size ?? ''}">
                    <input type="hidden" name="variant_color[${key}]" value="${color ?? ''}">
                </td>
            </tr>`;
        });

        html += '</tbody></table>';
        matrixContainer.innerHTML = html;
    }

    if (sizesInput && colorsInput) {
        sizesInput.addEventListener('input', buildMatrix);
        colorsInput.addEventListener('input', buildMatrix);
        buildMatrix();
    }

    // ─── Attributes Logic ───────────────────────────
    const attrContainer = document.getElementById('attributes-container');
    const addAttrBtn = document.getElementById('add-attribute-btn');
    const allAttributes = @json($attributes->map(fn($a) => ['id' => $a->id, 'name' => $a->name]));

    function getNextAttrIndex() {
        const rows = attrContainer.querySelectorAll('.attribute-row');
        let max = -1;
        rows.forEach(row => {
            const idx = parseInt(row.dataset.index);
            if (idx > max) max = idx;
        });
        return max + 1;
    }

    function createAttributeRow(index, selectedId = '', value = '') {
        const div = document.createElement('div');
        div.className = 'attribute-row flex gap-3 items-start';
        div.dataset.index = index;

        let optionsHtml = '<option value="">انتخاب ویژگی...</option>';
        allAttributes.forEach(attr => {
            const selected = attr.id == selectedId ? 'selected' : '';
            optionsHtml += `<option value="${attr.id}" ${selected}>${attr.name}</option>`;
        });

        div.innerHTML = `
            <select name="attributes[${index}][attribute_id]" class="admin-select flex-1 min-w-0">
                ${optionsHtml}
            </select>
            <input type="text" name="attributes[${index}][value]" value="${value}" 
                class="admin-input flex-1 min-w-0" placeholder="مقدار (مثلاً: ۸ گیگابایت)">
            <button type="button" class="text-rose-500 hover:text-rose-700 p-2 shrink-0 transition-colors remove-attr-btn" title="حذف">
                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                </svg>
            </button>
        `;

        div.querySelector('.remove-attr-btn').addEventListener('click', function() {
            div.remove();
        });

        return div;
    }

    if (addAttrBtn && attrContainer) {
        addAttrBtn.addEventListener('click', function() {
            const idx = getNextAttrIndex();
            attrContainer.appendChild(createAttributeRow(idx));
        });

        // Bind remove buttons for existing rows
        attrContainer.querySelectorAll('.remove-attr-btn').forEach(btn => {
            btn.addEventListener('click', function() {
                btn.closest('.attribute-row').remove();
            });
        });
    }

    // ─── Custom Fields Logic ──────────────────────────
    const cfContainer = document.getElementById('custom-fields-container');
    const addCfBtn = document.getElementById('add-custom-field-btn');
    const cfOptionTemplate = document.getElementById('cf-option-row-template');

    function getNextCfIndex() {
        const rows = cfContainer.querySelectorAll('.custom-field-row');
        let max = -1;
        rows.forEach(row => {
            const idx = parseInt(row.dataset.index);
            if (!isNaN(idx) && idx > max) max = idx;
        });
        return max + 1;
    }

    function nextOptionIndex(rowsContainer) {
        return rowsContainer.querySelectorAll('.cf-option-row').length;
    }

    function buildOptionRowHtml(cfIndex, optIndex) {
        return cfOptionTemplate.innerHTML
            .replaceAll('__CF__', cfIndex)
            .replaceAll('__OPT__', optIndex);
    }

    function bindCfTypeToggle(row) {
        const select = row.querySelector('.cf-type');
        select.addEventListener('change', function() {
            const optionsBox = row.querySelector('.cf-options');
            if (this.value === 'select') {
                optionsBox.classList.remove('hidden');
            } else {
                optionsBox.classList.add('hidden');
            }
        });
    }

    function bindCfRemove(row) {
        row.querySelector('.remove-cf-btn').addEventListener('click', function() {
            row.remove();
            if (cfContainer.querySelectorAll('.custom-field-row').length === 0) {
                cfContainer.innerHTML = '<div class="text-center py-6 text-zinc-400 text-sm" id="no-custom-fields">هنوز فیلد سفارشی تعریف نشده است.</div>';
            }
        });
    }

    function createCustomFieldRow(index) {
        const div = document.createElement('div');
        div.className = 'custom-field-row rounded-lg border border-zinc-200 bg-white p-4';
        div.dataset.index = index;

        div.innerHTML = `
            <div class="grid grid-cols-1 md:grid-cols-12 gap-3">
                <div class="md:col-span-4">
                    <label class="admin-field-label">عنوان فیلد <span class="text-rose-500">*</span></label>
                    <input type="text" name="custom_fields[${index}][label]" class="admin-input w-full" placeholder="مثال: جنس پارچه" required>
                </div>
                <div class="md:col-span-3">
                    <label class="admin-field-label">نوع فیلد <span class="text-rose-500">*</span></label>
                    <select name="custom_fields[${index}][type]" class="admin-select w-full cf-type" required>
                        <option value="text">متن تک‌خطی</option>
                        <option value="email">ایمیل</option>
                        <option value="password">رمز عبور</option>
                        <option value="select">انتخاب از گزینه‌ها</option>
                    </select>
                </div>
                <div class="md:col-span-2">
                    <label class="admin-field-label">ترتیب</label>
                    <input type="number" name="custom_fields[${index}][sort_order]" class="admin-input w-full" value="${index}" min="0">
                </div>
                <div class="md:col-span-3 flex items-end gap-3">
                    <label class="flex items-center gap-2 cursor-pointer mb-2">
                        <input type="checkbox" name="custom_fields[${index}][is_required]" value="1" class="admin-checkbox">
                        <span class="text-sm text-zinc-700">اجباری</span>
                    </label>
                    <button type="button" class="text-rose-500 hover:text-rose-700 p-2 transition-colors remove-cf-btn" title="حذف فیلد">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                    </button>
                </div>
                <div class="md:col-span-12 cf-options hidden">
                    <div class="rounded-lg border border-indigo-100 bg-indigo-50/40 p-4 space-y-4">
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 items-end">
                            <div>
                                <label class="admin-field-label">حالت نمایش گزینه‌ها</label>
                                <select name="custom_fields[${index}][display_type]" class="admin-select w-full">
                                    <option value="buttons" selected>دکمه‌ای</option>
                                    <option value="dropdown">کشویی (دراپ‌داون)</option>
                                    <option value="swatches">سواتچ (مربع‌های رنگی)</option>
                                </select>
                            </div>
                            <p class="sm:col-span-2 text-xs text-zinc-500 leading-5 pb-1">موجودی و قیمت هر گزینه اختیاری است؛ خالی = از محصول.</p>
                        </div>
                        <div class="cf-option-rows space-y-2" data-cf-index="${index}"></div>
                        <button type="button" class="cf-add-option inline-flex items-center gap-1.5 text-sm font-medium text-indigo-600 hover:text-indigo-800 transition-colors">
                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                            افزودن گزینه
                        </button>
                    </div>
                </div>
            </div>
        `;

        bindCfTypeToggle(div);
        bindCfRemove(div);

        return div;
    }

    if (addCfBtn && cfContainer) {
        addCfBtn.addEventListener('click', function() {
            const emptyMsg = document.getElementById('no-custom-fields');
            if (emptyMsg) emptyMsg.remove();

            const idx = getNextCfIndex();
            cfContainer.appendChild(createCustomFieldRow(idx));
        });

        // Bind existing rows
        cfContainer.querySelectorAll('.custom-field-row').forEach(row => {
            bindCfTypeToggle(row);
            bindCfRemove(row);
        });

        // ── مدیریت ردیف‌های گزینه (delegation روی کل کانتینر) ──
        cfContainer.addEventListener('click', function(e) {
            const addBtn = e.target.closest('.cf-add-option');
            if (addBtn) {
                const box = addBtn.closest('.cf-options').querySelector('.cf-option-rows');
                const cfIdx = box.dataset.cfIndex;
                box.insertAdjacentHTML('beforeend', buildOptionRowHtml(cfIdx, nextOptionIndex(box)));
                return;
            }

            const rmBtn = e.target.closest('.cf-remove-option');
            if (rmBtn) {
                rmBtn.closest('.cf-option-row').remove();
            }
        });

        // انتخاب تصویر از گالری → مقدار hidden
        cfContainer.addEventListener('change', function(e) {
            const sel = e.target.closest('.cf-gallery-select');
            if (sel) {
                const hidden = document.getElementById(sel.dataset.target);
                if (hidden) hidden.value = sel.value;
            }
        });
    }
})();
</script>
@endpush
@push('styles')
<style>
    .rte-wrap {
        border: 1px solid #d4d4d8;
        border-radius: 0.625rem;
        background: #fff;
        overflow: hidden;
        transition: border-color 0.2s ease, box-shadow 0.2s ease;
    }
    .rte-wrap:focus-within {
        border-color: #a1a1aa;
        box-shadow: 0 0 0 3px rgba(161, 161, 170, 0.15);
    }
    .rte-toolbar {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.125rem;
        padding: 0.375rem;
        border-bottom: 1px solid #f4f4f5;
        background: #fafafa;
    }
    .rte-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-width: 2rem;
        height: 2rem;
        padding: 0 0.375rem;
        border-radius: 0.5rem;
        color: #52525b;
        font-size: 0.75rem;
        font-weight: 700;
        transition: background 0.15s ease, color 0.15s ease;
    }
    .rte-btn:hover { background: #f4f4f5; color: #18181b; }
    .rte-btn.is-active { background: #e0e7ff; color: #4338ca; }
    .rte-btn svg { width: 1rem; height: 1rem; }
    .rte-btn-wide { padding: 0 0.5rem; font-size: 0.6875rem; font-weight: 800; }
    .rte-glyph { font-size: 0.8125rem; line-height: 1; }
    .rte-sep {
        width: 1px;
        align-self: stretch;
        margin: 0.25rem;
        background: #e4e4e7;
    }
    .rte-area {
        min-height: 10rem;
        max-height: 24rem;
        overflow-y: auto;
        padding: 0.75rem 1rem;
        font-size: 0.875rem;
        line-height: 1.9;
        color: #27272a;
        outline: none;
        word-break: break-word;
    }
    .rte-area:empty::before {
        content: attr(data-placeholder);
        color: #a1a1aa;
        pointer-events: none;
    }
    .rte-area p { margin: 0 0 0.5rem; }
    .rte-area h2 { font-size: 1.125rem; font-weight: 800; color: #18181b; margin: 0.75rem 0 0.375rem; }
    .rte-area h3 { font-size: 1rem; font-weight: 800; color: #18181b; margin: 0.75rem 0 0.375rem; }
    .rte-area ul { list-style: disc; padding-right: 1.5rem; margin: 0.5rem 0; }
    .rte-area ol { list-style: decimal; padding-right: 1.5rem; margin: 0.5rem 0; }
    .rte-area a { color: #0f766e; text-decoration: underline; text-underline-offset: 3px; }
    .rte-area blockquote {
        margin: 0.5rem 0;
        padding: 0.5rem 1rem;
        border-right: 3px solid #0f766e;
        background: #f4f4f5;
        border-radius: 0.5rem;
    }
</style>
@endpush

@push('scripts')
<script>
(function () {
    const area = document.getElementById('rich-editor-area');
    const textarea = document.getElementById('description');
    const toolbar = document.getElementById('rich-editor-toolbar');
    if (!area || !textarea || !toolbar) return;

    try { document.execCommand('defaultParagraphSeparator', false, 'p'); } catch (e) {}

    // مقدار اولیه از تکست‌اریا (old() یا مقدار ذخیره‌شده) — بعد تکست‌اریا پنهان می‌شود
    area.innerHTML = textarea.value || '';
    textarea.classList.add('hidden');

    const sync = () => { textarea.value = area.innerHTML; };
    area.addEventListener('input', sync);

    // همگام‌سازی نهایی هنگام ثبت فرم (در هر حالت)
    const form = textarea.closest('form');
    if (form) form.addEventListener('submit', sync);

    function refreshStates() {
        toolbar.querySelectorAll('[data-rte-cmd]').forEach(function (btn) {
            const cmd = btn.dataset.rteCmd;
            let active = false;
            try {
                if (['bold', 'italic', 'underline', 'strikeThrough', 'insertUnorderedList', 'insertOrderedList'].includes(cmd)) {
                    active = document.queryCommandState(cmd);
                }
            } catch (err) { active = false; }
            btn.classList.toggle('is-active', active);
        });
    }

    function exec(cmd, value = null) {
        area.focus();
        document.execCommand(cmd, false, value);
        sync();
        refreshStates();
    }

    function createLink() {
        area.focus();
        const selection = window.getSelection();

        let url = prompt('آدرس لینک (مثلاً https://example.com):', 'https://');
        if (url === null) return;
        url = url.trim();
        if (url === '' || url === 'https://') return;
        if (!/^(https?:\/\/|mailto:|tel:|\/|#|\.\/|\.\.\/)/i.test(url)) {
            url = 'https://' + url;
        }

        const selectionInArea = selection && selection.rangeCount && area.contains(selection.anchorNode);

        if (selectionInArea && !selection.isCollapsed) {
            document.execCommand('createLink', false, url);
        } else {
            const text = prompt('متن لینک:', '');
            if (!text) return;
            const anchor = document.createElement('a');
            anchor.href = url;
            anchor.textContent = text;
            if (selectionInArea) {
                const range = selection.getRangeAt(0);
                range.deleteContents();
                range.insertNode(anchor);
            } else {
                area.appendChild(anchor);
            }
        }

        sync();
    }

    toolbar.addEventListener('click', function (e) {
        const btn = e.target.closest('[data-rte-cmd]');
        if (!btn) return;
        e.preventDefault();

        const cmd = btn.dataset.rteCmd;

        if (cmd === 'createLink') { createLink(); refreshStates(); return; }
        if (cmd === 'h2' || cmd === 'h3' || cmd === 'p') { exec('formatBlock', '<' + cmd + '>'); return; }

        exec(cmd);
    });

    // حفظ فوکوس/سلکشن ادیتور هنگام کلیک روی دکمه‌ها
    toolbar.addEventListener('mousedown', function (e) {
        if (e.target.closest('[data-rte-cmd]')) e.preventDefault();
    });

    document.addEventListener('selectionchange', function () {
        const sel = window.getSelection();
        if (sel && sel.anchorNode && area.contains(sel.anchorNode)) refreshStates();
    });
})();
</script>
@endpush