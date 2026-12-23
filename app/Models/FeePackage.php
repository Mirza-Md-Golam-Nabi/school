<?php

namespace App\Models;

use Database\Factories\FeePackageFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * A saved set of fee types collected together (e.g. an admission package).
 * It holds no amounts: each fee's amount comes from the class's fee
 * structure, and its items' order is the order a part payment fills them.
 */
class FeePackage extends Model
{
    /** @use HasFactory<FeePackageFactory> */
    use HasFactory;

    use LogsActivity;

    protected $fillable = [
        'name',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(FeePackageItem::class)->orderBy('sort_order')->orderBy('id');
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * The package's fee structures for a class and session, in package
     * order, and the names of its fees that class has no active structure for.
     *
     * @return array{structure_ids: list<int>, missing_fee_types: list<string>}
     */
    public function structuresFor(Collection $availableStructures): array
    {
        $structuresByFeeType = $availableStructures->keyBy('fee_type_id');
        $structureIds = [];
        $missingFeeTypes = [];

        foreach ($this->items()->with('feeType:id,name')->get() as $item) {
            $structure = $structuresByFeeType->get($item->fee_type_id);

            if ($structure) {
                $structureIds[] = (int) $structure->id;
            } else {
                $missingFeeTypes[] = (string) $item->feeType?->name;
            }
        }

        return ['structure_ids' => $structureIds, 'missing_fee_types' => $missingFeeTypes];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('fee_package')
            ->setDescriptionForEvent(fn (string $eventName): string => ucfirst($eventName)." fee package \"{$this->name}\".");
    }
}
