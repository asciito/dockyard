<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * The one migration of the registry database in DockyardDatabaseTest.
 */

return new class extends Migration
{
    protected $connection = 'dockyard';

    public function up(): void
    {
        Schema::create('notes', function (Blueprint $table): void {
            $table->id();
        });
    }
};
