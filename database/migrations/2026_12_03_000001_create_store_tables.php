<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The hosting store: orders paid online and provisioned at ResellerClub, and the RC services each customer owns. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $t) {
            $t->unsignedBigInteger('rc_customer_id')->nullable()->unique();   // ResellerClub customer
            $t->unsignedBigInteger('rc_contact_id')->nullable();              // ResellerClub contact used for domain registrations
            $t->json('profile')->nullable();                                  // address1, city, state, country, zipcode, phone_cc, phone (needed by RC)
            $t->string('source', 20)->default('staff');                       // staff (added here) or store (signed up online)
        });

        Schema::create('store_orders', function (Blueprint $t) {
            $t->id();
            $t->string('number', 30)->unique();
            $t->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete();
            $t->string('status', 20)->default('pending_payment');             // pending_payment, paid, provisioning, completed, partially_failed, failed, cancelled
            $t->string('currency', 3);
            $t->decimal('total', 14, 2)->default(0);
            $t->string('payment_reference')->nullable();
            $t->timestamp('paid_at')->nullable();
            $t->timestamp('provisioned_at')->nullable();
            $t->text('error')->nullable();
            $t->timestamps();
            $t->index(['status', 'created_at']);
        });

        Schema::create('store_services', function (Blueprint $t) {
            $t->id();
            $t->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $t->string('product', 20);                                        // domain, hosting, wordpress, email, ssl, vps
            $t->string('product_key', 60)->nullable();                        // RC product key
            $t->string('plan_id', 30)->nullable();
            $t->string('plan_name')->nullable();
            $t->string('domain');
            $t->unsignedBigInteger('rc_order_id')->nullable()->unique();
            $t->string('status', 20)->default('active');                      // active, pending, suspended, expired, deleted
            $t->date('expires_at')->nullable();
            $t->unsignedInteger('quantity')->default(1);                      // mailboxes for business email
            $t->json('details')->nullable();                                  // nameservers, control panel link, IP...
            $t->timestamp('reminded_at')->nullable();
            $t->timestamp('synced_at')->nullable();
            $t->timestamps();
            $t->index(['customer_id', 'product']);
            $t->index(['status', 'expires_at']);
        });

        Schema::create('store_order_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('store_order_id')->constrained()->cascadeOnDelete();
            $t->string('action', 20);                                         // register, transfer, renew, order
            $t->string('product', 20);                                        // domain, hosting, wordpress, email, ssl, vps
            $t->string('product_key', 60)->nullable();
            $t->string('plan_id', 30)->nullable();
            $t->string('plan_name')->nullable();
            $t->string('domain');
            $t->unsignedSmallInteger('months');                               // domains: years × 12
            $t->unsignedInteger('quantity')->default(1);
            $t->decimal('amount', 14, 2);
            $t->text('options')->nullable();                                  // encrypted JSON: transfer auth code, VPS OS...
            $t->foreignId('store_service_id')->nullable()->constrained()->nullOnDelete();
            $t->string('status', 20)->default('pending');                     // pending, done, failed
            $t->unsignedBigInteger('rc_order_id')->nullable();
            $t->json('rc_response')->nullable();
            $t->text('error')->nullable();
            $t->unsignedSmallInteger('attempts')->default(0);
            $t->timestamps();
        });

        Schema::table('payment_attempts', function (Blueprint $t) {
            $t->foreignId('store_order_id')->nullable()->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('payment_attempts', function (Blueprint $t) { $t->dropConstrainedForeignId('store_order_id'); });
        Schema::dropIfExists('store_order_items');
        Schema::dropIfExists('store_services');
        Schema::dropIfExists('store_orders');
        Schema::table('customers', function (Blueprint $t) {
            $t->dropUnique(['rc_customer_id']);
            $t->dropColumn(['rc_customer_id', 'rc_contact_id', 'profile', 'source']);
        });
    }
};
