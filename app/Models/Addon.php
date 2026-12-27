<?php

namespace App\Models;

use App\Dockyard\Addons\AddonType;
use App\Dockyard\Database\DockyardDatabase;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Support\Slug;
use Database\Factories\AddonFactory;
use Illuminate\Database\Eloquent\Attributes\Connection;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use InvalidArgumentException;

/**
 * A managed add-on instance (a MySQL server, a RustFS bucket…). The key is
 * fixed at creation and names its Compose project, its data volume and its
 * files; the name can change and is the host other containers reach it by
 * on the shared network. Both are unique. `ports` holds the host port of
 * each role (see AddonType::ports()); the credentials are stored in plain
 * text, because the add-on's compose file needs them that way, and the
 * permissions of the file protect them. `start_on_launch` marks it to start
 * when Dockyard opens.
 */
#[Connection(DockyardDatabase::CONNECTION)]
#[Fillable(['key', 'name', 'type', 'version', 'ports', 'credentials', 'start_on_launch'])]
final class Addon extends Model
{
    /** @use HasFactory<AddonFactory> */
    use HasFactory;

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
        'type' => AddonType::class,
        'ports' => 'array',
        'credentials' => 'array',
        'start_on_launch' => 'boolean',
    ];

    /**
     * The key names files under ~/.dockyard, the Compose project and the
     * operation key, so an add-on is never saved with one that is not a
     * valid name, or with one Dockyard keeps for itself.
     */
    protected static function booted(): void
    {
        self::saving(function (Addon $addon): void {
            $key = (string) $addon->key;

            if (! Slug::isValid($key) || Slug::isReserved($key)) {
                throw new InvalidArgumentException("[{$key}] is not a valid add-on key.");
            }
        });
    }

    /**
     * The databases Dockyard created in it, by name; the one in its
     * credentials, which it creates on its own, is not among them.
     *
     * @return HasMany<AddonDatabase, $this>
     */
    public function databases(): HasMany
    {
        return $this->hasMany(AddonDatabase::class)->orderBy('name')->chaperone();
    }

    public static function findByKey(string $key): ?self
    {
        return self::query()->where('key', $key)->first();
    }

    /**
     * @throws DockyardException when no add-on has the key
     */
    public static function findByKeyOrFail(string $key): self
    {
        return self::findByKey($key) ?? throw new DockyardException('Add-on [:name] does not exist.', ['name' => $key]);
    }

    public static function findByName(string $name): ?self
    {
        return self::query()->where('name', $name)->first();
    }

    /**
     * Every add-on, sorted by name and keyed by its key.
     *
     * @return Collection<string, self>
     */
    public static function allByName(): Collection
    {
        return self::query()->sortedByName()->get()->keyBy('key');
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function sortedByName(Builder $query): void
    {
        $query->orderBy('name');
    }

    public function composeProjectName(): string
    {
        return self::composeProjectNameFor($this->key);
    }

    public function volume(): string
    {
        return self::volumeFor($this->key);
    }

    /** Router site that serves the add-on's web UI, when its type has one. */
    public function site(): string
    {
        return "_addon.{$this->key}";
    }

    /**
     * The Compose project an add-on with $key has, or had: a removed add-on
     * can leave containers behind under it.
     */
    public static function composeProjectNameFor(string $key): string
    {
        return "dockyard-addon-{$key}";
    }

    /**
     * The data volume an add-on with $key has, or had: removing an add-on
     * keeps it unless asked to purge it.
     */
    public static function volumeFor(string $key): string
    {
        return self::composeProjectNameFor($key).'-data';
    }

    public function image(): string
    {
        return $this->type->image($this->version);
    }

    /**
     * Host port of the add-on's main service (the database, the S3 API…):
     * the one published for its type's main role. Every role of the type
     * has a port from the moment the add-on is created.
     */
    public function mainPort(): int
    {
        return $this->ports[$this->type->mainRole()];
    }
}
