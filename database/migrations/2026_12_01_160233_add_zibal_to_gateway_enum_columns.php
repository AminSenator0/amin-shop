<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wallet_deposits', function (Blueprint $table) {
            $table->enum('gateway', ['zarinpal', 'zibal', 'c2c'])->change();
        });

        // فقط اگر توی grep پیداش کردی که این ستون‌ها enum هستن:
        Schema::table('presale_payments', function (Blueprint $table) {
            $table->enum('method', ['zarinpal', 'zibal', 'c2c', 'wallet'])->change();
        });

        Schema::table('presale_extra_shippings', function (Blueprint $table) {
            $table->enum('method', ['zarinpal', 'zibal', 'c2c', 'wallet'])->change();
        });

       
    }

    public function down(): void
    {
        Schema::table('wallet_deposits', function (Blueprint $table) {
            $table->enum('gateway', ['zarinpal', 'c2c'])->change();
        });

        Schema::table('presale_payments', function (Blueprint $table) {
            $table->enum('method', ['zarinpal', 'c2c', 'wallet'])->change();
        });

        Schema::table('presale_extra_shippings', function (Blueprint $table) {
            $table->enum('method', ['zarinpal', 'c2c', 'wallet'])->change();
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->enum('gateway', ['zarinpal', 'c2c', 'wallet'])->change();
        });
    }
};