<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('camera_submissions', function (Blueprint $table) {
            // Where the report came from, when it came from the Facebook group:
            // the post and comment ids and the permalink to open.
            $table->json('origin')->nullable()->after('note');
        });
    }

    public function down(): void
    {
        Schema::table('camera_submissions', function (Blueprint $table) {
            $table->dropColumn('origin');
        });
    }
};
