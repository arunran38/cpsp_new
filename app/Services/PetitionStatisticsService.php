<?php

namespace App\Services;

use App\Models\Petition;
use App\Models\Seat;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Single Source of Truth for all petition counts, seat-wise aggregations,
 * creator-wise aggregations, dashboard metrics, and report summaries.
 */
class PetitionStatisticsService
{
    /**
     * Build a base Petition query scoped by user clearance, included seat IDs,
     * origin, creator, and unified date range.
     *
     * @param array{
     *     origin?: string,
     *     creator_id?: int|string|null,
     *     date_from?: string|null,
     *     date_to?: string|null,
     *     seat_ids?: array<int>|null
     * } $filters
     */
    public function buildFilteredQuery(?User $user, array $filters = []): Builder
    {
        $query = Petition::query()->excludeTSectionIfNotAuthorized($user);

        if (isset($filters['seat_ids'])) {
            $seatIds = $filters['seat_ids'];
            if (empty($seatIds)) {
                $query->whereRaw('1 = 0');
            } else {
                $query->whereIn('petitions.seat_id', $seatIds);
            }
        }

        $origin = $filters['origin'] ?? 'all';
        if (in_array($origin, ['inward', 'direct', 'all'], true)) {
            $query->applyOriginFilter($origin);
        }

        if (!empty($filters['creator_id'])) {
            $query->where('petitions.user_id', (int) $filters['creator_id']);
        }

        $dateFrom = $filters['date_from'] ?? null;
        $dateTo = $filters['date_to'] ?? null;
        if ($dateFrom || $dateTo) {
            $query->applyDateRange($dateFrom, $dateTo);
        }

        return $query;
    }

