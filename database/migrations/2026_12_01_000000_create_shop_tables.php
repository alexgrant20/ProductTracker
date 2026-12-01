<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('category', 50)->nullable()->index();
            $table->timestamps();
        });

        Schema::create('product_variants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('name')->nullable();
            $table->unsignedInteger('cost_price')->default(0);
            $table->unsignedInteger('price');
            $table->unsignedInteger('stock')->default(0);
            $table->timestamps();
        });

        Schema::create('option_groups', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('option_group_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->unsignedInteger('extra_price')->default(0);
            $table->boolean('is_default')->default(false);
        });

        Schema::create('option_group_product', function (Blueprint $table) {
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('option_group_id')->constrained()->cascadeOnDelete();
            $table->primary(['product_id', 'option_group_id']);
        });

        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('name')->index();
            $table->string('phone')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('sales', function (Blueprint $table) {
            $table->id();
            $table->dateTime('sold_at')->index();
            $table->foreignId('customer_id')->nullable()->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('deposit')->default(0);
            $table->string('deposit_method', 10)->nullable();
            $table->string('payment_method', 10)->nullable();
            $table->dateTime('settled_at')->nullable()->index();
            $table->string('note')->nullable();
            $table->unsignedBigInteger('total');
            $table->timestamps();
        });

        Schema::create('sale_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->constrained()->cascadeOnDelete();
            // nullable so a product can be deleted without losing sales history (name/prices are snapshotted)
            $table->foreignId('product_variant_id')->nullable()->constrained()->nullOnDelete();
            $table->string('product_name');
            $table->string('options')->nullable();
            $table->unsignedBigInteger('price');
            $table->unsignedInteger('cost_price');
            $table->unsignedInteger('qty');
            $table->unsignedBigInteger('subtotal');
            $table->bigInteger('profit');
        });

        Schema::create('pre_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->date('pickup_date');
            $table->time('pickup_time')->nullable();
            $table->string('note')->nullable();
            $table->unsignedBigInteger('total');
            $table->unsignedBigInteger('deposit')->default(0);
            $table->string('deposit_method', 10)->nullable();
            $table->dateTime('deposit_paid_at')->nullable();
            $table->string('status');
            $table->dateTime('cancelled_at')->nullable();
            $table->foreignId('sale_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'pickup_date']);
        });

        Schema::create('pre_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pre_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained()->nullOnDelete();
            $table->string('product_name');
            $table->string('options')->nullable();
            $table->unsignedInteger('price');
            $table->unsignedInteger('qty');
            $table->unsignedBigInteger('subtotal');
            $table->json('option_ids');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pre_order_items');
        Schema::dropIfExists('pre_orders');
        Schema::dropIfExists('sale_items');
        Schema::dropIfExists('sales');
        Schema::dropIfExists('customers');
        Schema::dropIfExists('option_group_product');
        Schema::dropIfExists('options');
        Schema::dropIfExists('option_groups');
        Schema::dropIfExists('product_variants');
        Schema::dropIfExists('products');
    }
};
