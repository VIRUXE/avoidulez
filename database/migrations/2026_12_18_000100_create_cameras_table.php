<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cameras', function (Blueprint $table) {
            $table->id();
            $table->string('source', 20);
            $table->unsignedInteger('source_ref')->nullable();
            $table->decimal('lat', 9, 6);
            $table->decimal('lng', 9, 6);
            $table->string('status', 20)->index();
            $table->string('raw_status', 100)->nullable();
            $table->string('mount', 30)->nullable();
            $table->string('zone_code', 10)->nullable()->index();
            $table->string('borough', 60)->nullable();
            $table->unsignedSmallInteger('bearing')->nullable();
            $table->dateTime('last_observed_at')->nullable();
            $table->string('raw_name')->nullable();
            $table->boolean('locally_modified')->default(false);
            $table->timestamps();

            $table->unique(['source', 'source_ref']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cameras');
    }
};
