<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $codeTable = 'loyalty_customer_referral_codes';
        $foreignKeyNames = array_column(Schema::getForeignKeys($codeTable), 'name');

        if (in_array('loyalty_customer_referral_codes_customer_id_foreign', $foreignKeyNames, true)) {
            Schema::table($codeTable, function (Blueprint $table) {
                $table->dropForeign('loyalty_customer_referral_codes_customer_id_foreign');
            });
        }

        if (Schema::hasIndex($codeTable, 'loyalty_customer_referral_codes_customer_id_unique')) {
            Schema::table($codeTable, function (Blueprint $table) {
                $table->dropUnique('loyalty_customer_referral_codes_customer_id_unique');
            });
        }

        if (!Schema::hasIndex($codeTable, 'loyalty_customer_referral_codes_customer_id_index')) {
            Schema::table($codeTable, function (Blueprint $table) {
                $table->index('customer_id', 'loyalty_customer_referral_codes_customer_id_index');
            });
        }

        $foreignKeyNames = array_column(Schema::getForeignKeys($codeTable), 'name');
        if (!in_array('loyalty_customer_referral_codes_customer_id_foreign', $foreignKeyNames, true)) {
            Schema::table($codeTable, function (Blueprint $table) {
                $table->foreign('customer_id')
                    ->references('id')
                    ->on('loyalty_customers')
                    ->cascadeOnDelete();
            });
        }

        Schema::create('loyalty_customer_referral_code_usage_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('referral_code_id');
            $table->unsignedBigInteger('referrer_customer_id');
            $table->unsignedBigInteger('referred_customer_id');
            $table->timestamp('used_at');
            $table->timestamps();
            $table->unique('referral_code_id', 'lrcul_code_unique');
            $table->unique('referred_customer_id', 'lrcul_referred_unique');
            $table->index(['referrer_customer_id', 'used_at'], 'loyalty_referral_log_owner_used_idx');
            $table->foreign('referral_code_id', 'lrcul_code_fk')
                ->references('id')
                ->on('loyalty_customer_referral_codes')
                ->restrictOnDelete();
            $table->foreign('referrer_customer_id', 'lrcul_referrer_fk')
                ->references('id')
                ->on('loyalty_customers')
                ->restrictOnDelete();
            $table->foreign('referred_customer_id', 'lrcul_referred_fk')
                ->references('id')
                ->on('loyalty_customers')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        $hasMultipleCodesPerCustomer = DB::table('loyalty_customer_referral_codes')
            ->select('customer_id')
            ->groupBy('customer_id')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if ($hasMultipleCodesPerCustomer) {
            throw new RuntimeException(
                'Cannot restore one-code-per-customer constraint while customers have multiple referral codes.'
            );
        }

        Schema::dropIfExists('loyalty_customer_referral_code_usage_logs');

        Schema::table('loyalty_customer_referral_codes', function (Blueprint $table) {
            $table->dropForeign('loyalty_customer_referral_codes_customer_id_foreign');
            $table->dropIndex('loyalty_customer_referral_codes_customer_id_index');
        });

        Schema::table('loyalty_customer_referral_codes', function (Blueprint $table) {
            $table->unique('customer_id');
            $table->foreign('customer_id')
                ->references('id')
                ->on('loyalty_customers')
                ->cascadeOnDelete();
        });
    }
};
