<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('intelligence_sources', function (Blueprint $table) {
            $table->id();
            $table->morphs('sourceable'); // sourceable_type, sourceable_id
            $table->string('category')->default('sito_web'); // linkedin, sito_web, social, stampa_web, registro_imprese
            $table->text('url')->nullable();
            $table->text('claim_summary')->nullable();
            $table->text('raw_snippet')->nullable();
            $table->timestamp('captured_at')->nullable();
            $table->boolean('is_verified')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('intelligence_sources');
    }
};
