<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** When the camera was seen in that state, if not on the day the report was sent. */
    public function up(): void
    {
        Schema::table('camera_submissions', function (Blueprint $table) {
            $table->date('observed_at')->nullable()->after('note');
        });
    }

    public function down(): void
    {
        Schema::table('camera_submissions', function (Blueprint $table) {
            $table->dropColumn('observed_at');
        });
    }
};
