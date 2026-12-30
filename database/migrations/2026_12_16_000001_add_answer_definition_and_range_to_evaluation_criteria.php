<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('evaluation_criteria', function (Blueprint $table) {
            $table->text('answer_definition')->nullable()->after('guideline');
            $table->decimal('answer_min', 12, 6)->nullable()->after('answer_type');
            $table->decimal('answer_max', 12, 6)->nullable()->after('answer_min');
        });
    }

    public function down(): void
    {
        Schema::table('evaluation_criteria', function (Blueprint $table) {
            $table->dropColumn(['answer_definition', 'answer_min', 'answer_max']);
        });
    }
};
