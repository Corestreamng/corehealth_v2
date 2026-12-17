<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Attendance Clocking Module — HR adjustment audit trail.
 *
 * Each adjustment voids the day's raw events (reason required) and records the
 * summary before/after so every correction is traceable.
 * See docs_archive/ATTENDANCE_CLOCKING_MODULE_PLAN.md §3.5.
 */
class CreateAttendanceAdjustmentsTable extends Migration
{
    public function up()
    {
        Schema::create('attendance_adjustments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('staff_id');
            $table->date('work_date');
            $table->unsignedBigInteger('adjusted_by');
            $table->text('reason');
            $table->json('before_summary')->nullable();
            $table->json('after_summary')->nullable();
            $table->timestamps();

            $table->foreign('staff_id')->references('id')->on('staff')->cascadeOnDelete();
            $table->foreign('adjusted_by')->references('id')->on('users')->restrictOnDelete();
            $table->index(['staff_id', 'work_date']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('attendance_adjustments');
    }
}
