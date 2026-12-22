<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Whether the other directions were looked at too. One view alone misses cameras beside it.
        Schema::table('street_view_checks', function (Blueprint $table) {
            $table->boolean('looked_around')->default(false)->after('note');
        });
    }

    public function down(): void
    {
        Schema::table('street_view_checks', fn (Blueprint $table) => $table->dropColumn('looked_around'));
    }
};
