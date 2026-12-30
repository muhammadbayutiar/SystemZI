<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('evaluations', function (Blueprint $table) {
            $table->foreignId('reopen_requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reopen_requested_at')->nullable();
            $table->longText('reopen_request_note')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('evaluations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reopen_requested_by');
            $table->dropColumn(['reopen_requested_at', 'reopen_request_note']);
        });
    }
};
