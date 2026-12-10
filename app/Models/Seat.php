<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Builder;
use Spatie\Permission\Traits\HasRoles;

class Seat extends Model
{
    use HasFactory, HasRoles;

    protected $guard_name = 'web'; // Required by Spatie for non-User models
    protected $primaryKey = 'seat_id';

    protected $fillable = [
        'seat_name',
        'is_active',
    ];

    /**
     * Relationship: Associated Units (Many-to-Many)
     */
    public function units(): BelongsToMany
    {
        return $this->belongsToMany(Unit::class, 'seat_unit', 'seat_id', 'unit_id');
    }

    /**
     * Relationship: User Assignments
     */
    public function seatUsers(): HasMany
    {
        return $this->hasMany(SeatUser::class, 'seat_id', 'seat_id');
    }

    /**
     * Relationship: Current Active Primary Assignment
     */
    public function activeAssignment(): HasOne
    {
        return $this->hasOne(SeatUser::class, 'seat_id', 'seat_id')
            ->where('is_active', true)
            ->where('is_additional', false);
    }

    /**
     * Relationship: All Current Active Assignments (Primary and Additional)
     */
    public function activeAssignments(): HasMany
    {
        return $this->hasMany(SeatUser::class, 'seat_id', 'seat_id')
            ->where('is_active', true)
            ->orderBy('is_additional', 'asc');
    }

    /**
     * Alias for activeAssignment occupant
     */
    public function occupant(): HasOne
    {
        return $this->activeAssignment()->withDefault();
    }

    /**
     * Relationship: Active petitions assigned to this seat (excluding duplicates and returned-to-inward).
     */
    public function petitionsReceived(): HasMany
    {
        return $this->hasMany(Petition::class, 'seat_id', 'seat_id')
            ->where('status', '!=', Petition::STATUS_DUPLICATE)
            ->where('is_returned_to_inward', false);
    }

    /**
     * Relationship: Duplicate petitions assigned to this seat.
     */
    public function duplicatePetitions(): HasMany
    {
        return $this->hasMany(Petition::class, 'seat_id', 'seat_id')
            ->where('status', Petition::STATUS_DUPLICATE)
            ->where('is_returned_to_inward', false);
    }

    /**
     * Relationship: Forwardings sent from this seat
     */
    public function forwardingsOut(): HasMany
    {
        return $this->hasMany(PetitionForwarding::class, 'from_seat_id', 'seat_id');
    }

    /**
     * Relationship: Decisions made by this seat
     */
    public function decisionsMade(): HasMany
    {
        return $this->hasMany(Decision::class, 'decided_by_seat_id', 'seat_id');
    }

    // --- Scopes ---

