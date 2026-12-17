<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Attendance Clocking Module — derived daily summaries.
 *
 * Recomputed whenever a day's events change. Never authoritative on its own.
 * See docs_archive/ATTENDANCE_CLOCKING_MODULE_PLAN.md §3.4 and §4.2.
 */
class CreateAttendanceDailySummariesTable extends Migration
{
    public function up()
    {
        Schema::create('attendance_daily_summaries', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('staff_id');
            $table->date('work_date');
            $table->dateTime('first_in_at')->nullable();
            $table->dateTime('last_out_at')->nullable();
            $table->unsignedSmallInteger('total_minutes')->default(0);
            $table->unsignedSmallInteger('late_minutes')->default(0);
            $table->enum('status', [
                'present',
                'present_late',
                'half_day',
                'incomplete',
                'absent',
                'on_leave',
                'holiday',
                'weekend',
            ])->default('absent');
            $table->timestamp('computed_at')->nullable();
            $table->timestamps();

            $table->foreign('staff_id')->references('id')->on('staff')->cascadeOnDelete();
            $table->unique(['staff_id', 'work_date']);
            $table->index('work_date');
            $table->index('status');
        });
    }

    public function down()
    {
        Schema::dropIfExists('attendance_daily_summaries');
    }
}
