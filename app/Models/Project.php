<?php

namespace App\Models;

use App\Dockyard\Database\DockyardDatabase;
use App\Dockyard\Detection\DetectedStack;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Support\ComposeSource;
use App\Dockyard\Support\FolderPath;
use App\Dockyard\Support\LocalDomain;
use App\Dockyard\Support\ServiceSource;
use App\Dockyard\Support\Slug;
use Carbon\CarbonInterface;
use Database\Factories\ProjectFactory;
use Illuminate\Database\Eloquent\Attributes\Connection;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use InvalidArgumentException;

/**
 * A registered project: a folder Dockyard routes at `<slug>.localhost`. The
 * slug and the folder are unique; the display name can change without
 * touching the slug. The folder is stored normalized (see FolderPath).
 * `compose_source` says whether the project runs with the compose file of
 * its folder or with one Dockyard generated; `compose_project` is set
 * only when the Compose project name is not the slug. `stack` holds the
 * language, framework and version detected in the folder at
 * `stack_detected_at`. `compose_model` keeps the last reading of its
 * compose files (see ProjectCompose), so a page does not ask Docker again
 * until they change. `start_on_launch` marks it to start when Dockyard
 * opens.
 */
#[Connection(DockyardDatabase::CONNECTION)]
#[Fillable(['slug', 'name', 'path', 'compose_source', 'compose_project', 'https', 'start_on_launch', 'stack', 'stack_detected_at'])]
final class Project extends Model
{
    /** @use HasFactory<ProjectFactory> */
    use HasFactory;

    /**
     * The longest display name the forms accept. The domain takes only the
     * first 63 characters of its slug (see Slug), so a longer name is fine.
     */
    public const MAX_NAME_LENGTH = 255;

    /**
     * Not marked to start when Dockyard opens until the user says so.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'start_on_launch' => false,
    ];

    /**
     * A property rather than casts(): Larastan reads only the property.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'compose_source' => ComposeSource::class,
        'https' => 'boolean',
        'start_on_launch' => 'boolean',
        'stack' => 'array',
        'stack_detected_at' => 'datetime',
        'compose_model' => 'array',
    ];

    /**
     * The slug names files under ~/.dockyard and the Compose project, so a
     * project is never saved with one that is not a valid name, or with one
     * Dockyard keeps for itself.
     */
    protected static function booted(): void
    {
        self::saving(function (Project $project): void {
            $slug = (string) $project->slug;

            if (! Slug::isValid($slug) || Slug::isReserved($slug)) {
                throw new InvalidArgumentException("[{$slug}] is not a valid project slug.");
            }
        });
    }

    public static function findBySlug(string $slug): ?self
    {
        return self::query()->where('slug', $slug)->first();
    }

    /**
     * @throws DockyardException when no project has the slug
     */
    public static function findBySlugOrFail(string $slug): self
    {
        return self::findBySlug($slug) ?? throw new DockyardException('Project [:slug] is not registered.', ['slug' => $slug]);
    }

    public static function isRegistered(string $slug): bool
    {
        return self::query()->where('slug', $slug)->exists();
    }

    /**
     * Every project with its web service and the services the user stopped,
     * sorted by name and keyed by slug.
     *
     * @return Collection<string, self>
     */
    public static function allByName(): Collection
    {
        return self::query()->with(['webService', 'servicesStoppedByUser'])->sortedByName()->get()->keyBy('slug');
    }

    /**
     * By display name, whatever its case; the slug breaks ties.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function sortedByName(Builder $query): void
    {
        $query->orderByRaw('lower(name)')->orderBy('slug');
    }

    /**
     * The project registered at the folder $path, however it is written.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function inFolder(Builder $query, string $path): void
    {
        $query->where('path', FolderPath::normalize($path));
    }

    /**
     * The projects registered at $path or at a folder above it, the deepest
     * first. A folder that only starts like a registered one is not in it.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function containingFolder(Builder $query, string $path): void
    {
        $query->whereIn('path', FolderPath::withParents(FolderPath::normalize($path)))
            ->orderByRaw('length(path) desc');
    }

    /**
     * The services of its compose file that Dockyard keeps settings for.
     *
     * @return HasMany<ProjectService, $this>
     */
    public function services(): HasMany
    {
        return $this->hasMany(ProjectService::class);
    }

    /**
     * The services the user stopped by hand, also the ones that something
     * other than Dockyard started since: ContainerStatus tells them apart.
     *
     * @return HasMany<ProjectService, $this>
     */
    public function servicesStoppedByUser(): HasMany
    {
        return $this->services()->where('stopped_by_user', true);
    }

    /**
     * The service its domain points at, when it has one.
     *
     * @return HasOne<ProjectService, $this>
     */
    public function webService(): HasOne
    {
        return $this->hasOne(ProjectService::class)->where('is_web', true);
    }

    /**
     * Point the domain at $service, on $port inside its container: that
     * service becomes the web one, and the one that was stops being it. Call
     * it in the transaction that saves the project.
     */
    public function pointDomainAt(string $service, ?int $port, ServiceSource $source): ProjectService
    {
        $this->services()->where('is_web', true)->where('name', '!=', $service)->update(['is_web' => false]);

        $web = $this->services()->updateOrCreate(['name' => $service], [
            'is_web' => true,
            'port' => $port,
            'source' => $source,
        ]);

        $this->setRelation('webService', $web);

        return $web;
    }

    /**
     * The stack remembered for its folder, or null when none was kept yet.
     */
    public function rememberedStack(): ?DetectedStack
    {
        return $this->stack === null ? null : DetectedStack::fromArray($this->stack);
    }

    /**
     * Remember $stack as the one its folder had at $detectedAt. A saved
     * project writes it at once, and only it: whatever else changed in the
     * model is left for the caller to save or drop.
     */
    public function rememberStack(DetectedStack $stack, CarbonInterface $detectedAt): void
    {
        $this->forceFill(['stack' => $stack->toArray(), 'stack_detected_at' => $detectedAt]);
        $this->writeAtOnce(['stack', 'stack_detected_at']);
    }

    /**
     * Remember the last reading of its compose files, or forget it with
     * null. Like rememberStack(), a saved project writes it at once, and
     * only it.
     *
     * @param  array<string, mixed>|null  $reading
     */
    public function rememberComposeReading(?array $reading): void
    {
        $this->forceFill(['compose_model' => $reading]);
        $this->writeAtOnce(['compose_model']);
    }

    /**
     * Write $columns of a saved project now, and nothing else of it.
     *
     * @param  list<string>  $columns
     */
    private function writeAtOnce(array $columns): void
    {
        if (! $this->exists) {
            return;
        }

        $this->newQuery()->whereKey($this->getKey())->update(array_intersect_key($this->getAttributes(), array_flip($columns)));
        $this->syncOriginalAttributes($columns);
    }

    public function domain(): string
    {
        return LocalDomain::for($this->slug);
    }

    /**
     * Compose project name: the slug, unless Dockyard chose another one (to
     * stay clear of resources of another project with the same name) or the
     * project was renamed, which keeps the name its containers and volumes
     * have. Caddy reaches the web service by the slug alias either way.
     */
    public function composeProjectName(): string
    {
        return $this->compose_project ?? $this->slug;
    }

    /**
     * Whether it runs with a compose file Dockyard generated for it, kept
     * under ~/.dockyard/composes, instead of its own.
     */
    public function hasGeneratedCompose(): bool
    {
        return $this->compose_source === ComposeSource::Generated;
    }
}
