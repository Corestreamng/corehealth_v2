<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Attendance Clocking Module — staff fingerprint templates.
 *
 * Template data is encrypted at rest with Laravel's Crypt facade and never
 * returned to a terminal as raw data. See docs_archive/ATTENDANCE_CLOCKING_MODULE_PLAN.md §9.4.
 */
class CreateStaffFingerprintTemplatesTable extends Migration
{
    public function up()
    {
        Schema::create('staff_fingerprint_templates', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('staff_id')->unique();
            $table->longText('template_data');
            $table->string('sdk_version', 20)->default('9.2');
            $table->unsignedBigInteger('enrolled_by')->nullable();
            $table->timestamp('enrolled_at')->nullable();
            $table->timestamps();

            $table->foreign('staff_id')->references('id')->on('staff')->cascadeOnDelete();
            $table->foreign('enrolled_by')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down()
    {
        Schema::dropIfExists('staff_fingerprint_templates');
    }
}
