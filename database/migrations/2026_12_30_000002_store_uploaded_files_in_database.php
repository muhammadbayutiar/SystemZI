<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('evaluation_cycle_templates', function (Blueprint $table) {
            $table->foreignId('evaluation_cycle_id')->primary()->constrained()->cascadeOnDelete();
            $table->longText('contents');
            $table->string('mime_type', 120);
            $table->timestamps();
        });

        Schema::create('user_profile_photos', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->longText('contents');
            $table->string('mime_type', 120);
            $table->timestamps();
        });

        $disk = Storage::disk('local');
        DB::table('evaluation_cycles')
            ->whereNotNull('template_path')
            ->orderBy('id')
            ->chunkById(100, function ($cycles) use ($disk): void {
                foreach ($cycles as $cycle) {
                    if (! $disk->exists($cycle->template_path)) {
                        continue;
                    }

                    DB::table('evaluation_cycle_templates')->insert([
                        'evaluation_cycle_id' => $cycle->id,
                        'contents' => base64_encode($disk->get($cycle->template_path)),
                        'mime_type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            });

        DB::table('users')
            ->whereNotNull('profile_photo_path')
            ->orderBy('id')
            ->chunkById(100, function ($users) use ($disk): void {
                foreach ($users as $user) {
                    if (! $disk->exists($user->profile_photo_path)) {
                        continue;
                    }

                    DB::table('user_profile_photos')->insert([
                        'user_id' => $user->id,
                        'contents' => base64_encode($disk->get($user->profile_photo_path)),
                        'mime_type' => $disk->mimeType($user->profile_photo_path) ?? 'application/octet-stream',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_profile_photos');
        Schema::dropIfExists('evaluation_cycle_templates');
    }
};
