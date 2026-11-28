<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exchange_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();

            // ماشین وضعیت تیکت تعویض (ExchangeStatus)
            $table->string('status')->default('rules_pending')->index();

            // اقلام انتخاب‌شده برای تعویض: [{order_item_id, product_name, quantity}]
            $table->json('items');

            // پاسخ‌های کاربر به سوال‌های ربات: [{question, answer}]
            $table->json('answers')->nullable();

            // آخرین دلیل رد یا یادداشت ادمین
            $table->text('admin_note')->nullable();

            // کد رهگیری مرسوله برگشتی از طرف کاربر
            $table->string('return_tracking_code')->nullable();

            $table->timestamp('rules_accepted_at')->nullable();
            $table->timestamp('submitted_for_review_at')->nullable();
            $table->timestamp('tracking_submitted_at')->nullable();
            $table->timestamp('exchanging_at')->nullable();
            $table->timestamp('auto_close_at')->nullable();
            $table->timestamp('closed_at')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exchange_requests');
    }
};