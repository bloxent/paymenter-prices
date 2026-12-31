<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ext_bloxent_prices_fees', function (Blueprint $table): void {
            $table->id();
            // Empty: the credit of the shop. A way of paying that is deleted takes its fee along.
            $table->foreignId('gateway_id')->nullable()->constrained('extensions')->cascadeOnDelete();
            $table->string('currency', 3)->nullable();
            $table->decimal('percent', 6, 3)->default(0);
            $table->decimal('fixed', 12, 2)->default(0);
            $table->decimal('least', 12, 2)->nullable();
            $table->decimal('most', 12, 2)->nullable();
            $table->boolean('off')->default(false);
            $table->boolean('spare')->default(true);
            $table->boolean('is_on')->default(true);
            $table->timestamps();
        });
        // Which line of a bill is ours. Nothing of ours stands in the tables of Paymenter, so bills stay readable without this extension.
        Schema::create('ext_bloxent_prices_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('invoice_id')->unique()->constrained('invoices')->cascadeOnDelete();
            $table->unsignedBigInteger('item_id')->index();
            $table->unsignedBigInteger('gateway_id')->nullable();
            $table->decimal('amount', 12, 2);
            $table->timestamps();
        });
        Schema::create('ext_bloxent_prices_changes', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 160);
            $table->json('rule');
            $table->unsignedInteger('count')->default(0);
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('undone_at')->nullable();
            $table->unsignedInteger('kept')->default(0);
            $table->timestamps();
        });
        Schema::create('ext_bloxent_prices_rows', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('change_id')->constrained('ext_bloxent_prices_changes')->cascadeOnDelete();
            $table->string('kind', 8);
            $table->unsignedBigInteger('of');
            $table->string('label', 255);
            $table->string('currency', 3);
            $table->decimal('old', 12, 2);
            $table->decimal('new', 12, 2);
            $table->decimal('old_setup', 12, 2)->nullable();
            $table->decimal('new_setup', 12, 2)->nullable();
        });
    }

    public function down(): void
    {
        foreach (['rows', 'changes', 'lines', 'fees'] as $one) {
            Schema::dropIfExists("ext_bloxent_prices_$one");
        }
    }
};
