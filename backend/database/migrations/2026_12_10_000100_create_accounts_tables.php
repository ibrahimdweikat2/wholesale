<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('legal_name');
            $table->string('display_name');
            $table->string('business_type', 32);
            $table->string('website')->nullable();
            $table->text('ein')->nullable();
            $table->string('ein_last4', 4)->nullable();
            $table->string('phone')->nullable();
            $table->string('status', 24)->default('pending')->index();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('approved_by')->nullable();
            $table->string('hold_reason')->nullable();
            $table->text('private_note')->nullable();
            // Laravel Cashier (Stripe) billable columns
            $table->string('stripe_id')->nullable()->index();
            $table->string('pm_type')->nullable();
            $table->string('pm_last_four', 4)->nullable();
            $table->timestamp('trial_ends_at')->nullable();
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 16)->default('buyer')->after('password')->index();
            $table->string('admin_scope', 16)->nullable()->after('role');
            $table->foreignId('company_id')->nullable()->after('admin_scope')->constrained()->nullOnDelete();
            $table->string('company_role', 16)->nullable()->after('company_id');
            $table->timestamp('last_login_at')->nullable();
        });

        Schema::create('account_applications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 24)->default('pending')->index();
            $table->json('checklist')->nullable();
            $table->text('decision_note')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamp('submitted_at')->useCurrent();
            $table->timestamps();
        });

        Schema::create('business_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('type', 32)->default('resale_certificate');
            $table->string('disk', 32);
            $table->string('path');
            $table->string('original_name');
            $table->string('mime', 100);
            $table->unsignedInteger('size_bytes');
            $table->char('issuing_state', 2)->nullable();
            $table->date('expires_at')->nullable();
            $table->string('status', 24)->default('pending_review');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->index(['company_id', 'status']);
        });

        Schema::create('addresses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('label')->nullable();
            $table->string('recipient');
            $table->string('line1');
            $table->string('line2')->nullable();
            $table->string('city');
            $table->char('state', 2);
            $table->string('zip', 10);
            $table->string('phone')->nullable();
            $table->boolean('is_default')->default(false);
            $table->boolean('is_storefront')->default(false);
            $table->timestamps();
        });

        Schema::create('team_invitations', function (Blueprint $table) {
            $table->id();
            $table->string('email');
            $table->string('name')->nullable();
            $table->foreignId('company_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('role', 16);
            $table->string('company_role', 16)->nullable();
            $table->string('admin_scope', 16)->nullable();
            $table->string('token_hash', 64)->unique();
            $table->foreignId('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('expires_at')->useCurrent();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('team_invitations');
        Schema::dropIfExists('addresses');
        Schema::dropIfExists('business_documents');
        Schema::dropIfExists('account_applications');
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('company_id');
            $table->dropColumn(['role', 'admin_scope', 'company_role', 'last_login_at']);
        });
        Schema::dropIfExists('companies');
    }
};