    /**
     * Scope: Operational seats filtered consistently by section ('all', 'cpsp', 't_section')
     * and T-Section clearance, excluding SS CPSP, Superintendent, and Inward seats.
     */
    public function scopeOperationalForSection(Builder $query, string $section = 'all', bool $canViewTSection = true): Builder
    {
        $tSeatIds = static::getTSectionSeatIds();

        $cpspConstraint = function (Builder $q) {
            $q->where(function (Builder $sq) {
                $sq->whereHas('roles', fn($r) => $r->whereIn('name', ['CPSP', 'cpsp']))
                   ->orWhereHas('activeAssignment.user.roles', fn($r) => $r->whereIn('name', ['CPSP', 'cpsp']))
                   ->orWhere('seat_name', 'like', 'CPSP%');
            })
            ->where('seat_name', 'not like', 'SS %')
            ->where('seat_name', 'not like', '%SS CPSP%')
            ->where('seat_name', 'not like', '%Superintendent%')
            ->whereDoesntHave('roles', fn($r) => $r->whereIn('name', [
                'SS CPSP', 'ss cpsp', 'Superintendent', 'superintendent', 'Inward', 'inward',
                'T Section', 't section', 'T-Section', 't-section',
            ]));
        };

        $tSectionConstraint = function (Builder $q) use ($tSeatIds) {
            if (!empty($tSeatIds)) {
                $q->whereIn('seat_id', $tSeatIds)
                  ->orWhere('seat_name', 'like', '%T Section%')
                  ->orWhere('seat_name', 'like', '%T-Section%')
                  ->orWhere('seat_name', 'like', 'T-%')
                  ->orWhere('seat_name', 'like', 'T1%')
                  ->orWhere('seat_name', 'like', 'T2%')
                  ->orWhere('seat_name', 'like', 'T3%')
                  ->orWhereHas('roles', fn($r) => $r->whereIn('name', [
                      'T Section', 't section', 'T-Section', 't-section',
                  ]));
            } else {
                $q->where('seat_name', 'like', '%T Section%')
                  ->orWhere('seat_name', 'like', '%T-Section%')
                  ->orWhere('seat_name', 'like', 'T-%')
                  ->orWhere('seat_name', 'like', 'T1%')
                  ->orWhere('seat_name', 'like', 'T2%')
                  ->orWhere('seat_name', 'like', 'T3%')
                  ->orWhereHas('roles', fn($r) => $r->whereIn('name', [
                      'T Section', 't section', 'T-Section', 't-section',
                  ]));
            }
        };

        $query->where('is_active', true)
            ->where('seat_name', 'not like', 'SS %')
            ->where('seat_name', 'not like', '%SS CPSP%')
            ->where('seat_name', 'not like', '%Superintendent%')
            ->whereDoesntHave('roles', fn($r) => $r->whereIn('name', [
                'SS CPSP', 'ss cpsp', 'Superintendent', 'superintendent', 'Inward', 'inward',
            ]));

        if ($section === 't_section' && $canViewTSection) {
            return $query->where($tSectionConstraint);
        }

        if ($section === 'all' && $canViewTSection) {
            return $query->where(function (Builder $q) use ($cpspConstraint, $tSectionConstraint) {
                $q->where($cpspConstraint)->orWhere($tSectionConstraint);
            });
        }

        return $query->where($cpspConstraint);
    }

    /**
     * Scope for Eager Loading Statistics with Counts
     */
    public function scopeWithStatistics(Builder $query, $from = null, $to = null): Builder
    {
        return $query->withCount([
            'petitionsReceived as petitions_all_count' => fn($q) => $this->filterDates($q, $from, $to),
            
            'petitionsReceived as inward_pending_count' => fn($q) => 
                $this->filterDates($q, $from, $to)
                    ->where('is_cpsp_processed', false),

            'petitionsReceived as petitions_processed_count' => fn($q) => 
                $this->filterDates($q, $from, $to)
                    ->where('is_cpsp_processed', true),

            'duplicatePetitions as duplicates_count' => fn($q) =>
                $this->filterDates($q, $from, $to),

            'petitionsReceived as petitions_received_count' => fn($q) => 
                $this->filterDates($q, $from, $to)->where('status', Petition::STATUS_RECEIVED)->where('is_cpsp_processed', true),
            
            'petitionsReceived as forwardings_out_count' => fn($q) => 
                $this->filterDates($q, $from, $to)
                    ->where('status', Petition::STATUS_FORWARDED),
            
            'petitionsReceived as vr_received_count' => fn($q) => 
                $this->filterDates($q, $from, $to)
                    ->where('status', Petition::STATUS_VR_RECEIVED),
            
            'petitionsReceived as decisions_made_count' => fn($q) => 
                $this->filterDates($q, $from, $to)
                    ->whereIn('status', Petition::FINAL_DECISION_STATUSES),

            // Final Decision Type Breakdown
            'petitionsReceived as decisions_vc_count' => fn($q) => $this->filterDecisionType($q, ['VC'], $from, $to),
            'petitionsReceived as decisions_ve_count' => fn($q) => $this->filterDecisionType($q, ['VE'], $from, $to),
            'petitionsReceived as decisions_pe_count' => fn($q) => $this->filterDecisionType($q, ['PE'], $from, $to),
            'petitionsReceived as decisions_sc_count' => fn($q) => $this->filterDecisionType($q, ['SC'], $from, $to),
            'petitionsReceived as decisions_cv_count' => fn($q) => $this->filterDecisionType($q, ['CV', 'CS'], $from, $to),
            'petitionsReceived as decisions_internal_vigilance_count' => fn($q) => $this->filterDecisionType($q, ['IV', 'Internal Vigilance', 'Internal_Vigilance'], $from, $to),
            'petitionsReceived as decisions_icell_count' => fn($q) => $this->filterDecisionType($q, ['ICell'], $from, $to),
            'petitionsReceived as decisions_closed_count' => fn($q) => $this->filterDecisionType($q, ['Closed'], $from, $to),
            'petitionsReceived as decisions_sent_count' => fn($q) => $this->filterDecisionType($q, ['Sent to Govt'], $from, $to),
            'petitionsReceived as decisions_sent_to_spc_count' => fn($q) => $this->filterDecisionType($q, ['Sent to SPC'], $from, $to),
        ]);
    }

