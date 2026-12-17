<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Attendance Clocking Module — ESS correction requests.
 *
 * Staff ask HR to correct a day; a supervisor or HR reviews the request.
 * See docs_archive/ATTENDANCE_CLOCKING_MODULE_PLAN.md §7.2.
 */
class CreateAttendanceCorrectionsTable extends Migration
{
    public function up()
    {
        Schema::create('attendance_corrections', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('staff_id');
            $table->date('work_date');
            $table->unsignedBigInteger('requested_by');
            $table->enum('correction_type', ['clock_in', 'clock_out', 'work_date', 'other'])->default('other');
            $table->string('proposed_value', 120)->nullable();
            $table->text('reason');
            $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending');
            $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_notes')->nullable();
            $table->timestamps();

            $table->foreign('staff_id')->references('id')->on('staff')->cascadeOnDelete();
            $table->foreign('requested_by')->references('id')->on('users')->cascadeOnDelete();
            $table->foreign('reviewed_by')->references('id')->on('users')->nullOnDelete();
            $table->index(['staff_id', 'work_date']);
            $table->index('status');
        });
    }

    public function down()
    {
        Schema::dropIfExists('attendance_corrections');
    }
}
