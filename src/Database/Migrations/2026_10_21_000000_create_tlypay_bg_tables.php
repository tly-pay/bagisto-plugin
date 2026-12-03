<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Installation settings, Channel connections, Payment associations and the Webhook inbox.
 *
 * Times are Unix seconds. `live_cart` repeats `cart_id` while an intent is not failed, so the unique
 * (channel_code, live_cart) index keeps one live intent per cart on every supported database.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tlypay_bg_settings', function (Blueprint $table) {
            $table->string('name', 96)->primary();
            $table->text('value');
        });

        Schema::create('tlypay_bg_connections', function (Blueprint $table) {
            $table->increments('id');
            $table->string('channel_code', 64)->unique();
            $table->unsignedInteger('revision')->default(0);
            $table->string('api_origin')->default('');
            $table->text('credentials')->nullable();
            $table->string('endpoint_ref', 32)->default('');
            $table->text('webhook_url')->nullable();
            $table->string('store_ref', 32)->default('');
            $table->string('display_name')->default('');
            $table->string('currency', 3)->default('');
            $table->unsignedTinyInteger('decimals')->default(0);
            $table->string('store_status', 32)->default('');
            $table->boolean('payments_ready')->default(false);
            $table->text('payment_assets')->nullable();
            $table->boolean('ready')->default(false);
            $table->string('last_err', 64)->default('');
            $table->unsignedBigInteger('validated_at')->default(0);
            $table->unsignedBigInteger('next_check_at')->default(0);
        });

        Schema::create('tlypay_bg_payments', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('channel_code', 64);
            $table->string('cart_id', 128);
            $table->string('live_cart', 128)->nullable();
            $table->string('order_ref');
            $table->string('currency', 3);
            $table->string('amount_raw', 80);
            $table->unsignedTinyInteger('source_decimals');
            $table->string('idempotency_key')->unique();
            $table->string('request_hash', 64);
            $table->string('store_id', 32);
            $table->text('request_json');
            $table->string('state', 16);
            $table->string('err', 64)->nullable();
            $table->string('payment_id', 32)->nullable()->unique();
            $table->text('hosted_url')->nullable();
            $table->string('status', 32)->nullable();
            $table->unsignedInteger('status_version')->default(0);
            $table->unsignedInteger('applied_version')->default(0);
            $table->unsignedBigInteger('order_id')->nullable()->index();
            $table->string('order_increment_id', 64)->nullable();
            $table->unsignedBigInteger('created_at');
            $table->unsignedBigInteger('attempted_at')->nullable();
            $table->unsignedBigInteger('updated_at');
            $table->unique(['channel_code', 'live_cart']);
            $table->index(['channel_code', 'state', 'created_at']);
        });

        Schema::create('tlypay_bg_webhook_events', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('event_id', 32)->unique();
            $table->unsignedBigInteger('payment_row_id')->index();
            $table->string('payment_id', 32);
            $table->string('signed_status', 32);
            $table->unsignedInteger('signed_version');
            $table->string('body_sha256', 64);
            $table->string('state', 16);
            $table->string('outcome', 32)->nullable();
            $table->string('err', 64)->nullable();
            $table->unsignedInteger('attempts')->default(0);
            $table->unsignedBigInteger('next_attempt_at')->default(0);
            $table->unsignedBigInteger('created_at');
            $table->unsignedBigInteger('updated_at');
            $table->index(['state', 'next_attempt_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tlypay_bg_webhook_events');
        Schema::dropIfExists('tlypay_bg_payments');
        Schema::dropIfExists('tlypay_bg_connections');
        Schema::dropIfExists('tlypay_bg_settings');
    }
};