    private function filterDates($query, $from, $to, $column = 'date_of_petition_received')
    {
        if (!$from && !$to) {
            return $query;
        }
        $fromStr = $from instanceof \Carbon\CarbonInterface ? $from->format('Y-m-d') : $from;
        $toStr = $to instanceof \Carbon\CarbonInterface ? $to->format('Y-m-d') : $to;
        return $query->applyDateRange($fromStr, $toStr);
    }

    private function filterDecisionType($query, array $types, $from, $to)
    {
        $this->filterDates($query, $from, $to);
        $query->whereIn('status', Petition::FINAL_DECISION_STATUSES);
        return $query->whereHas('decision', function($q) use ($types) {
            $q->whereIn('final_decision', $types);
        });
    }

    // --- Helpers ---

    public static function countVacant(): int
    {
        return self::where('is_active', true)
            ->whereDoesntHave('seatUsers', fn($q) => $q->where('is_active', true))
            ->count();
    }

    public static function getVacant(): \Illuminate\Database\Eloquent\Collection
    {
        return self::where('is_active', true)
            ->whereDoesntHave('seatUsers', fn($q) => $q->where('is_active', true))
            ->get();
    }

    /**
     * Check if this seat belongs to T-Section (Confidential / Secret Section).
     */
    public function isTSection(): bool
    {
        try {
            if ($this->hasRole(['T Section', 't section', 'T-Section', 't-section'])) {
                return true;
            }
        } catch (\Exception $e) { }

        $name = strtolower($this->seat_name ?? '');
        return str_contains($name, 't section') || 
               str_contains($name, 't-section') ||
               str_starts_with($name, 't-') ||
               (bool) preg_match('/^t\d+/i', $name);
    }

    /**
     * Get all seat IDs belonging to T-Section.
     */
    public static function getTSectionSeatIds(): array
    {
        return static::where(function ($q) {
            $q->whereHas('roles', function ($rq) {
                $rq->whereIn('name', ['T Section', 't section', 'T-Section', 't-section']);
            })
            ->orWhere('seat_name', 'like', '%T Section%')
            ->orWhere('seat_name', 'like', '%T-Section%')
            ->orWhere('seat_name', 'like', 'T-%')
            ->orWhere('seat_name', 'like', 'T1%')
            ->orWhere('seat_name', 'like', 'T2%')
            ->orWhere('seat_name', 'like', 'T3%');
        })
        ->pluck('seat_id')
        ->toArray();
    }

