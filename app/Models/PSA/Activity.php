<?php

namespace App\Models\PSA;

use App\Models\Setting\User;
use App\Traits\Blameable;
use App\Traits\UUIDAsPrimaryKey;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * @property string $id
 * @property string $date
 * @property string $type
 * @property string $number
 * @property string $agent_id
 * @property string $customer_id
 * @property string $product_id
 * @property string $sub_product_id
 * @property string $approved_by
 * @property string $approved_status
 * @property string $approved_date
 * @property string $approved_note
 * @property string $approved_2_by
 * @property string $approved_2_status
 * @property string $approved_2_date
 * @property string $approved_2_note
 * @property string $created_by
 * @property string $updated_by
 */

class Activity extends Model
{
    use Blameable, UUIDAsPrimaryKey, LogsActivity;

    const FILE_PATH = 'uploads/activity/';

    const ACTIVITY_TYPES  = [
        'd' => 'Sales',
//        's' => 'Service',
//        'r' => 'Referral',
//        'c' => 'Cross Selling',
//        'u' => 'Upselling',
    ];

    protected $guarded = [
        'id'
    ];

    /** Approval level => column holding the superior picked for that level. */
    const APPROVER_COLUMNS = [1 => 'approver_id', 2 => 'approver_2_id', 3 => 'approver_3_id'];

    /**
     * Roles that may only approve a level assigned to someone else if they are that person.
     * Roles outside this list (Superadmin, Analis, etc.) are not restricted.
     */
    const APPROVER_RESTRICTED_ROLES = ['Atasan', 'Manager', 'Pemimpin Cabang', 'Pemimpin Departemen', 'Pemimpin Divisi'];

    /**
     * Limits the approval list. An activity with approvers goes to those approvers only,
     * the others keep following the agent's superior (Manager) or unit (Pemimpin Cabang).
     */
    public function scopeApprovableBy(Builder $query, User $user): Builder
    {
        $role = $user->role?->name;

        if (!in_array($role, self::APPROVER_RESTRICTED_ROLES, true)) {
            return $query;
        }

        return $query->where(function (Builder $query) use ($user, $role) {
            $query->where(fn (Builder $query) => $query->whereApprover($user->model_id))
                ->orWhere(function (Builder $query) use ($user, $role) {
                    foreach (self::APPROVER_COLUMNS as $column) {
                        $query->whereNull($column);
                    }

                    if ($role === 'Manager') {
                        $query->whereHas('agent', fn (Builder $query) => $query->where('leader_id', $user->model_id));
                    }

                    if ($role === 'Pemimpin Cabang') {
                        $query->whereHas('agent', fn (Builder $query) => $query->where('unit_id', $user->employee()?->unit_id));
                    }
                });
        });
    }

    /**
     * Activities where the employee is picked as approver on any level.
     */
    public function scopeWhereApprover(Builder $query, ?string $agentId): Builder
    {
        return $query->where(function (Builder $query) use ($agentId) {
            foreach (self::APPROVER_COLUMNS as $column) {
                $query->orWhere($column, $agentId ?? '');
            }
        });
    }

    public function canBeApprovedBy(User $user, int $level): bool
    {
        $approverId = $this->{self::APPROVER_COLUMNS[$level]};

        if (empty($approverId) || !in_array($user->role?->name, self::APPROVER_RESTRICTED_ROLES, true)) {
            return true;
        }

        return $user->model_id === $approverId;
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(Agent::class, 'approver_id');
    }

    public function approver2(): BelongsTo
    {
        return $this->belongsTo(Agent::class, 'approver_2_id');
    }

    public function approver3(): BelongsTo
    {
        return $this->belongsTo(Agent::class, 'approver_3_id');
    }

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

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function subProduct(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function details(): HasMany
    {
        return $this->hasMany(ActivityDetail::class);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logUnguarded()->logOnlyDirty();
    }
}
