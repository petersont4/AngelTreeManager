<?php

namespace App\Models;

use App\Models\Concerns\HasAddress;
use Database\Factories\LocationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A store or office where tags are put out, gifts are returned, or both. */
#[Fillable(['name', 'address', 'address_2', 'city', 'state', 'zip', 'contact_name', 'phone', 'notes', 'displays_tags', 'is_active'])]
class Location extends Model
{
    /** @use HasFactory<LocationFactory> */
    use HasAddress, HasFactory;

    /** @var array<string, mixed> */
    protected $attributes = [
        'displays_tags' => true,
        'is_active' => true,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'displays_tags' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsToMany<ProgramYear, $this> */
    public function programYears(): BelongsToMany
    {
        return $this->belongsToMany(ProgramYear::class);
    }

    /** @return HasMany<PrintRun, $this> */
    public function printRuns(): HasMany
    {
        return $this->hasMany(PrintRun::class);
    }
}
