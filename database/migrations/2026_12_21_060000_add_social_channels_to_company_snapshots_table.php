<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('company_snapshots', function (Blueprint $table) {
            if (!Schema::hasColumn('company_snapshots', 'social_channels')) {
                $table->jsonb('social_channels')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('company_snapshots', function (Blueprint $table) {
            if (Schema::hasColumn('company_snapshots', 'social_channels')) {
                $table->dropColumn('social_channels');
            }
        });
    }
};
