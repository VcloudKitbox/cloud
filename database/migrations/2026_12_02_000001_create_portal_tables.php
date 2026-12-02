<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('code', 20)->nullable()->unique();          // short reference, e.g. METROV
            $t->unsignedBigInteger('books_client_id')->nullable()->unique();
            $t->string('email')->nullable();                        // accounts / billing email
            $t->string('phone')->nullable();
            $t->text('address')->nullable();
            $t->string('currency', 3)->default('USD');
            $t->unsignedSmallInteger('payment_terms')->nullable();  // days; empty = Books client terms
            $t->boolean('consolidate_billing')->default(true);      // one invoice per billing date across all contracts
            $t->string('status', 20)->default('active');            // active, on_hold, archived
            $t->text('notes')->nullable();
            $t->timestamps();
        });

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('email')->unique();
            $t->string('phone')->nullable();
            $t->string('password')->nullable();
            $t->string('role', 20)->default('viewer');               // admin, manager, billing, viewer, customer
            $t->foreignId('customer_id')->nullable()->constrained()->cascadeOnDelete();
            $t->boolean('is_billing_contact')->default(false);
            $t->boolean('active')->default(true);
            $t->text('two_factor_secret')->nullable();
            $t->text('two_factor_recovery_codes')->nullable();
            $t->timestamp('two_factor_confirmed_at')->nullable();
            $t->unsignedBigInteger('two_factor_last_step')->nullable();
            $t->timestamp('invited_at')->nullable();
            $t->timestamp('last_login_at')->nullable();
            $t->rememberToken();
            $t->timestamps();
        });

        Schema::create('password_reset_tokens', function (Blueprint $t) {
            $t->string('email')->primary(); $t->string('token'); $t->timestamp('created_at')->nullable();
        });
        Schema::create('sessions', function (Blueprint $t) {
            $t->string('id')->primary(); $t->foreignId('user_id')->nullable()->index(); $t->string('ip_address', 45)->nullable();
            $t->text('user_agent')->nullable(); $t->longText('payload'); $t->integer('last_activity')->index();
        });
        Schema::create('cache', function (Blueprint $t) { $t->string('key')->primary(); $t->mediumText('value'); $t->integer('expiration'); });
        Schema::create('cache_locks', function (Blueprint $t) { $t->string('key')->primary(); $t->string('owner'); $t->integer('expiration'); });
        Schema::create('jobs', function (Blueprint $t) {
            $t->id(); $t->string('queue')->index(); $t->longText('payload'); $t->unsignedTinyInteger('attempts');
            $t->unsignedInteger('reserved_at')->nullable(); $t->unsignedInteger('available_at'); $t->unsignedInteger('created_at');
        });
        Schema::create('failed_jobs', function (Blueprint $t) {
            $t->id(); $t->string('uuid')->unique(); $t->text('connection'); $t->text('queue'); $t->longText('payload'); $t->longText('exception'); $t->timestamp('failed_at')->useCurrent();
        });

        Schema::create('settings', function (Blueprint $t) { $t->string('key')->primary(); $t->text('value')->nullable(); $t->timestamps(); });

        Schema::create('activities', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('actor')->nullable();                         // user name, or "billing run", "Books webhook", "Paystack"
            $t->string('action');
            $t->nullableMorphs('subject');
            $t->text('details')->nullable();
            $t->string('ip', 45)->nullable();
            $t->timestamp('created_at')->useCurrent()->index();
        });

        Schema::create('plans', function (Blueprint $t) {
            $t->id();
            $t->string('service_type', 20);                          // starlink, inmarsat, vsat, hosting, other
            $t->string('name');                                      // printed on the invoice, e.g. 50GB GLOBAL PRIORITY
            $t->string('code', 60)->nullable();                      // Books product_key
            $t->text('description')->nullable();
            $t->string('currency', 3)->default('USD');
            $t->decimal('price', 14, 2)->default(0);
            $t->string('billing_cycle', 20)->default('monthly');
            $t->string('allowance')->nullable();                     // e.g. 50GB, 4/1 Mbps CIR, 20GB SSD
            $t->decimal('tax_rate', 5, 2)->nullable();               // VAT %; empty = Books product / no tax
            $t->boolean('active')->default(true);
            $t->timestamps();
        });

        Schema::create('contracts', function (Blueprint $t) {
            $t->id();
            $t->string('number', 30)->unique();
            $t->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $t->string('title');
            $t->string('status', 20)->default('draft');              // draft, active, suspended, expired, terminated
            $t->date('start_date');
            $t->date('end_date')->nullable();                        // empty = rolling
            $t->unsignedSmallInteger('term_months')->nullable();
            $t->boolean('auto_renew')->default(true);
            $t->unsignedSmallInteger('renewal_term_months')->default(12);
            $t->unsignedSmallInteger('notice_days')->default(30);
            $t->string('currency', 3)->default('USD');
            $t->unsignedSmallInteger('payment_terms')->nullable();   // days; empty = customer / Books terms
            $t->string('period_anchor', 20)->default('calendar');    // calendar (1st of month) or anniversary (start date)
            $t->boolean('prorate')->default(true);                   // part first/last periods charged by day
            $t->string('po_number')->nullable();
            $t->json('bank_account_ids')->nullable();                // Books bank accounts to print; empty = currency default
            $t->decimal('tax_rate', 5, 2)->nullable();
            $t->date('signed_at')->nullable();
            $t->string('customer_signatory')->nullable();
            $t->string('our_signatory')->nullable();
            $t->text('notes')->nullable();
            $t->text('invoice_notes')->nullable();                   // public notes on every invoice from this contract
            $t->timestamp('terminated_at')->nullable();
            $t->text('termination_reason')->nullable();
            $t->timestamp('renewal_notice_sent_at')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('contract_documents', function (Blueprint $t) {
            $t->id();
            $t->foreignId('contract_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->string('path');
            $t->string('mime')->nullable();
            $t->unsignedBigInteger('size')->default(0);
            $t->boolean('customer_visible')->default(true);
            $t->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('subscriptions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('contract_id')->constrained()->cascadeOnDelete();
            $t->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $t->foreignId('plan_id')->nullable()->constrained()->nullOnDelete();
            $t->string('service_type', 20);
            $t->string('label')->nullable();                         // vessel, site or domain, e.g. MV FINISHER
            $t->string('description')->nullable();                  // overrides the plan name on the invoice
            $t->string('identifier')->nullable();                    // KIT / terminal ID, IMSI, modem serial, domain
            $t->json('details')->nullable();                         // service-specific fields
            $t->decimal('quantity', 12, 2)->default(1);
            $t->decimal('unit_price', 14, 2)->default(0);
            $t->string('billing_cycle', 20)->default('monthly');     // monthly, quarterly, semiannual, annual, one_time
            $t->string('billing_timing', 10)->default('advance');    // advance or arrears
            $t->date('start_date');
            $t->date('end_date')->nullable();
            $t->date('next_period_start')->nullable();               // first day not yet billed
            $t->date('last_billed_at')->nullable();
            $t->string('status', 20)->default('active');             // pending, active, suspended, cancelled
            $t->timestamp('suspended_at')->nullable();
            $t->timestamp('cancelled_at')->nullable();
            $t->boolean('bill_while_suspended')->default(false);
            $t->timestamps();
            $t->index(['status', 'next_period_start']);
        });

        Schema::create('billing_runs', function (Blueprint $t) {
            $t->id();
            $t->date('run_date');
            $t->string('trigger', 20)->default('schedule');          // schedule, manual
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('status', 20)->default('running');            // running, done, done_with_errors
            $t->unsignedInteger('invoices_count')->default(0);
            $t->unsignedInteger('errors_count')->default(0);
            $t->json('totals')->nullable();
            $t->timestamp('finished_at')->nullable();
            $t->timestamps();
        });

        Schema::create('invoices', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('books_id')->nullable()->unique();
            $t->string('number')->nullable();
            $t->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $t->foreignId('contract_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('billing_run_id')->nullable()->constrained()->nullOnDelete();
            $t->string('external_ref')->nullable()->unique();
            $t->string('source', 20)->default('billing');            // billing (made here) or books (raised in Books)
            $t->date('date')->nullable();
            $t->date('due_date')->nullable();
            $t->string('currency', 3);
            $t->decimal('subtotal', 14, 2)->default(0);
            $t->decimal('tax_total', 14, 2)->default(0);
            $t->decimal('total', 14, 2)->default(0);
            $t->decimal('paid_to_date', 14, 2)->default(0);
            $t->decimal('balance', 14, 2)->default(0);
            $t->string('status', 20)->default('pending');            // pending (not yet in Books), failed, draft, sent, partial, paid, cancelled, overdue
            $t->date('period_start')->nullable();
            $t->date('period_end')->nullable();
            $t->json('lines')->nullable();
            $t->json('billed')->nullable();                          // [{subscription_id, from, to}] and charge ids, to roll back a failed push
            $t->text('portal_url')->nullable();
            $t->text('error')->nullable();
            $t->timestamp('pushed_at')->nullable();
            $t->timestamp('synced_at')->nullable();
            $t->timestamps();
            $t->index(['customer_id', 'status']);
        });

        Schema::create('charges', function (Blueprint $t) {
            $t->id();
            $t->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $t->foreignId('contract_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('subscription_id')->nullable()->constrained()->nullOnDelete();
            $t->string('description');
            $t->decimal('quantity', 12, 2)->default(1);
            $t->decimal('unit_price', 14, 2);
            $t->string('currency', 3);
            $t->string('product_code', 60)->nullable();
            $t->decimal('tax_rate', 5, 2)->nullable();
            $t->date('charge_date');
            $t->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('billing_run_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('billing_run_id')->constrained()->cascadeOnDelete();
            $t->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete();
            $t->string('currency', 3)->nullable();
            $t->decimal('amount', 14, 2)->default(0);
            $t->string('status', 20);                                // pushed, failed, skipped
            $t->text('message')->nullable();
            $t->timestamps();
        });

        Schema::create('card_authorizations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->text('authorization_code');                          // encrypted
            $t->string('signature')->nullable();                     // Paystack card fingerprint, to avoid duplicates
            $t->string('email');
            $t->string('card_type')->nullable();
            $t->string('brand')->nullable();
            $t->string('last4', 4)->nullable();
            $t->string('exp_month', 2)->nullable();
            $t->string('exp_year', 4)->nullable();
            $t->string('bank')->nullable();
            $t->string('currency', 3)->nullable();
            $t->boolean('autopay')->default(true);
            $t->string('status', 20)->default('active');             // active, removed, failed
            $t->timestamp('consented_at')->nullable();
            $t->timestamps();
        });

        Schema::create('payment_attempts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $t->foreignId('card_authorization_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('kind', 20);                                  // autopay, pay_now, card_setup, staff_charge
            $t->string('reference')->unique();
            $t->decimal('amount', 14, 2);
            $t->string('currency', 3);
            $t->string('status', 20)->default('pending');            // pending, success, failed, abandoned, refunded
            $t->boolean('save_card')->default(false);
            $t->text('message')->nullable();
            $t->json('response')->nullable();
            $t->timestamp('books_confirmed_at')->nullable();
            $t->timestamps();
        });

        Schema::create('service_requests', function (Blueprint $t) {
            $t->id();
            $t->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('subscription_id')->nullable()->constrained()->nullOnDelete();
            $t->string('type', 30);
            $t->text('details');
            $t->string('status', 20)->default('open');               // open, in_progress, done, declined
            $t->text('staff_note')->nullable();
            $t->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('closed_at')->nullable();
            $t->timestamps();
        });

        Schema::create('webhook_receipts', function (Blueprint $t) {
            $t->id();
            $t->string('delivery_id')->unique();
            $t->string('event');
            $t->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        foreach (['webhook_receipts', 'service_requests', 'payment_attempts', 'card_authorizations', 'billing_run_items', 'charges', 'invoices', 'billing_runs',
            'subscriptions', 'contract_documents', 'contracts', 'plans', 'activities', 'settings', 'failed_jobs', 'jobs', 'cache_locks', 'cache', 'sessions',
            'password_reset_tokens', 'users', 'customers'] as $t) Schema::dropIfExists($t);
    }
};
