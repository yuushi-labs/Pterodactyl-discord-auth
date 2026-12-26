<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('discord_auth_links', function (Blueprint $table): void {
            $table->id();
            // users.id is INT UNSIGNED on Pterodactyl Panel v2.
            $table->unsignedInteger('user_id')->unique();
            $table->string('discord_id', 20)->unique();
            $table->string('discord_username', 100)->nullable();
            $table->string('discord_avatar', 255)->nullable();
            $table->timestamps();

            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('discord_auth_links');
    }
};
