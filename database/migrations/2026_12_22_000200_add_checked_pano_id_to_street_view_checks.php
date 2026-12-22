<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The panorama the result came from. When a later lookup finds another, the camera is due again.
        Schema::table('street_view_checks', function (Blueprint $table) {
            $table->string('checked_pano_id')->nullable()->after('result');
        });
    }

    public function down(): void
    {
        Schema::table('street_view_checks', fn (Blueprint $table) => $table->dropColumn('checked_pano_id'));
    }
};
