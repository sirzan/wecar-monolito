<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('financieras', function (Blueprint $table) {
            $table->string('politicas_url', 500)->nullable()->after('notas');
            $table->text('politicas_resumen')->nullable()->after('politicas_url');
            $table->timestamp('politicas_synced_at')->nullable()->after('politicas_resumen');
        });
    }

    public function down(): void
    {
        Schema::table('financieras', function (Blueprint $table) {
            $table->dropColumn(['politicas_url', 'politicas_resumen', 'politicas_synced_at']);
        });
    }
};
