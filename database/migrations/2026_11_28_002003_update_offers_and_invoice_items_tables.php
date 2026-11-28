<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ---- offers: الاسم العربي + عداد الاستخدام ----
        Schema::table('offers', function (Blueprint $table) {
            if (!Schema::hasColumn('offers', 'name_ar')) {
                $table->string('name_ar')->nullable()->after('name');
            }
            if (!Schema::hasColumn('offers', 'current_uses')) {
                // min_usage = الحد الأقصى للاستخدام، current_uses = المستخدم فعلياً
                $table->unsignedInteger('current_uses')->default(0)->after('min_usage');
            }
        });

        // ---- جدول الربط (لو مش موجود) ----
        if (!Schema::hasTable('offer_product')) {
            Schema::create('offer_product', function (Blueprint $table) {
                $table->id();
                $table->foreignId('offer_id')->constrained('offers')->cascadeOnDelete();
                $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
                $table->unique(['offer_id', 'product_id']);
            });
        }

        // ---- invoice_items: نخزن العرض والخصم اللي اتطبق وقت البيع ----
        if (Schema::hasTable('invoice_items')) {
            Schema::table('invoice_items', function (Blueprint $table) {
                if (!Schema::hasColumn('invoice_items', 'offer_id')) {
                    $table->unsignedBigInteger('offer_id')->nullable();
                }
                if (!Schema::hasColumn('invoice_items', 'discount_amount')) {
                    $table->decimal('discount_amount', 12, 2)->default(0);
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('invoice_items')) {
            Schema::table('invoice_items', function (Blueprint $table) {
                foreach (['offer_id', 'discount_amount'] as $col) {
                    if (Schema::hasColumn('invoice_items', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        Schema::table('offers', function (Blueprint $table) {
            if (Schema::hasColumn('offers', 'current_uses')) {
                $table->dropColumn('current_uses');
            }
        });
    }
};