<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Drop the folder's compose file kept for each project: nothing read it,
 * since the files a project runs with are worked out from its folder each
 * time.
 */
return new class extends Migration
{
    protected $connection = 'dockyard';

    public function up(): void
    {
        Schema::connection($this->connection)->table('projects', function (Blueprint $table): void {
            $table->dropColumn('compose_file');
        });
    }

    /**
     * The column comes back empty: what it held is not kept anywhere else.
     */
    public function down(): void
    {
        Schema::connection($this->connection)->table('projects', function (Blueprint $table): void {
            $table->string('compose_file')->nullable();
        });
    }
};
