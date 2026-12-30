<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('evaluation_response_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('evaluation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('evaluation_criterion_id')->constrained()->cascadeOnDelete();
            $table->foreignId('evaluation_response_id')->nullable()
                ->constrained('evaluation_responses')->nullOnDelete();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('field', 40);
            $table->longText('old_value')->nullable();
            $table->longText('new_value')->nullable();
            $table->timestamps();

            $table->index(['evaluation_id', 'evaluation_criterion_id', 'created_at'], 'response_changes_history_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('evaluation_response_changes');
    }
};
