<?php

namespace App\Models;

use App\Traits\BelongsToBranch;
use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Member extends Model
{
    use BelongsToBranch, BelongsToTenant, HasFactory, SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'branch_id',
        'lead_id',
        'trainer_id',
        'user_id',
        'member_code',
        'first_name',
        'last_name',
        'email',
        'phone',
        'gender',
        'dob',
        'photo_path',
        'address',
        'emergency_contact_name',
        'emergency_contact_phone',
        'join_date',
        'status',
        'biometric_access_blocked',
        'notes',
        'qr_code_token',
        'metadata',
    ];

    protected $casts = [
        'dob' => 'date',
        'join_date' => 'date',
        'biometric_access_blocked' => 'boolean',
        'metadata' => 'array',
    ];

    public function getFullNameAttribute(): string
    {
        return trim("{$this->first_name} {$this->last_name}");
    }

    public function getNameAttribute(): string
    {
        return $this->full_name ?: ($this->phone ?? 'Member');
    }

    public function getAvatarUrlAttribute(): ?string
    {
        if (empty($this->photo_path)) {
            return null;
        }

        if (str_starts_with($this->photo_path, 'http://') || str_starts_with($this->photo_path, 'https://')) {
            return $this->photo_path;
        }

        return asset('storage/' . $this->photo_path);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function assignedTrainer(): BelongsTo
    {
        return $this->belongsTo(Trainer::class, 'trainer_id');
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class, 'lead_id');
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }

    public function memberPtPackages(): HasMany
    {
        return $this->hasMany(MemberPtPackage::class);
    }

    public function ptSessions(): HasMany
    {
        return $this->hasMany(PtSession::class);
    }

    public function latestMembership(): HasOne
    {
        return $this->hasOne(Membership::class)->latestOfMany('created_at');
    }

    public function activeMembership(): HasOne
    {
        return $this->hasOne(Membership::class)
            ->where('status', 'ACTIVE')
            ->where('start_date', '<=', now()->toDateString())
            ->where('end_date', '>=', now()->toDateString())
            ->latestOfMany();
    }

    public function payments(): HasMany
    {
        return $this->hasMany(MemberPayment::class);
    }

    public function attendance(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    public function attendances(): HasMany
    {
        return $this->attendance();
    }

    public function workoutPlans(): HasMany
    {
        return $this->hasMany(WorkoutPlan::class);
    }

    public function activeWorkoutPlan(): HasOne
    {
        return $this->hasOne(WorkoutPlan::class)
            ->ofMany(['id' => 'max'], fn ($query) => $query->where('workout_plans.is_template', false))
            ->where(fn ($query) => $query->whereNull('workout_plans.end_date')->orWhereDate('workout_plans.end_date', '>=', today()));
    }

    public function dietPlans(): HasMany
    {
        return $this->hasMany(DietPlan::class);
    }

    public function activeDietPlan(): HasOne
    {
        return $this->hasOne(DietPlan::class)
            ->ofMany(['id' => 'max'], fn ($query) => $query->where('diet_plans.is_template', false))
            ->where(fn ($query) => $query->whereNull('diet_plans.end_date')->orWhereDate('diet_plans.end_date', '>=', today()));
    }

    public function accessLogs(): HasMany
    {
        return $this->hasMany(AccessLog::class);
    }

    public function classBookings(): HasMany
    {
        return $this->hasMany(ClassBooking::class);
    }

    public function agreements(): HasMany
    {
        return $this->hasMany(MemberAgreement::class);
    }

    public function activeAgreement(): HasOne
    {
        return $this->hasOne(MemberAgreement::class)
            ->where('status', MemberAgreement::STATUS_COMPLETED)
            ->latestOfMany();
    }

    public function latestAgreement(): HasOne
    {
        return $this->hasOne(MemberAgreement::class)->latestOfMany();
    }

    public function serviceBookings(): HasMany
    {
        return $this->hasMany(GymServiceBooking::class);
    }

    public function isMembershipActive(): bool
    {
        return $this->status === 'ACTIVE' && $this->activeMembership()->exists();
    }

    /**
     * Determine whether this member should be restricted to the Membership Expired screen.
     */
    public function hasExpiredMembership(?Membership $latestMembership = null): bool
    {
        if (strtoupper((string) $this->status) === 'EXPIRED') {
            return true;
        }

        if ($this->activeMembership()->exists()) {
            return false;
        }

        $latest = $latestMembership ?? $this->memberships()->latest('end_date')->latest('id')->first();
        if (! $latest) {
            return false;
        }

        return strtoupper((string) $latest->status) === 'EXPIRED'
            || ($latest->end_date !== null && $latest->end_date->lt(today()));
    }

    /**
     * Shared validation rules for Body Measurement & BCA Report submissions.
     *
     * @return array<string, string>
     */
    public static function measurementValidationRules(bool $requireDate = true): array
    {
        return [
            'date' => ($requireDate ? 'required' : 'nullable').'|date',
            // Body Measurements (Anthropometry & Tape)
            'weight' => 'nullable|numeric|min:0|max:500',
            'height' => 'nullable|numeric|min:0|max:300',
            'neck' => 'nullable|numeric|min:0|max:100',
            'shoulders' => 'nullable|numeric|min:0|max:200',
            'chest' => 'nullable|numeric|min:0|max:200',
            'bicep' => 'nullable|numeric|min:0|max:100',
            'bicep_left' => 'nullable|numeric|min:0|max:100',
            'bicep_right' => 'nullable|numeric|min:0|max:100',
            'forearm' => 'nullable|numeric|min:0|max:100',
            'wrist' => 'nullable|numeric|min:0|max:60',
            'upper_abdomen' => 'nullable|numeric|min:0|max:200',
            'waist' => 'nullable|numeric|min:0|max:200',
            'lower_abdomen' => 'nullable|numeric|min:0|max:200',
            'hips' => 'nullable|numeric|min:0|max:200',
            'thighs' => 'nullable|numeric|min:0|max:150',
            'thigh_left' => 'nullable|numeric|min:0|max:150',
            'thigh_right' => 'nullable|numeric|min:0|max:150',
            'calves' => 'nullable|numeric|min:0|max:100',
            'ankle' => 'nullable|numeric|min:0|max:80',
            // BCA & BMI Report (Body Composition Analysis)
            'body_fat' => 'nullable|numeric|min:0|max:80',
            'visceral_fat' => 'nullable|numeric|min:0|max:60',
            'resting_metabolism' => 'nullable|numeric|min:0|max:10000',
            'bmi' => 'nullable|numeric|min:0|max:100',
            'body_age' => 'nullable|numeric|min:0|max:120',
            // Additional metrics & remarks
            'custom_metrics' => 'nullable|array',
            'notes' => 'nullable|string|max:500',
        ];
    }

    /**
     * Normalize, append, and sort a Body Measurement + BCA entry in metadata.
     *
     * @param  array<string, mixed>  $validated
     * @return array{entry: array<string, mixed>, measurements: array<int, array<string, mixed>>}
     */
    public function recordMeasurement(array $validated, string $loggedBy): array
    {
        $meta = $this->metadata ?? [];
        $measurements = is_array($meta['measurements'] ?? null) ? $meta['measurements'] : [];

        $customMetrics = [];
        if (! empty($validated['custom_metrics']) && is_array($validated['custom_metrics'])) {
            foreach ($validated['custom_metrics'] as $cm) {
                if (! empty($cm['name']) && isset($cm['value']) && $cm['value'] !== '') {
                    $customMetrics[] = [
                        'name' => trim((string) $cm['name']),
                        'value' => trim((string) $cm['value']),
                    ];
                }
            }
        }

        $weight = $validated['weight'] ?? null;
        $height = $validated['height'] ?? null;
        $bmi = $validated['bmi'] ?? null;

        if (($bmi === null || $bmi === '') && is_numeric($weight) && (float) $weight > 0 && is_numeric($height) && (float) $height > 50) {
            $bmi = round((float) $weight / pow((float) $height / 100, 2), 1);
        }

        $bicepFallback = $validated['bicep'] ?? $validated['bicep_left'] ?? $validated['bicep_right'] ?? null;
        $thighFallback = $validated['thighs'] ?? $validated['thigh_left'] ?? $validated['thigh_right'] ?? null;
        $entryDate = $validated['date'] ?? now()->toDateString();

        $entry = [
            'id' => uniqid(),
            'date' => $entryDate,
            'weight' => $weight,
            'height' => $height,
            'neck' => $validated['neck'] ?? null,
            'shoulders' => $validated['shoulders'] ?? null,
            'chest' => $validated['chest'] ?? null,
            'bicep' => $bicepFallback,
            'bicep_left' => $validated['bicep_left'] ?? null,
            'bicep_right' => $validated['bicep_right'] ?? null,
            'forearm' => $validated['forearm'] ?? null,
            'wrist' => $validated['wrist'] ?? null,
            'upper_abdomen' => $validated['upper_abdomen'] ?? null,
            'waist' => $validated['waist'] ?? null,
            'lower_abdomen' => $validated['lower_abdomen'] ?? null,
            'hips' => $validated['hips'] ?? null,
            'thighs' => $thighFallback,
            'thigh_left' => $validated['thigh_left'] ?? null,
            'thigh_right' => $validated['thigh_right'] ?? null,
            'calves' => $validated['calves'] ?? null,
            'ankle' => $validated['ankle'] ?? null,
            'body_fat' => $validated['body_fat'] ?? null,
            'visceral_fat' => $validated['visceral_fat'] ?? null,
            'resting_metabolism' => $validated['resting_metabolism'] ?? null,
            'bmi' => $bmi,
            'body_age' => $validated['body_age'] ?? null,
            'custom_metrics' => $customMetrics,
            'notes' => $validated['notes'] ?? null,
            'logged_by' => $loggedBy,
            'created_at' => now()->toDateTimeString(),
        ];

        array_unshift($measurements, $entry);

        usort($measurements, function (array $a, array $b): int {
            $dateCompare = strcmp($b['date'] ?? '', $a['date'] ?? '');
            if ($dateCompare !== 0) {
                return $dateCompare;
            }

            return strcmp($b['created_at'] ?? '', $a['created_at'] ?? '');
        });

        $measurements = array_slice($measurements, 0, 50);

        // Keep top-level member metrics synced with the chronologically latest entry.
        if (! empty($measurements[0]['weight'])) {
            $meta['weight'] = $measurements[0]['weight'];
        }
        if (! empty($measurements[0]['height'])) {
            $meta['height'] = $measurements[0]['height'];
            $meta['height_unit'] = 'cm';
        }

        $meta['measurements'] = $measurements;
        $this->metadata = $meta;
        $this->save();
        \Illuminate\Support\Facades\DB::afterCommit(function () use ($entry) {
            try {
                \App\Services\MemberAlerts::notify($this,'measurement','measurement:'.$entry['id'],
                    'Measurements updated','Your latest body measurement report is ready.','attendance');
            } catch (\Throwable $e) {
                report($e);
            }
        });

        return [
            'entry' => $entry,
            'measurements' => $measurements,
        ];
    }

    /**
     * Return measurement logs sorted chronologically newest-first.
     *
     * @return array<int, array<string, mixed>>
     */
    public function sortedMeasurements(): array
    {
        $measurements = $this->metadata['measurements'] ?? [];
        if (! is_array($measurements)) {
            return [];
        }

        usort($measurements, function (array $a, array $b): int {
            $dateCompare = strcmp($b['date'] ?? '', $a['date'] ?? '');
            if ($dateCompare !== 0) {
                return $dateCompare;
            }

            return strcmp($b['created_at'] ?? '', $a['created_at'] ?? '');
        });

        return array_values($measurements);
    }
}
