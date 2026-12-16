<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('financieras', function (Blueprint $table) {
            $table->string('url', 500)->nullable()->after('logo');
        });
    }

    public function down(): void
    {
        Schema::table('financieras', function (Blueprint $table) {
            $table->dropColumn('url');
        });
    }
};
