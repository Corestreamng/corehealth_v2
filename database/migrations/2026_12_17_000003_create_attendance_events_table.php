<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Attendance Clocking Module — raw punch events (the source of truth).
 *
 * Events are never deleted; corrections void them and write an audit adjustment.
 * See docs_archive/ATTENDANCE_CLOCKING_MODULE_PLAN.md §3.3.
 */
class CreateAttendanceEventsTable extends Migration
{
    public function up()
    {
        Schema::create('attendance_events', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('staff_id');
            $table->enum('event_type', ['clock_in', 'clock_out']);
            $table->dateTime('event_at');
            $table->enum('source', ['terminal', 'ess', 'mobile', 'admin_manual'])->default('terminal');
            $table->unsignedBigInteger('terminal_id')->nullable();
            $table->enum('verification_method', ['fingerprint', 'password', 'admin_override'])->default('password');
            $table->boolean('verification_passed')->default(true);
            $table->string('ip_address', 45)->nullable();
            $table->text('notes')->nullable();
            $table->string('idempotency_key', 100)->nullable();
            $table->boolean('is_voided')->default(false);
            $table->unsignedBigInteger('voided_by')->nullable();
            $table->timestamp('voided_at')->nullable();
            $table->text('void_reason')->nullable();
            $table->timestamps();

            $table->foreign('staff_id')->references('id')->on('staff')->cascadeOnDelete();
            $table->foreign('terminal_id')->references('id')->on('attendance_terminals')->nullOnDelete();
            $table->foreign('voided_by')->references('id')->on('users')->nullOnDelete();

            $table->index(['staff_id', 'event_at']);
            $table->index('event_at');
            $table->index(['staff_id', 'idempotency_key']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('attendance_events');
    }
}
