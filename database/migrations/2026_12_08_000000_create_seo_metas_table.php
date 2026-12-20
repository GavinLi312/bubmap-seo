<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * The row stores the exceptions an editor wants, never a copy of what the
     * model already knows, so every copy column is optional: a blank cell is
     * how the panel says "derive this one".
     *
     * The subject type keeps no SQL default. This project has already lost
     * polymorphic rows to MySQL reading the backslashes in a class name as
     * escapes -- the stored value then resolves to no class at all -- so the
     * relation writes the owner and the column refuses a row that names none.
     */
    public function up(): void
    {
        Schema::create('seo_metas', function (Blueprint $table): void {
            $table->id();

            $table->morphs('seoable');

            $table->string('title')->nullable();
            $table->text('description')->nullable();
            $table->string('canonical_url')->nullable();
            $table->string('og_title')->nullable();
            $table->text('og_description')->nullable();
            // Stored as the string the tag renders: index,follow | noindex,follow | noindex,nofollow.
            $table->string('robots')->nullable();

            $table->timestamps();

            $table->unique(['seoable_type', 'seoable_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('seo_metas');
    }
};
