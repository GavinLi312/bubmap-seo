<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * A row is either an editor's decision or a machine's suggestion. The
     * batch that pre-fills the highest-value pages writes `is_draft = true`,
     * which keeps those values out of the public head until a person opens
     * the panel and saves them: a generated title is a starting point, never
     * a claim about a page nobody has read.
     */
    public function up(): void
    {
        Schema::table('seo_metas', function (Blueprint $table): void {
            $table->boolean('is_draft')->default(false)->after('id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('seo_metas', function (Blueprint $table): void {
            $table->dropColumn('is_draft');
        });
    }
};
