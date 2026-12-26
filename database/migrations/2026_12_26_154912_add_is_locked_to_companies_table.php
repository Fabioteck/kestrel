<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void { Schema::table("companies", function (Blueprint $t) { $t->boolean("is_locked")->default(false)->after("descrizione_ai"); }); }
    public function down(): void { Schema::table("companies", function (Blueprint $t) { $t->dropColumn("is_locked"); }); }
};
