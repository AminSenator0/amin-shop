<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('presale_extra_shippings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();

            // اسنپ‌شات روش ارسال — اگر روش بعداً ویرایش/حذف شد، رکورد سالم می‌ماند
            $table->foreignId('shipping_method_id')->nullable()->constrained()->nullOnDelete();
            $table->string('shipping_method_name')->nullable();

            // [{"order_item_id":12,"product_id":5,"product_name":"...","quantity":2}, ...]
            $table->json('items');
            $table->unsignedInteger('items_count')->default(0);

            $table->unsignedBigInteger('amount'); // هزینه پست به تومان
            $table->string('method', 20); // wallet | zarinpal
            $table->string('status', 20)->default('pending'); // pending | paid | failed | shipped

            $table->string('authority')->nullable()->index();
            $table->string('ref_id')->nullable();
            $table->text('failure_reason')->nullable();

            $table->timestamp('paid_at')->nullable();
            $table->timestamp('shipped_at')->nullable();
            $table->timestamps();

            $table->index(['order_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('presale_extra_shippings');
    }
};