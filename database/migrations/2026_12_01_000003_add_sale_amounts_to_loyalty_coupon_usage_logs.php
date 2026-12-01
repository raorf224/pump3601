<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('loyalty_coupon_usage_logs', function (Blueprint $table) {
            $table->integer('document_id')->nullable()->after('customer_id');
            $table->decimal('original_amount', 14, 2)->nullable()->after('document_id');
            $table->decimal('discount_amount', 14, 2)->nullable()->after('original_amount');
            $table->decimal('paid_amount', 14, 2)->nullable()->after('discount_amount');
            $table->foreign('document_id', 'lcul_document_fk')
                ->references('id')
                ->on('lube_documents')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('loyalty_coupon_usage_logs', function (Blueprint $table) {
            $table->dropForeign('lcul_document_fk');
            $table->dropColumn([
                'document_id',
                'original_amount',
                'discount_amount',
                'paid_amount',
            ]);
        });
    }
};
