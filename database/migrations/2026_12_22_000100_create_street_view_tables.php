<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Where to look at each camera in Street View, and what was seen. No
        // image and no image date is kept: only Google's panorama ID may be.
        Schema::create('street_view_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('camera_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('pano_id')->nullable();
            $table->unsignedSmallInteger('heading')->nullable();
            $table->boolean('newer_image')->default(false);
            $table->dateTime('looked_up_at');
            $table->string('result', 20)->nullable();
            $table->dateTime('checked_at')->nullable();
            $table->timestamps();
        });

        // Billable image requests per calendar month, so the free allowance is never passed.
        Schema::create('street_view_usage', function (Blueprint $table) {
            $table->string('month', 7)->primary();
            $table->unsignedInteger('images')->default(0);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('street_view_usage');
        Schema::dropIfExists('street_view_checks');
    }
};
