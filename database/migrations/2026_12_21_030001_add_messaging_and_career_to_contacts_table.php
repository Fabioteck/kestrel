<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contacts', function (Blueprint $table) {
            if (!Schema::hasColumn('contacts', 'messaging_channels')) {
                $table->json('messaging_channels')->nullable();
            }
            if (!Schema::hasColumn('contacts', 'social_profiles')) {
                $table->json('social_profiles')->nullable();
            }
            if (!Schema::hasColumn('contacts', 'carriera_note')) {
                $table->text('carriera_note')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('contacts', function (Blueprint $table) {
            $table->dropColumn(['messaging_channels', 'social_profiles', 'carriera_note']);
        });
    }
};
