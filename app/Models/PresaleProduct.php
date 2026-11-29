<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PresaleProduct extends Model
{
    // ═══ وضعیت‌های چاپ کتاب ═══
    public const PRINT_STATUSES = [
        'pending_start'     => 'در انتظار شروع',
        'translating'       => 'در حال ترجمه',
        'editing'           => 'در حال ویراستاری',
        'layout'            => 'در حال صفحه‌آرایی',
        'proofreading'      => 'در حال نمونه‌خوانی و تأیید نهایی',
        'awaiting_print'    => 'در انتظار چاپ',
        'printing'          => 'در حال چاپ',
        'binding'           => 'در حال صحافی و بسته‌بندی',
        'shipping_to_store' => 'در حال ارسال به فروشگاه',
        'ready'             => 'آماده عرضه',
        'technical_issue'   => 'دارای مشکل فنی – در حال رفع مشکل',
        'production_halted' => 'توقف موقت تولید – نیازمند بررسی و پیگیری',
        'delayed'           => 'تأخیر در انتشار – در حال برنامه‌ریزی مجدد',
    ];

    // رنگ هر وضعیت برای نمایش به کاربر (هماهنگ با پالت فروشگاه)
    public const PRINT_STATUS_COLORS = [
        'pending_start'     => 'gray',
        'translating'       => 'blue',
        'editing'           => 'blue',
        'layout'            => 'indigo',
        'proofreading'      => 'indigo',
        'awaiting_print'    => 'amber',
        'printing'          => 'amber',
        'binding'           => 'amber',
        'shipping_to_store' => 'teal',
        'ready'             => 'green',
        'technical_issue'   => 'red',
        'production_halted' => 'red',
        'delayed'           => 'rose',
    ];

    protected $fillable = [
        'campaign_id', 'product_id', 'custom_fields', 'presale_price',
        'final_price', 'penalty_amount', 'is_active',
        'print_status', 'release_date',
    ];

    protected function casts(): array
    {
        return [
            'presale_price'  => 'integer',
            'final_price'    => 'integer',
            'penalty_amount' => 'integer',
            'is_active'      => 'boolean',
            'custom_fields'  => 'array',
            'release_date'   => 'date',
        ];
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(PresaleCampaign::class, 'campaign_id');
            }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function orderItems()
    {
        return $this->hasMany(OrderItem::class);
    }

    // ═══ کمک‌کننده‌های وضعیت چاپ ═══

    public function printStatusLabel(): string
    {
        return self::PRINT_STATUSES[$this->print_status] ?? self::PRINT_STATUSES['pending_start'];
    }

    public function printStatusColor(): string
    {
        return self::PRINT_STATUS_COLORS[$this->print_status] ?? 'gray';
    }

    /** آیا کتاب آماده عرضه است؟ (شرط انتخاب در پست اضافی) */
    public function isReadyForRelease(): bool
    {
        return $this->print_status === 'ready';
    }

    public function customFieldsLabel(): ?string
    {
        if (empty($this->custom_fields)) {
            return null;
        }

        $labels = [];
        foreach ($this->custom_fields as $fieldId => $data) {
            $field = \App\Models\ProductCustomField::find($fieldId);
            $option = \App\Models\ProductCustomFieldOption::find($data['option_id'] ?? null);
            if ($field && $option) {
                $labels[] = "{$field->label}: {$option->value}";
            }
        }

        return $labels !== [] ? implode(' · ', $labels) : null;
    }
}