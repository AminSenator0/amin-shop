<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shipping_methods', function (Blueprint $table) {
            // fixed = هزینه ثابت (روند فعلی) | tiers = پلکانی بر اساس تعداد اقلام
            $table->string('pricing_type', 20)->default('fixed')->after('cost');
            // نگاشت بازه => قیمت (تومان) — مثال: {"1":200,"2":250,"3-5":300,"6-10":400,"11-15":500,"16+":600}
            $table->json('tier_prices')->nullable()->after('pricing_type');
        });
    }

    public function down(): void
    {
        Schema::table('shipping_methods', function (Blueprint $table) {
            $table->dropColumn(['pricing_type', 'tier_prices']);
        });
    }
};