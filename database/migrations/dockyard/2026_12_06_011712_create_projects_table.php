<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'dockyard';

    public function up(): void
    {
        Schema::create('projects', function (Blueprint $table): void {
            $table->id();
            $table->string('slug')->unique();
            $table->string('name');
            $table->string('path')->unique();
            $table->string('compose_source');
            $table->string('compose_file')->nullable();
            $table->string('compose_project')->nullable();
            $table->boolean('https')->default(true);
            $table->boolean('start_on_launch')->default(false);
            $table->json('stack')->nullable();
            $table->dateTime('stack_detected_at')->nullable();
            $table->json('compose_model')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('projects');
    }
};
