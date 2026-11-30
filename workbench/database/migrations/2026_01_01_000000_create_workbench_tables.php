<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Workbench\App\Models\User;

/**
 * Staff users plus an invented shop: customers, orders (soft deletes), items, tickets (found by e-mail only),
 * documents (files), invoices (kept by law) and an audit table that the data map does not know on purpose.
 */
return new class extends Migration
{
    public function up(): void
    {
        $uuid = User::usesUuidKeys();

        // With UUID keys (FILAMENT_GDPR_REQUESTS_TEST_USER_KEY=uuid) Testbench's integer users table is replaced.
        if ($uuid) {
            Schema::dropIfExists('users');
        }

        if (Schema::hasTable('users')) {
            // `testbench serve` ships its own users table; add what the demo needs to it.
            Schema::table('users', function (Blueprint $table): void {
                $table->string('role')->default('manager');
                $table->boolean('is_active')->default(true);
            });
        } else {
            Schema::create('users', function (Blueprint $table) use ($uuid): void {
                $uuid ? $table->uuid('id')->primary() : $table->id();
                $table->string('name');
                $table->string('email')->unique();
                $table->string('password');
                $table->string('role')->default('manager');
                $table->boolean('is_active')->default(true);
                $table->rememberToken();
                $table->timestamps();
            });
        }

        Schema::create('customers', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('phone')->nullable();
            $table->date('birthday')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('orders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('customer_id')->constrained('customers');
            $table->string('number')->unique();
            $table->unsignedInteger('total');
            $table->string('shipping_address')->nullable();
            $table->string('billing_name')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('order_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained('orders');
            $table->string('sku');
            $table->unsignedInteger('qty');
        });

        Schema::create('tickets', function (Blueprint $table): void {
            $table->id();
            $table->string('customer_email');
            $table->string('subject');
            $table->text('body');
            $table->timestamps();
        });

        Schema::create('documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('customer_id')->constrained('customers');
            $table->string('title');
            $table->string('disk')->default('local');
            $table->string('path')->index(); // the shared-file check looks paths up by this index
            $table->timestamps();
            $table->index('customer_id'); // Postgres does not index a foreign key by itself
        });

        Schema::create('invoices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('customer_id')->constrained('customers');
            $table->string('number')->unique();
            $table->unsignedInteger('amount');
            $table->string('billed_to');
            $table->dateTime('issued_at');
        });

        Schema::create('audit_notes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('customer_id')->constrained('customers');
            $table->string('note');
        });

        // A subject with a text key, and rows that hold it with no foreign key to keep the spelling honest.
        Schema::create('members', function (Blueprint $table): void {
            $table->string('id', 26)->primary();
            $table->string('name');
        });

        Schema::create('member_notes', function (Blueprint $table): void {
            $table->id();
            $table->string('member_id', 26);
            $table->string('body');
        });

        // A subject keyed by a UUID, and rows that point at it.
        Schema::create('patrons', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('email')->nullable();
        });

        Schema::create('patron_notes', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('patron_id')->constrained('patrons');
            $table->string('body');
        });

        // Keys set by hand: a row at the very top of the range must not push an AUTO_INCREMENT over the edge.
        Schema::create('accounts', function (Blueprint $table): void {
            $table->unsignedBigInteger('id')->primary();
            $table->string('name');
        });
    }
};
