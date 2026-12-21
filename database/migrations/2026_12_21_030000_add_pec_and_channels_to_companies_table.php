<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            if (!Schema::hasColumn('companies', 'pec')) {
                $table->string('pec')->nullable();
            }
            if (!Schema::hasColumn('companies', 'codice_sdi')) {
                $table->string('codice_sdi')->nullable();
            }
            if (!Schema::hasColumn('companies', 'messaging_channels')) {
                $table->json('messaging_channels')->nullable();
            }
            if (!Schema::hasColumn('companies', 'social_profiles')) {
                $table->json('social_profiles')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn(['pec', 'codice_sdi', 'messaging_channels', 'social_profiles']);
        });
    }
};
