<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('evaluation_assignments', function (Blueprint $table) {
            $table->dateTime('unit_deadline_at')->nullable();
            $table->dateTime('tpp_deadline_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('evaluation_assignments', function (Blueprint $table) {
            $table->dropColumn(['unit_deadline_at', 'tpp_deadline_at']);
        });
    }
};
