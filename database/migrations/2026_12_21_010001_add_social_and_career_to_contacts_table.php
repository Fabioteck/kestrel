<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contacts', function (Blueprint $table) {
            if (!Schema::hasColumn('contacts', 'social_profiles')) {
                $table->jsonb('social_profiles')->nullable()->after('linkedin_url');
            }
            if (!Schema::hasColumn('contacts', 'carriera_note')) {
                $table->text('carriera_note')->nullable()->after('social_profiles');
            }
        });
    }

    public function down(): void
    {
        Schema::table('contacts', function (Blueprint $table) {
            $table->dropColumn(['social_profiles', 'carriera_note']);
        });
    }
};
