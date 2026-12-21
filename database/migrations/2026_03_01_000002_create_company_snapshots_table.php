<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->integer('http_status')->nullable();
            $table->boolean('has_valid_ssl')->default(false);
            $table->boolean('is_mobile_friendly')->default(false);
            $table->integer('load_time_ms')->nullable();
            $table->jsonb('canali_esterni')->nullable();
            $table->jsonb('delta_metrics')->nullable();
            $table->timestamp('checked_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_snapshots');
    }
};
