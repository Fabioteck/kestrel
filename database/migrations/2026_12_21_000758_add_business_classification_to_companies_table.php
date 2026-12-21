<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->string('forma_giuridica')->nullable()->after('ragione_sociale');
            $table->string('settore')->nullable()->after('ateco');
            $table->string('nicchia_merceologica')->nullable()->after('settore');
            $table->string('ateco')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn(['forma_giuridica', 'settore', 'nicchia_merceologica']);
        });
    }
};
