<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Anonymous daily counters for the planner. Nothing about a visitor or a
    // route is kept: only how many times each thing happened on each day.
    public function up(): void
    {
        Schema::create('planner_stats', function (Blueprint $table) {
            $table->id();
            $table->date('day');
            $table->string('event', 32);
            $table->unsignedInteger('count')->default(0);
            $table->unsignedBigInteger('total_ms')->default(0);
            $table->unique(['day', 'event']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('planner_stats');
    }
};
