<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Forget the compose readings kept before only the part Dockyard reads was
 * stored: they hold each service's interpolated `environment` and build
 * args. Each project asks Compose again on its next reading. VACUUM then
 * rewrites the file, so its free pages do not keep the old bytes, and the
 * WAL checkpoint empties the log that still holds earlier writes. Neither
 * can run inside a transaction.
 */
return new class extends Migration
{
    protected $connection = 'dockyard';

    public $withinTransaction = false;

    public function up(): void
    {
        DB::connection($this->connection)->table('projects')->update(['compose_model' => null]);
        DB::connection($this->connection)->statement('VACUUM');
        DB::connection($this->connection)->statement('PRAGMA wal_checkpoint(TRUNCATE)');
    }

    /**
     * The forgotten readings do not come back: the next reading keeps them.
     */
    public function down(): void {}
};
