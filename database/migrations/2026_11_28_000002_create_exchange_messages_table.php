<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exchange_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exchange_request_id')
                ->constrained('exchange_requests')
                ->cascadeOnDelete();

            // فرستنده: user (کاربر) / admin (ادمین) / bot (ربات سیستم)
            $table->string('sender_type', 10);

            // کاربر یا ادمینی که پیام را فرستاده (برای bot نال است)
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();

            // متن پیام — برای پیام‌های فقط تصویری نال است
            $table->text('body')->nullable();

            // مسیر عکس‌های پیوست: ["exchange-attachments/xxx.jpg", ...]
            $table->json('attachments')->nullable();

            // برای نشان «خوانده‌نشده» در پنل ادمین و پنل کاربر
            $table->timestamp('admin_read_at')->nullable();
            $table->timestamp('user_read_at')->nullable();

            $table->timestamps();

            $table->index(['exchange_request_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exchange_messages');
    }
};