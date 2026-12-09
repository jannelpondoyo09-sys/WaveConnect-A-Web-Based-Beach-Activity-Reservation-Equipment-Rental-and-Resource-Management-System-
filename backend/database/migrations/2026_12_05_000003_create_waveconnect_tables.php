<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activities', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->text('description');
            $table->decimal('price', 10, 2);
            $table->unsignedSmallInteger('duration_minutes');
            $table->unsignedSmallInteger('max_participants');
            $table->string('image_url')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('instructors', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('phone', 30)->nullable();
            $table->text('qualifications')->nullable();
            $table->json('specialties')->nullable();
            $table->boolean('is_available')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('equipment', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->enum('category', ['surfboard', 'skimboard', 'mask', 'snorkel', 'fins', 'life_jacket', 'other'])->index();
            $table->string('code')->unique();
            $table->decimal('rental_price', 10, 2);
            $table->enum('condition', ['good', 'fair', 'damaged', 'under_maintenance'])->default('good');
            $table->enum('status', ['available', 'rented', 'under_maintenance', 'damaged'])->default('available')->index();
            $table->timestamps();
        });

        Schema::create('activity_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('activity_id')->constrained()->restrictOnDelete();
            $table->foreignId('instructor_id')->nullable()->constrained()->nullOnDelete();
            $table->date('date');
            $table->time('start_time');
            $table->time('end_time');
            $table->unsignedSmallInteger('capacity');
            $table->unsignedSmallInteger('booked_count')->default(0);
            $table->timestamps();
            $table->unique(['instructor_id', 'date', 'start_time'], 'schedule_instructor_start_unique');
            $table->index(['activity_id', 'date']);
        });

        Schema::create('reservations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('activity_schedule_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('participants');
            $table->enum('status', ['pending', 'confirmed', 'rejected', 'completed', 'cancelled'])->default('pending')->index();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['activity_schedule_id', 'status']);
        });

        Schema::create('rental_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->enum('status', ['requested', 'checked_out', 'returned', 'cancelled'])->default('requested')->index();
            $table->decimal('total_amount', 10, 2)->default(0);
            $table->string('payment_status', 32)->default('unpaid')->index();
            $table->timestamp('checked_out_at')->nullable();
            $table->timestamp('due_at')->nullable();
            $table->timestamp('returned_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'status']);
        });

        Schema::create('rental_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rental_transaction_id')->constrained()->cascadeOnDelete();
            $table->foreignId('equipment_id')->constrained()->restrictOnDelete();
            $table->decimal('price', 10, 2);
            $table->enum('return_condition', ['good', 'fair', 'damaged', 'under_maintenance'])->nullable();
            $table->timestamps();
            $table->unique(['rental_transaction_id', 'equipment_id'], 'rental_item_equipment_unique');
        });

        Schema::create('queue_entries', function (Blueprint $table) {
            $table->id();
            $table->string('customer_name');
            $table->string('phone', 30)->nullable();
            $table->foreignId('activity_id')->nullable()->constrained()->nullOnDelete();
            $table->date('queue_date');
            $table->unsignedInteger('queue_number');
            $table->enum('status', ['waiting', 'called', 'in_progress', 'completed', 'cancelled'])->default('waiting')->index();
            $table->unsignedSmallInteger('estimated_wait_minutes')->default(0);
            $table->timestamp('called_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->foreignId('registered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['queue_date', 'queue_number'], 'queue_date_number_unique');
            $table->index(['queue_date', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('queue_entries');
        Schema::dropIfExists('rental_items');
        Schema::dropIfExists('rental_transactions');
        Schema::dropIfExists('reservations');
        Schema::dropIfExists('activity_schedules');
        Schema::dropIfExists('equipment');
        Schema::dropIfExists('instructors');
        Schema::dropIfExists('activities');
    }
};