    /**
     * Scope a query to only include seats eligible for inward petition assignment (CPSP and T-Section, strictly excluding SS CPSP).
     */
    public function scopeEligibleForInward(Builder $query): Builder
    {
        return $query->where('is_active', true)
            ->where(function ($q) {
                $q->where(function ($cpspQ) {
                    $cpspQ->whereHas('roles', fn($rq) => $rq->whereIn('name', ['CPSP', 'cpsp']))
                          ->orWhereHas('activeAssignment.user.roles', fn($rq) => $rq->whereIn('name', ['CPSP', 'cpsp']))
                          ->orWhere('seat_name', 'like', 'CPSP%');
                })
                ->orWhere(function ($tQ) {
                    $tQ->whereHas('roles', fn($rq) => $rq->whereIn('name', ['T Section', 't section', 'T-Section', 't-section']))
                       ->orWhere('seat_name', 'like', '%T Section%')
                       ->orWhere('seat_name', 'like', '%T-Section%');
                });
            })
            ->where('seat_name', 'not like', 'SS %')
            ->where('seat_name', 'not like', '%SS CPSP%')
            ->where('seat_name', 'not like', '%Superintendent%')
            ->whereDoesntHave('roles', function ($rq) {
                $rq->whereIn('name', ['SS CPSP', 'ss cpsp', 'Superintendent', 'superintendent', 'Inward', 'inward']);
            });
    }

    /**
     * Alias for scopeEligibleForInward.
     */
    public function scopeEligibleForInwardTransfer(Builder $query): Builder
    {
        return $this->scopeEligibleForInward($query);
    }

    /**
     * Get IDs of all Inward seats.
     */
    public static function getInwardSeatIds(): array
    {
        return self::where(function ($q) {
            $q->where('seat_name', 'like', '%inward%')
              ->orWhere('seat_name', 'like', '%Inward%')
              ->orWhereHas('roles', fn($r) => $r->whereIn('name', ['inward', 'Inward', 'INWARD']));
        })->pluck('seat_id')->toArray();
    }

    /**
     * Check if this seat is an Inward seat.
     */
    public function isInward(): bool
    {
        return str_contains(strtolower($this->seat_name), 'inward') ||
            $this->hasRole(['inward', 'Inward', 'INWARD']);
    }

    /**
     * Parse seat name into sortable components for hierarchical ordering.
     * Groups temporary seats (e.g., 'CPSP 2 A', 'CPSP 2 B') immediately after their parent ('CPSP 2').
     * e.g., "CPSP 2 A" -> ["CPSP", 2, "A"]
     *
     * @return array{0: string, 1: int, 2: string}
     */
    public static function getSeatSortKey(string $seatName): array
    {
        if (preg_match('/^([^\d]+)\s*(\d+)(.*)$/i', trim($seatName), $matches)) {
            $prefix = strtoupper(trim($matches[1]));
            $mainNum = (int) $matches[2];
            $suffix = strtoupper(trim(preg_replace('/[\s\-\_\/]+/', ' ', $matches[3])));
            return [$prefix, $mainNum, $suffix];
        }

        return [strtoupper(trim($seatName)), 0, ''];
    }

    /**
     * Sort any collection or array of seats into natural hierarchical order:
     * CPSP 1, CPSP 2, CPSP 2 A, CPSP 2 B, CPSP 3...
     */
    public static function sortCollection($seats)
    {
        $collection = $seats instanceof \Illuminate\Support\Collection ? $seats : collect($seats);

        return $collection->sort(function ($a, $b) {
            $nameA = is_string($a) ? $a : ($a->seat_name ?? '');
            $nameB = is_string($b) ? $b : ($b->seat_name ?? '');

            $keyA = static::getSeatSortKey($nameA);
            $keyB = static::getSeatSortKey($nameB);

            if ($keyA[0] !== $keyB[0]) {
                return strcmp($keyA[0], $keyB[0]);
            }

            if ($keyA[1] !== $keyB[1]) {
                return $keyA[1] <=> $keyB[1];
            }

            return strcmp($keyA[2], $keyB[2]);
        })->values();
    }
}

