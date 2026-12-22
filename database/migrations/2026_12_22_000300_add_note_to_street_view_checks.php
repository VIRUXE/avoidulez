<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Where in the view the camera is, in our own words, so a person can confirm the result.
        Schema::table('street_view_checks', function (Blueprint $table) {
            $table->string('note')->nullable()->after('checked_pano_id');
        });
    }

    public function down(): void
    {
        Schema::table('street_view_checks', fn (Blueprint $table) => $table->dropColumn('note'));
    }
};
