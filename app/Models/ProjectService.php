<?php

namespace App\Models;

use App\Dockyard\Database\DockyardDatabase;
use App\Dockyard\Support\ServiceSource;
use Database\Factories\ProjectServiceFactory;
use Illuminate\Database\Eloquent\Attributes\Connection;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What Dockyard knows about one service of a project's compose file. The web
 * service (one per project at most) is the one the project's domain points
 * at, on `port` inside its container. `published_ports` holds only the
 * user's port choices (saved by ProjectServices::choosePort()): each host
 * port the user moved maps to its new port, or to null when the user stopped
 * publishing it. `source` says where the settings come from.
 */
#[Connection(DockyardDatabase::CONNECTION)]
#[Fillable(['name', 'is_web', 'host', 'port', 'is_vite', 'published_ports', 'source'])]
final class ProjectService extends Model
{
    /** @use HasFactory<ProjectServiceFactory> */
    use HasFactory;

    /**
     * A property rather than casts(): Larastan reads only the property.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'is_web' => 'boolean',
        'port' => 'integer',
        'is_vite' => 'boolean',
        'published_ports' => 'array',
        'source' => ServiceSource::class,
    ];

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
