<?php

namespace App\Models\PSA;

use App\Models\Setting\AppMasterData;
use App\Traits\Blameable;
use App\Traits\UUIDAsPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * @property string $id
 * @property string $name
 * @property string $nickname
 * @property string $employee_number
 * @property string $identity_number
 * @property string $birth_place
 * @property string $birth_date
 * @property string $phone_number
 * @property string $email
 * @property string $address
 * @property string $gender
 * @property string $status_id
 * @property string $type_id
 * @property string $rank_id
 * @property string $position_id
 * @property string $join_date
 * @property string $leave_date
 * @property string $identity_file
 * @property string $photo
 * @property string $activity_type
 * @property string $leader_id
 * @property string $unit_id
 * @property string $created_by
 * @property string $updated_by
 */

class Agent extends Model
{
    use Blameable, UUIDAsPrimaryKey, LogsActivity;

    protected $guarded = [
        'id',
    ];

    const FILE_PATH = 'uploads/agents/';

    /** Rank code (master PMPT) for managers and assistant managers. */
    const MANAGER_RANK_CODE = 'PMPT001';

    /** Rank code (master PMPT) for branch leaders; their activities name an approver. */
    const BRANCH_LEADER_RANK_CODE = 'PMPT004';

    /** Rank code (master PMPT) for division leaders, the people who can be picked as approver. */
    const DIVISION_LEADER_RANK_CODE = 'PMPT005';

    const ACTIVITY_TYPES = [
        'a' => 'Semua',
        'f' => 'Funding',
        'l' => 'Lending',
        's' => 'Syariah',
    ];

    /**
     * Branch leaders name their approvers on each activity.
     */
    public function choosesApprovers(): bool
    {
        return $this->rank?->code === self::BRANCH_LEADER_RANK_CODE;
    }

    /**
     * Division leaders who can approve this agent's activities, as [id => name].
     * Empty unless the agent is a branch leader.
     */
    public function approverOptions(): array
    {
        if (!$this->choosesApprovers()) {
            return [];
        }

        return self::whereHas('rank', fn ($query) => $query->where('code', self::DIVISION_LEADER_RANK_CODE))
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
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

    public function status(): BelongsTo
    {
        return $this->belongsTo(AppMasterData::class);
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(AppMasterData::class);
    }

    public function position(): BelongsTo
    {
        return $this->belongsTo(AppMasterData::class);
    }

    public function rank(): BelongsTo
    {
        return $this->belongsTo(AppMasterData::class);
    }

    public function leader(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(AppMasterData::class);
    }

    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logUnguarded()->logOnlyDirty();
    }
}
