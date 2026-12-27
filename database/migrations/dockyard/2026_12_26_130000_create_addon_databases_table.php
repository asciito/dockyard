<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The databases Dockyard created in each database add-on, besides the one
 * the add-on starts with.
 */
return new class extends Migration
{
    protected $connection = 'dockyard';

    public function up(): void
    {
        Schema::connection($this->connection)->create('addon_databases', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('addon_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('username');
            $table->string('password')->nullable();
            $table->timestamps();

            $table->unique(['addon_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->connection)->dropIfExists('addon_databases');
    }
};
