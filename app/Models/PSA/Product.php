<?php

namespace App\Models\PSA;

use App\Traits\Blameable;
use App\Traits\UUIDAsPrimaryKey;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * @property string $id
 * @property string $parent_id
 * @property string $name
 * @property string $description
 * @property string $order
 * @property string $icon
 * @property string $weight
 * @property string $type
 * @property string $status
 * @property string $created_by
 * @property string $updated_by
 */

class Product extends Model
{
    use Blameable, UUIDAsPrimaryKey, LogsActivity;

    protected $guarded = [
        'id',
    ];

    public function tapActivity(\Spatie\Activitylog\Models\Activity $activity, string $eventName)
    {
        $agent = new \Jenssegers\Agent\Agent();

        $activity->properties = $activity->properties->merge([
            'ip' => request()->ip(),
            'browser' => $agent->browser(),
            'device' => $agent->device(),
            'platform' => $agent->platform(),
            'user_agent' => $agent->getUserAgent(),
        ]);
    }

    const PRODUCT_TYPE = [
        'p' => 'Produk',
        'b' => 'Booster'
    ];

    const FILE_PATH = 'uploads/products/';

    /**
     * Products offered as a choice. Ids in $includeIds stay listed even when inactive,
     * so data that was already entered with them can still be opened.
     */
    public function scopeActive(Builder $query, array $includeIds = []): Builder
    {
        return $query->where(function (Builder $query) use ($includeIds) {
            $query->whereNull('status')
                ->orWhere('status', '!=', 'f')
                ->orWhereIn('id', array_filter($includeIds));
        });
    }

    public function isActive(): bool
    {
        return $this->status !== 'f';
    }

    public function parent()
    {
        return $this->belongsTo(Product::class, 'parent_id');
    }

    public function children()
    {
        return $this->hasMany(Product::class, 'parent_id');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logUnguarded()->logOnlyDirty();
    }
}