    /**
     * Join only the latest non-deleted decision per petition so breakdown counts
     * never duplicate rows when multiple decision records exist.
     */
    public function joinLatestDecision(Builder $query): Builder
    {
        return $query->leftJoin('decisions as latest_decision', function ($join) {
            $join->on('latest_decision.decision_id', '=', DB::raw('(
                SELECT d.decision_id
                FROM decisions d
                WHERE d.petition_id = petitions.petition_id
                  AND d.deleted_at IS NULL
                ORDER BY d.decision_id DESC
                LIMIT 1
            )'));
        });
    }

    /**
     * Canonical SQL select expressions for petition counts (identical across all reports).
     */
    private function getAggregateSelectRaw(bool $includeDecisionBreakdown = true): string
    {
        $active = "petitions.is_returned_to_inward = 0 AND petitions.status != '" . Petition::STATUS_DUPLICATE . "'";
        $finalStatuses = implode("', '", Petition::FINAL_DECISION_STATUSES);

        $sql = "
            COUNT(DISTINCT CASE WHEN {$active} THEN petitions.petition_id END) as total_count,
            COUNT(DISTINCT CASE WHEN {$active} AND petitions.is_cpsp_processed = 0 THEN petitions.petition_id END) as pending_count,
            COUNT(DISTINCT CASE WHEN {$active} AND petitions.is_cpsp_processed = 1 THEN petitions.petition_id END) as processed_count,
            COUNT(DISTINCT CASE WHEN {$active} AND petitions.status = '" . Petition::STATUS_RECEIVED . "' AND petitions.is_cpsp_processed = 1 THEN petitions.petition_id END) as received_count,
            COUNT(DISTINCT CASE WHEN {$active} AND petitions.status = '" . Petition::STATUS_FORWARDED . "' THEN petitions.petition_id END) as forwarded_count,
            COUNT(DISTINCT CASE WHEN {$active} AND petitions.status = '" . Petition::STATUS_VR_RECEIVED . "' THEN petitions.petition_id END) as vr_received_count,
            COUNT(DISTINCT CASE WHEN {$active} AND petitions.status IN ('{$finalStatuses}') THEN petitions.petition_id END) as decisions_count,
            COUNT(DISTINCT CASE WHEN petitions.is_returned_to_inward = 0 AND petitions.status = '" . Petition::STATUS_DUPLICATE . "' THEN petitions.petition_id END) as duplicates_count,
            COUNT(DISTINCT CASE WHEN petitions.is_returned_to_inward = 1 THEN petitions.petition_id END) as returned_count
        ";

        if ($includeDecisionBreakdown) {
            $inFinal = "{$active} AND petitions.status IN ('{$finalStatuses}')";
            $sql .= ",
                COUNT(DISTINCT CASE WHEN {$inFinal} AND latest_decision.final_decision = 'VC' THEN petitions.petition_id END) as decisions_vc_count,
                COUNT(DISTINCT CASE WHEN {$inFinal} AND latest_decision.final_decision = 'VE' THEN petitions.petition_id END) as decisions_ve_count,
                COUNT(DISTINCT CASE WHEN {$inFinal} AND latest_decision.final_decision = 'PE' THEN petitions.petition_id END) as decisions_pe_count,
                COUNT(DISTINCT CASE WHEN {$inFinal} AND latest_decision.final_decision = 'SC' THEN petitions.petition_id END) as decisions_sc_count,
                COUNT(DISTINCT CASE WHEN {$inFinal} AND latest_decision.final_decision IN ('CV', 'CS') THEN petitions.petition_id END) as decisions_cv_count,
                COUNT(DISTINCT CASE WHEN {$inFinal} AND (latest_decision.final_decision IN ('IV', 'Internal Vigilance', 'Internal_Vigilance') OR (latest_decision.final_decision IS NULL AND petitions.status = '" . Petition::STATUS_INTERNAL_VIGILANCE . "')) THEN petitions.petition_id END) as decisions_iv_count,
                COUNT(DISTINCT CASE WHEN {$inFinal} AND latest_decision.final_decision = 'ICell' THEN petitions.petition_id END) as decisions_icell_count,
                COUNT(DISTINCT CASE WHEN {$inFinal} AND (latest_decision.final_decision = 'Closed' OR (latest_decision.final_decision IS NULL AND petitions.status IN ('" . Petition::STATUS_CLOSED . "', '" . Petition::STATUS_CLOSED_BY_GOVT . "'))) THEN petitions.petition_id END) as decisions_closed_count,
                COUNT(DISTINCT CASE WHEN {$inFinal} AND (latest_decision.final_decision = 'Sent to Govt' OR (latest_decision.final_decision IS NULL AND petitions.status = '" . Petition::STATUS_SENT_TO_GOVT . "')) THEN petitions.petition_id END) as decisions_sent_count,
                COUNT(DISTINCT CASE WHEN {$inFinal} AND (latest_decision.final_decision = 'Sent to SPC' OR (latest_decision.final_decision IS NULL AND petitions.status = '" . Petition::STATUS_SENT_TO_SPC . "')) THEN petitions.petition_id END) as decisions_sent_to_spc_count
            ";
        }

        return $sql;
    }

    /**
     * Compute seat-wise statistics and grand totals using the single source of truth.
     * Also hydrates the Seat models with diagnostic properties so all views and exports
     * read identical values.
     *
     * @param Collection<int, Seat> $seats
     * @return array{
     *     seats: Collection<int, Seat>,
     *     seatStats: array<int, array<string, mixed>>,
     *     summaryTotals: array<string, int>
     * }
     */
    public function getSeatStatistics(Collection $seats, ?User $user, array $filters = []): array
    {
        $includedSeatIds = $seats->pluck('seat_id')->all();
        $baseQuery = $this->buildFilteredQuery($user, array_merge($filters, [
            'seat_ids' => $includedSeatIds,
        ]));

        $aggQuery = $this->joinLatestDecision(clone $baseQuery);
        $statsBySeat = $aggQuery
            ->selectRaw('petitions.seat_id, ' . $this->getAggregateSelectRaw(true))
            ->whereNotNull('petitions.seat_id')
            ->groupBy('petitions.seat_id')
            ->get()
            ->keyBy('seat_id');

        $seatStats = [];
        $totals = [
            'total' => 0,
            'totalSent' => 0,
            'pending' => 0,
            'inward_pending' => 0,
            'processed' => 0,
            'duplicates' => 0,
            'returned' => 0,
            'received' => 0,
            'forwarded' => 0,
            'vrs' => 0,
            'decisions' => 0,
            'decisions_vc' => 0,
            'decisions_ve' => 0,
            'decisions_pe' => 0,
            'decisions_sc' => 0,
            'decisions_cv' => 0,
            'decisions_iv' => 0,
            'decisions_icell' => 0,
            'decisions_closed' => 0,
            'decisions_sent' => 0,
            'decisions_sent_to_spc' => 0,
        ];

        foreach ($seats as $seat) {
            $row = $statsBySeat->get($seat->seat_id);

            $total = (int) ($row->total_count ?? 0);
            $pending = (int) ($row->pending_count ?? 0);
            $processed = (int) ($row->processed_count ?? 0);
            $duplicates = (int) ($row->duplicates_count ?? 0);
            $returned = (int) ($row->returned_count ?? 0);
            $received = (int) ($row->received_count ?? 0);
            $forwarded = (int) ($row->forwarded_count ?? 0);
            $vrs = (int) ($row->vr_received_count ?? 0);
            $decisions = (int) ($row->decisions_count ?? 0);

            $vc = (int) ($row->decisions_vc_count ?? 0);
            $ve = (int) ($row->decisions_ve_count ?? 0);
            $pe = (int) ($row->decisions_pe_count ?? 0);
            $sc = (int) ($row->decisions_sc_count ?? 0);
            $cv = (int) ($row->decisions_cv_count ?? 0);
            $iv = (int) ($row->decisions_iv_count ?? 0);
            $icell = (int) ($row->decisions_icell_count ?? 0);
            $closed = (int) ($row->decisions_closed_count ?? 0);
            $sentGovt = (int) ($row->decisions_sent_count ?? 0);
            $sentSpc = (int) ($row->decisions_sent_to_spc_count ?? 0);

            // Hydrate Seat model attributes for Diagnostics view & Excel export
            $seat->setAttribute('petitions_all_count', $total);
            $seat->setAttribute('inward_pending_count', $pending);
            $seat->setAttribute('petitions_processed_count', $processed);
            $seat->setAttribute('duplicates_count', $duplicates);
            $seat->setAttribute('returned_count', $returned);
            $seat->setAttribute('petitions_received_count', $received);
            $seat->setAttribute('forwardings_out_count', $forwarded);
            $seat->setAttribute('vr_received_count', $vrs);
            $seat->setAttribute('decisions_made_count', $decisions);
            $seat->setAttribute('decisions_vc_count', $vc);
            $seat->setAttribute('decisions_ve_count', $ve);
            $seat->setAttribute('decisions_pe_count', $pe);
            $seat->setAttribute('decisions_sc_count', $sc);
            $seat->setAttribute('decisions_cv_count', $cv);
            $seat->setAttribute('decisions_internal_vigilance_count', $iv);
            $seat->setAttribute('decisions_icell_count', $icell);
            $seat->setAttribute('decisions_closed_count', $closed);
            $seat->setAttribute('decisions_sent_count', $sentGovt);
            $seat->setAttribute('decisions_sent_to_spc_count', $sentSpc);

            $seatStats[] = [
                'seat_id' => $seat->seat_id,
                'seat_name' => $seat->seat_name,
                'occupant' => $seat->activeAssignment?->user?->name ?? 'Vacant',
                'total' => $total,
                'total_sent' => $total,
                'pending' => $pending,
                'processed' => $processed,
                'duplicates' => $duplicates,
                'returned' => $returned,
                'received' => $received,
                'forwarded' => $forwarded,
                'vrs' => $vrs,
                'decisions' => $decisions,
            ];

            $totals['total'] += $total;
            $totals['totalSent'] += $total;
            $totals['pending'] += $pending;
            $totals['inward_pending'] += $pending;
            $totals['processed'] += $processed;
            $totals['duplicates'] += $duplicates;
            $totals['returned'] += $returned;
            $totals['received'] += $received;
            $totals['forwarded'] += $forwarded;
            $totals['vrs'] += $vrs;
            $totals['decisions'] += $decisions;
            $totals['decisions_vc'] += $vc;
            $totals['decisions_ve'] += $ve;
            $totals['decisions_pe'] += $pe;
            $totals['decisions_sc'] += $sc;
            $totals['decisions_cv'] += $cv;
            $totals['decisions_iv'] += $iv;
            $totals['decisions_icell'] += $icell;
            $totals['decisions_closed'] += $closed;
            $totals['decisions_sent'] += $sentGovt;
            $totals['decisions_sent_to_spc'] += $sentSpc;
        }

        return [
            'seats' => $seats,
            'seatStats' => $seatStats,
            'summaryTotals' => $totals,
        ];
    }

    /**
     * Compute creator-wise statistics using the exact same SQL aggregation logic.
     *
     * @return array{
     *     creatorStats: array<int, array<string, mixed>>,
     *     creatorSummaryTotals: array<string, int>
     * }
     */
    public function getCreatorStatistics(
        Collection $creators,
        ?User $user,
        array $filters = [],
        ?User $targetCreatorUser = null
    ): array {
        $baseQuery = $this->buildFilteredQuery($user, $filters);

        $statsByCreator = (clone $baseQuery)
            ->selectRaw('petitions.user_id, ' . $this->getAggregateSelectRaw(false))
            ->whereNotNull('petitions.user_id')
            ->groupBy('petitions.user_id')
            ->get()
            ->keyBy('user_id');

        $creatorStats = [];
        $totalCreatedSum = 0;
        $totalProcessedSum = 0;
        $totalPendingSum = 0;
        $totalDuplicatesSum = 0;

        if ($targetCreatorUser) {
            $userList = collect([$targetCreatorUser]);
        } else {
            $additionalUserIds = $statsByCreator->keys()->diff($creators->pluck('user_id'));
            $additionalUsers = $additionalUserIds->isNotEmpty()
                ? User::withTrashed()->with(['seatUsers.seat.roles', 'roles'])->whereIn('user_id', $additionalUserIds)->get()
                : collect();

            $userList = $creators->concat($additionalUsers);
        }

        $processedUserIds = [];

        foreach ($userList as $cUser) {
            $userId = (int) $cUser->user_id;
            if (isset($processedUserIds[$userId])) {
                continue;
            }
            $processedUserIds[$userId] = true;

            $data = $statsByCreator->get($userId);
            $totalCreated = (int) ($data->total_count ?? 0);
            $processed = (int) ($data->processed_count ?? 0);
            $pending = (int) ($data->pending_count ?? 0);
            $duplicates = (int) ($data->duplicates_count ?? 0);

            if (!$targetCreatorUser && $totalCreated === 0 && $duplicates === 0) {
                continue;
            }

            $activeSeat = $cUser->seatUsers
                ?->where('is_active', true)
                ->first(fn($su) => $su->seat !== null)
                ?->seat;

            $seatName = $activeSeat ? $activeSeat->seat_name : null;

            $section = 'Inward Section';
            if ($seatName) {
                if (stripos($seatName, 'CPSP') !== false) {
                    $section = 'CPSP';
                } elseif (
                    stripos($seatName, 'T-Section') !== false ||
                    stripos($seatName, 'T Section') !== false ||
                    stripos($seatName, 'T-') === 0 ||
                    stripos($seatName, 'T1') === 0 ||
                    stripos($seatName, 'T2') === 0 ||
                    stripos($seatName, 'T3') === 0
                ) {
                    $section = 'T-Section';
                } elseif (stripos($seatName, 'Inward') !== false) {
                    $section = 'Inward Section';
                } else {
                    $section = $seatName;
                }
            }

            $creatorStats[] = [
                'user_id' => $userId,
                'name' => $cUser->name,
                'display_name' => $cUser->inward_display_name ?? ($seatName ? "{$cUser->name} ({$seatName})" : $cUser->name),
                'designation' => $cUser->designation ?? 'Staff',
                'seat_name' => $seatName ?? 'Not Assigned',
                'section' => $section,
                'pen' => $cUser->pen,
                'total_created' => $totalCreated,
                'processed' => $processed,
                'pending' => $pending,
                'duplicates' => $duplicates,
            ];

            $totalCreatedSum += $totalCreated;
            $totalProcessedSum += $processed;
            $totalPendingSum += $pending;
            $totalDuplicatesSum += $duplicates;
        }

        $missingIds = $statsByCreator->keys()->diff(array_keys($processedUserIds));
        foreach ($missingIds as $mId) {
            $data = $statsByCreator->get($mId);
            $totalCreated = (int) ($data->total_count ?? 0);
            $processed = (int) ($data->processed_count ?? 0);
            $pending = (int) ($data->pending_count ?? 0);
            $duplicates = (int) ($data->duplicates_count ?? 0);

            if ($totalCreated === 0 && $duplicates === 0) {
                continue;
            }

            $creatorStats[] = [
                'user_id' => (int) $mId,
                'name' => "User #{$mId}",
                'display_name' => "User #{$mId}",
                'designation' => 'Staff',
                'seat_name' => 'Not Assigned',
                'section' => 'Inward Section',
                'pen' => null,
                'total_created' => $totalCreated,
                'processed' => $processed,
                'pending' => $pending,
                'duplicates' => $duplicates,
            ];

            $totalCreatedSum += $totalCreated;
            $totalProcessedSum += $processed;
            $totalPendingSum += $pending;
            $totalDuplicatesSum += $duplicates;
        }

        usort($creatorStats, function ($a, $b) {
            if ($b['total_created'] === $a['total_created']) {
                return strcasecmp($a['name'], $b['name']);
            }
            return $b['total_created'] <=> $a['total_created'];
        });

        return [
            'creatorStats' => $creatorStats,
            'creatorSummaryTotals' => [
                'totalCreated' => $totalCreatedSum,
                'processed' => $totalProcessedSum,
                'pending' => $totalPendingSum,
                'duplicates' => $totalDuplicatesSum,
            ],
        ];
    }

    /**
     * Compute unified dashboard metrics using the single source of truth SQL logic.
     *
     * @return array{
     *     total_petitions: int,
     *     total_inward_petitions: int,
     *     processed: int,
     *     unprocessed: int,
     *     duplicates: int,
     *     forwarded: int,
     *     vr_reports: int,
     *     decisions: int,
     *     today_inward: int,
     *     transferred_to_desks: int,
     *     returned_to_inward: int
     * }
     */
    public function getDashboardMetrics(Builder $baseQuery): array
    {
        $active = "petitions.is_returned_to_inward = 0 AND petitions.status != '" . Petition::STATUS_DUPLICATE . "'";
        $finalStatuses = implode("', '", Petition::FINAL_DECISION_STATUSES);
        $todayStr = now()->toDateString();
        $todayStart = now()->startOfDay()->toDateTimeString();

        $metrics = (clone $baseQuery)->selectRaw("
            COUNT(DISTINCT CASE WHEN {$active} THEN petitions.petition_id END) as desk_total_petitions,
            COUNT(DISTINCT CASE WHEN petitions.status != '" . Petition::STATUS_DUPLICATE . "' THEN petitions.petition_id END) as total_inward_petitions,
            COUNT(DISTINCT CASE WHEN {$active} AND petitions.is_cpsp_processed = 1 THEN petitions.petition_id END) as processed,
            COUNT(DISTINCT CASE WHEN {$active} AND petitions.is_cpsp_processed = 0 THEN petitions.petition_id END) as unprocessed,
            COUNT(DISTINCT CASE WHEN petitions.is_returned_to_inward = 0 AND petitions.status = '" . Petition::STATUS_DUPLICATE . "' THEN petitions.petition_id END) as duplicates,
            COUNT(DISTINCT CASE WHEN {$active} AND petitions.status = '" . Petition::STATUS_FORWARDED . "' THEN petitions.petition_id END) as forwarded,
            COUNT(DISTINCT CASE WHEN {$active} AND petitions.status = '" . Petition::STATUS_VR_RECEIVED . "' THEN petitions.petition_id END) as vr_reports,
            COUNT(DISTINCT CASE WHEN {$active} AND petitions.status IN ('{$finalStatuses}') THEN petitions.petition_id END) as decisions,
            COUNT(DISTINCT CASE WHEN petitions.status != '" . Petition::STATUS_DUPLICATE . "' AND (DATE(petitions.date_of_petition_received) = ? OR (petitions.date_of_petition_received IS NULL AND petitions.created_at >= ?)) THEN petitions.petition_id END) as today_inward,
            COUNT(DISTINCT CASE WHEN {$active} AND petitions.seat_id IS NOT NULL THEN petitions.petition_id END) as transferred_to_desks,
            COUNT(DISTINCT CASE WHEN petitions.is_returned_to_inward = 1 THEN petitions.petition_id END) as returned_to_inward
        ", [$todayStr, $todayStart])->first();

        return [
            'total_petitions' => (int) ($metrics->desk_total_petitions ?? 0),
            'total_inward_petitions' => (int) ($metrics->total_inward_petitions ?? 0),
            'processed' => (int) ($metrics->processed ?? 0),
            'unprocessed' => (int) ($metrics->unprocessed ?? 0),
            'duplicates' => (int) ($metrics->duplicates ?? 0),
            'forwarded' => (int) ($metrics->forwarded ?? 0),
            'vr_reports' => (int) ($metrics->vr_reports ?? 0),
            'decisions' => (int) ($metrics->decisions ?? 0),
            'today_inward' => (int) ($metrics->today_inward ?? 0),
            'transferred_to_desks' => (int) ($metrics->transferred_to_desks ?? 0),
            'returned_to_inward' => (int) ($metrics->returned_to_inward ?? 0),
        ];
    }

    /**
     * Compute unified tab counts for the Petition Index view.
     *
     * @return array{inward: int, all: int, received: int, forwarded: int, vrs: int, decisions: int}
     */
    public function getUnifiedTabCounts(Builder $scopedQuery, ?array $tSectionRestrictedSeatIds = null): array
    {
        $active = "petitions.is_returned_to_inward = 0 AND petitions.status != '" . Petition::STATUS_DUPLICATE . "'";
        $finalStatuses = implode("', '", Petition::FINAL_DECISION_STATUSES);

        $seatGuard = '';
        if (!empty($tSectionRestrictedSeatIds)) {
            $tSeatsList = implode(',', array_map('intval', $tSectionRestrictedSeatIds));
            $seatGuard = " AND petitions.seat_id IN ({$tSeatsList})";
        }

        $stats = $scopedQuery->selectRaw("
            COUNT(DISTINCT CASE WHEN {$active} AND petitions.is_cpsp_processed = 0 {$seatGuard} THEN petitions.petition_id END) as inward,
            COUNT(DISTINCT CASE WHEN {$active} AND petitions.is_cpsp_processed = 1 {$seatGuard} THEN petitions.petition_id END) as all_count,
            COUNT(DISTINCT CASE WHEN {$active} AND petitions.status = ? AND petitions.is_cpsp_processed = 1 {$seatGuard} THEN petitions.petition_id END) as received,
            COUNT(DISTINCT CASE WHEN {$active} AND petitions.status = ? {$seatGuard} THEN petitions.petition_id END) as forwarded,
            COUNT(DISTINCT CASE WHEN {$active} AND petitions.status = ? {$seatGuard} THEN petitions.petition_id END) as vrs,
            COUNT(DISTINCT CASE WHEN {$active} AND petitions.status IN ('{$finalStatuses}') {$seatGuard} THEN petitions.petition_id END) as decisions
        ", [
            Petition::STATUS_RECEIVED,
            Petition::STATUS_FORWARDED,
            Petition::STATUS_VR_RECEIVED,
        ])->first();

        return [
            'inward' => (int) ($stats->inward ?? 0),
            'all' => (int) ($stats->all_count ?? 0),
            'received' => (int) ($stats->received ?? 0),
            'forwarded' => (int) ($stats->forwarded ?? 0),
            'vrs' => (int) ($stats->vrs ?? 0),
            'decisions' => (int) ($stats->decisions ?? 0),
        ];
    }

    /**
     * Get eligible petition creators with formatted display names based on origin and clearance.
     *
     * @param array<int> $inwardSeatIds
     */
    public function getEligibleCreators(array $inwardSeatIds, string $origin = 'inward', ?User $user = null): EloquentCollection
    {
        $query = User::query()->with(['seatUsers.seat.roles', 'roles']);

        if ($origin === 'direct') {
            $query->where(function ($q) use ($inwardSeatIds) {
                $q->whereHas('petitions', function ($pq) {
                    $pq->whereNot(fn($sub) => $sub->originatedFromInward());
                })->orWhereHas('seatUsers', function ($su) use ($inwardSeatIds) {
                    $su->where('is_active', true)
                       ->whereNotIn('seat_id', $inwardSeatIds);
                });
            });
        } elseif ($origin === 'all') {
            $query->where(function ($q) {
                $q->whereHas('petitions')
                  ->orWhereHas('roles', fn($r) => $r->whereIn('name', ['inward', 'Inward', 'cpsp', 'CPSP', 'T Section', 't section']))
                  ->orWhereHas('seatUsers', fn($su) => $su->where('is_active', true));
            });
        } else {
            $query->where(function ($q) use ($inwardSeatIds) {
                $q->whereHas('roles', fn($r) => $r->whereIn('name', ['inward', 'Inward']))
                  ->orWhereHas('seatUsers', function ($su) use ($inwardSeatIds) {
                      $su->where('is_active', true)
                         ->where(function ($sQuery) use ($inwardSeatIds) {
                             $sQuery->whereIn('seat_id', $inwardSeatIds)
                                    ->orWhereHas('seat', function ($s) {
                                        $s->where('seat_name', 'like', '%Inward%');
                                    });
                         });
                  })
                  ->orWhereHas('petitions', function ($pq) {
                      $pq->originatedFromInward();
                  });
            });
        }

        $query->whereDoesntHave('seatUsers', function ($su) {
            $su->where('is_active', true)
               ->whereHas('seat', function ($s) {
                   $s->where(function ($sq) {
                       $sq->where('seat_name', 'like', '%Director%')
                          ->orWhere('seat_name', 'like', 'SS %')
                          ->orWhere('seat_name', 'like', '%SS CPSP%')
                          ->orWhere('seat_name', 'like', '%Superintendent%');
                   });
               });
        });

        $canAccessTSection = $user && ($user->canAccessTSection() || $user->hasRole(['Developer', 'developer', 'super admin', 'Super Admin']));
        if (!$canAccessTSection) {
            $query->whereDoesntHave('seatUsers', function ($su) {
                $su->where('is_active', true)
                   ->whereHas('seat', function ($s) {
                       $s->where(function ($sq) {
                           $sq->where('seat_name', 'like', '%T-%')
                              ->orWhere('seat_name', 'like', 'T1%')
                              ->orWhere('seat_name', 'like', 'T2%')
                              ->orWhere('seat_name', 'like', 'T3%')
                              ->orWhere('seat_name', 'like', '%T Section%')
                              ->orWhere('seat_name', 'like', '%T-Section%');
                       });
                   });
            });
        }

        $creators = $query->orderBy('name')->get();

        foreach ($creators as $creator) {
            $activeSeat = $creator->seatUsers
                ->where('is_active', true)
                ->first(fn($su) => $su->seat !== null)?->seat;

            if ($activeSeat) {
                $rawSeatName = strtoupper(trim($activeSeat->seat_name));
                $designation = preg_replace('/^(INWARD)\s*(\d+)$/i', '$1 $2', $rawSeatName);
            } else {
                $petitionSeat = Petition::where('user_id', $creator->user_id)
                    ->with('createdBySeat')
                    ->first()?->createdBySeat;
                $designation = $petitionSeat ? strtoupper(trim($petitionSeat->seat_name)) : ($origin === 'inward' ? 'INWARD' : 'Staff');
            }

            $creator->inward_display_name = "{$creator->name} ({$designation})";
        }

        return $creators;
    }
}
