<?php

namespace App\Models;

use App\Dockyard\Addons\DatabaseLogin;
use App\Dockyard\Database\DockyardDatabase;
use Database\Factories\AddonDatabaseFactory;
use Illuminate\Database\Eloquent\Attributes\Connection;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A database Dockyard created inside a database add-on, and the user that
 * has every right on it. `password` is kept, in plain text like the add-on's
 * own credentials, only for a user Dockyard created; it is null when the
 * user is the add-on's, whose password is in the add-on. Several databases
 * can share a user. The rows go away with the add-on, and with its data.
 */
#[Connection(DockyardDatabase::CONNECTION)]
#[Fillable(['name', 'username', 'password'])]
final class AddonDatabase extends Model
{
    /** @use HasFactory<AddonDatabaseFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<Addon, $this>
     */
    public function addon(): BelongsTo
    {
        return $this->belongsTo(Addon::class);
    }

    /**
     * Whether it is the database the add-on creates when it starts on empty
     * data, the one in its settings: it is not removed on its own.
     */
    public function isInitial(): bool
    {
        return $this->name === $this->addon->credentials['database'];
    }

    /**
     * The credentials an app connects to it with.
     */
    public function login(): DatabaseLogin
    {
        return new DatabaseLogin($this->name, $this->username, $this->password ?? $this->addon->credentials['password']);
    }
}
