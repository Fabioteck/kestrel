<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            if (!Schema::hasColumn('companies', 'note_campo')) {
                $table->text('note_campo')->nullable()->after('sito_web');
            }
            if (!Schema::hasColumn('companies', 'descrizione_ai')) {
                $table->text('descrizione_ai')->nullable()->after('note_campo');
            }
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn(['note_campo', 'descrizione_ai']);
        });
    }
};
