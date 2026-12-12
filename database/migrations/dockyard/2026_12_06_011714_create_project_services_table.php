<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'dockyard';

    public function up(): void
    {
        Schema::create('project_services', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->boolean('is_web')->default(false);
            $table->string('host')->nullable();
            $table->unsignedInteger('port')->nullable();
            $table->boolean('is_vite')->default(false);
            $table->json('published_ports')->nullable();
            $table->string('source');
            $table->timestamps();

            $table->unique(['project_id', 'name']);
        });

        // The domain points at one service per project. The schema builder
        // has no partial indexes, so this one is written in SQLite's syntax.
        DB::connection($this->connection)->statement('CREATE UNIQUE INDEX project_services_one_web_per_project ON project_services (project_id) WHERE is_web = 1');
    }

    public function down(): void
    {
        Schema::dropIfExists('project_services');
    }
};
