<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Attendance Clocking Module — facility attendance policy (single default in V1).
 *
 * See docs_archive/ATTENDANCE_CLOCKING_MODULE_PLAN.md §3.2 and §4.3.
 */
class CreateAttendancePoliciesTable extends Migration
{
    public function up()
    {
        Schema::create('attendance_policies', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120)->default('Default Policy');
            $table->time('expected_in_time')->default('08:00:00');
            $table->time('expected_out_time')->default('17:00:00');
            $table->unsignedSmallInteger('grace_period_minutes')->default(15);
            $table->unsignedSmallInteger('min_half_day_minutes')->default(240);
            $table->boolean('is_default')->default(true);
            $table->timestamps();

            $table->index('is_default');
        });
    }

    public function down()
    {
        Schema::dropIfExists('attendance_policies');
    }
}
