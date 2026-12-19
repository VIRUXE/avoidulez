<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // What the Chrome extension saw in the Facebook group. Posts and
        // comments are kept by their Facebook id so a rescan never doubles up.
        Schema::create('group_posts', function (Blueprint $table) {
            $table->id();
            $table->string('fb_post_id', 40)->unique();
            $table->string('permalink', 500)->nullable();
            $table->string('author', 120)->nullable();
            $table->dateTime('posted_at')->nullable();
            $table->mediumText('body');
            $table->char('body_hash', 64);
            $table->unsignedInteger('comment_count')->default(0);
            $table->json('photos')->nullable();
            $table->timestamp('last_scanned_at')->nullable();
            // When the text was last read for camera mentions, so a better
            // parser can be run over old posts by clearing this column.
            $table->timestamp('parsed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('group_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('group_post_id')->constrained()->cascadeOnDelete();
            $table->string('fb_comment_id', 60)->unique();
            $table->string('author', 120)->nullable();
            $table->dateTime('posted_at')->nullable();
            $table->text('body');
            $table->char('body_hash', 64);
            // When the text was last read for camera mentions, so a better
            // parser can be run over old comments by clearing this column.
            $table->timestamp('parsed_at')->nullable();
            $table->timestamps();

            $table->index('group_post_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('group_comments');
        Schema::dropIfExists('group_posts');
    }
};
