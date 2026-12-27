<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Remember which services the user stopped by hand.
 */
return new class extends Migration
{
    protected $connection = 'dockyard';

    public function up(): void
    {
        Schema::connection($this->connection)->table('project_services', function (Blueprint $table): void {
            $table->boolean('stopped_by_user')->default(false);
        });
    }

    public function down(): void
    {
        Schema::connection($this->connection)->table('project_services', function (Blueprint $table): void {
            $table->dropColumn('stopped_by_user');
        });
    }
};
