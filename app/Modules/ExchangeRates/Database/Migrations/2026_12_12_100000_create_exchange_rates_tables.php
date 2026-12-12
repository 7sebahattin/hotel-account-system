<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exchange_currency_definitions', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 10)->unique();
            $table->string('name', 100);
            $table->string('symbol', 10)->default('');
            $table->unsignedInteger('unit')->default(1);
            $table->unsignedTinyInteger('decimal_places')->default(4);
            $table->boolean('tcmb_enabled')->default(true);
            $table->boolean('is_active')->default(true);
            $table->string('default_rate_type', 20)->default('forex_selling');
            $table->integer('sort_order')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['is_active', 'sort_order', 'code'], 'idx_ecd_active_sort');
        });

        Schema::create('exchange_rates', function (Blueprint $table): void {
            $table->id();
            $table->date('rate_date');
            $table->string('currency_code', 10);
            $table->unsignedInteger('unit')->default(1);
            $table->decimal('forex_buying', 18, 6)->nullable();
            $table->decimal('forex_selling', 18, 6)->nullable();
            $table->decimal('banknote_buying', 18, 6)->nullable();
            $table->decimal('banknote_selling', 18, 6)->nullable();
            $table->decimal('cross_rate_usd', 18, 6)->nullable();
            $table->decimal('cross_rate_other', 18, 6)->nullable();
            $table->string('bulletin_no', 30)->nullable();
            $table->string('source', 20)->default('tcmb');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['rate_date', 'currency_code'], 'uq_exchange_rates_date_code');
            $table->index(['currency_code', 'rate_date'], 'idx_exchange_rates_code_date');
            $table->index('rate_date', 'idx_exchange_rates_date');
        });

        // Başlangıç para birimi tanımları (yalnız tablo boşken)
        if (DB::table('exchange_currency_definitions')->count() === 0) {
            $now = now();
            DB::table('exchange_currency_definitions')->insert([
                [
                    'code' => 'TRY',
                    'name' => 'TÜRK LİRASI',
                    'symbol' => '₺',
                    'unit' => 1,
                    'decimal_places' => 4,
                    'tcmb_enabled' => false,
                    'is_active' => true,
                    'default_rate_type' => 'forex_selling',
                    'sort_order' => 10,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'code' => 'USD',
                    'name' => 'ABD DOLARI',
                    'symbol' => '$',
                    'unit' => 1,
                    'decimal_places' => 4,
                    'tcmb_enabled' => true,
                    'is_active' => true,
                    'default_rate_type' => 'forex_selling',
                    'sort_order' => 20,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'code' => 'EUR',
                    'name' => 'EURO',
                    'symbol' => '€',
                    'unit' => 1,
                    'decimal_places' => 4,
                    'tcmb_enabled' => true,
                    'is_active' => true,
                    'default_rate_type' => 'forex_selling',
                    'sort_order' => 30,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'code' => 'GBP',
                    'name' => 'İNGİLİZ STERLİNİ',
                    'symbol' => '£',
                    'unit' => 1,
                    'decimal_places' => 4,
                    'tcmb_enabled' => true,
                    'is_active' => true,
                    'default_rate_type' => 'forex_selling',
                    'sort_order' => 40,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'code' => 'RUB',
                    'name' => 'RUS RUBLESİ',
                    'symbol' => '₽',
                    'unit' => 1,
                    'decimal_places' => 4,
                    'tcmb_enabled' => true,
                    'is_active' => true,
                    'default_rate_type' => 'forex_selling',
                    'sort_order' => 50,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'code' => 'CHF',
                    'name' => 'İSVİÇRE FRANGI',
                    'symbol' => 'CHF',
                    'unit' => 1,
                    'decimal_places' => 4,
                    'tcmb_enabled' => true,
                    'is_active' => false,
                    'default_rate_type' => 'forex_selling',
                    'sort_order' => 60,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'code' => 'AED',
                    'name' => 'BAE DİRHEMİ',
                    'symbol' => 'AED',
                    'unit' => 1,
                    'decimal_places' => 4,
                    'tcmb_enabled' => true,
                    'is_active' => false,
                    'default_rate_type' => 'forex_selling',
                    'sort_order' => 70,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'code' => 'SAR',
                    'name' => 'SUUDİ ARABİSTAN RİYALİ',
                    'symbol' => 'SAR',
                    'unit' => 1,
                    'decimal_places' => 4,
                    'tcmb_enabled' => true,
                    'is_active' => false,
                    'default_rate_type' => 'forex_selling',
                    'sort_order' => 80,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('exchange_rates');
        Schema::dropIfExists('exchange_currency_definitions');
    }
};
