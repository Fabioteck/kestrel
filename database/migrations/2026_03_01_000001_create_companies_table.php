<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('ragione_sociale');
            $table->string('p_iva')->nullable()->unique();
            $table->string('ateco')->nullable();
            $table->string('intestatario')->nullable();
            $table->integer('anno_fondazione')->nullable();
            $table->string('indirizzo')->nullable();
            $table->decimal('lat', 10, 7)->nullable();
            $table->decimal('lng', 10, 7)->nullable();
            $table->string('telefono_centralino')->nullable();
            $table->string('email_generica')->nullable();
            $table->jsonb('orari')->nullable();
            $table->integer('stima_addetti')->nullable();
            $table->text('riassunto')->nullable();
            $table->boolean('is_nonprofit')->default(false);
            $table->timestamps();
        });

        DB::statement('ALTER TABLE companies ADD COLUMN embedding vector(1536);');
    }

    public function down(): void
    {
        Schema::dropIfExists('companies');
    }
};
