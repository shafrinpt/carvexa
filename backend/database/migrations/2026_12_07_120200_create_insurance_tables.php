<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('insurance_enquiries', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 20)->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('vehicle_id')->constrained()->cascadeOnDelete();
            $table->foreignId('insurance_partner_id')->nullable()->constrained()->nullOnDelete();
            $table->enum('enquiry_type', ['new', 'renewal', 'switch'])->default('new');
            $table->enum('coverage_type', ['comprehensive', 'third_party', 'own_damage', 'zero_dep'])->default('comprehensive');
            $table->json('add_ons')->nullable();
            $table->string('previous_insurer')->nullable();
            $table->boolean('had_claims_last_year')->default(false);
            $table->text('notes')->nullable();
            $table->enum('status', ['new', 'assigned', 'quoted', 'accepted', 'converted', 'closed'])->default('new')->index();
            $table->timestamps();
        });

        Schema::create('insurance_policies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('vehicle_id')->constrained()->cascadeOnDelete();
            $table->foreignId('insurance_partner_id')->nullable()->constrained()->nullOnDelete();
            $table->enum('source', ['external', 'issued'])->default('external');
            $table->string('insurer_name', 150);
            $table->string('policy_number', 60);
            $table->enum('coverage_type', ['comprehensive', 'third_party', 'own_damage', 'zero_dep'])->default('comprehensive');
            $table->date('start_date');
            $table->date('end_date')->index();
            $table->decimal('premium_amount', 12, 2)->nullable();
            $table->decimal('idv_amount', 12, 2)->nullable();
            $table->enum('status', ['active', 'expired', 'cancelled'])->default('active')->index();
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['insurer_name', 'policy_number']);
        });

        Schema::create('insurance_quotations', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 20)->unique();
            $table->foreignId('insurance_enquiry_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('insurance_policy_id')->nullable()->constrained()->nullOnDelete(); // for renewals
            $table->foreignId('insurance_partner_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('plan_name', 150);
            $table->enum('coverage_type', ['comprehensive', 'third_party', 'own_damage', 'zero_dep']);
            $table->decimal('idv_amount', 12, 2)->nullable();
            $table->decimal('premium_amount', 12, 2);
            $table->decimal('tax_amount', 12, 2)->default(0);
            $table->decimal('total_premium', 12, 2);
            $table->json('add_ons')->nullable();
            $table->text('terms')->nullable();
            $table->date('valid_until');
            $table->enum('status', ['sent', 'accepted', 'rejected', 'expired', 'issued'])->default('sent')->index();
            $table->timestamp('responded_at')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('insurance_renewal_requests', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 20)->unique();
            $table->foreignId('insurance_policy_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('insurance_partner_id')->nullable()->constrained()->nullOnDelete();
            $table->text('notes')->nullable();
            $table->enum('status', ['requested', 'in_review', 'quoted', 'renewed', 'rejected'])->default('requested')->index();
            $table->timestamps();
        });

        Schema::create('insurance_claims', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 20)->unique();
            $table->foreignId('insurance_policy_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('insurance_partner_id')->nullable()->constrained()->nullOnDelete();
            $table->enum('claim_type', ['accident', 'theft', 'natural_calamity', 'fire', 'glass', 'other']);
            $table->date('incident_date');
            $table->string('incident_location')->nullable();
            $table->text('description');
            $table->decimal('estimated_amount', 12, 2)->nullable();
            $table->string('insurer_claim_number', 60)->nullable();
            $table->enum('status', ['submitted', 'under_review', 'documents_required', 'approved', 'rejected', 'settled'])->default('submitted')->index();
            $table->text('assistance_notes')->nullable();
            $table->timestamps();
        });

        Schema::create('insurance_reminders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('insurance_policy_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('days_before');
            $table->timestamp('sent_at');
            $table->unique(['insurance_policy_id', 'days_before']);
        });
    }

    public function down(): void
    {
        foreach (['insurance_reminders', 'insurance_claims', 'insurance_renewal_requests', 'insurance_quotations',
            'insurance_policies', 'insurance_enquiries'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
