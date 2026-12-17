<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Attendance Clocking Module — terminals (physical kiosks and web clock points).
 *
 * See docs_archive/ATTENDANCE_CLOCKING_MODULE_PLAN.md §3.1.
 */
class CreateAttendanceTerminalsTable extends Migration
{
    public function up()
    {
        Schema::create('attendance_terminals', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('terminal_code', 40)->unique();
            $table->enum('platform', ['android', 'windows', 'web', 'unknown'])->default('unknown');
            $table->string('token_hash', 255);
            $table->timestamp('token_last_used')->nullable();
            $table->string('location_note', 255)->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('registered_by')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();

            $table->foreign('registered_by')->references('id')->on('users')->nullOnDelete();
            $table->index('is_active');
        });
    }

    public function down()
    {
        Schema::dropIfExists('attendance_terminals');
    }
}
