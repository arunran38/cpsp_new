<?php

namespace App\Services;

use App\Models\Petition;
use App\Models\Address;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class DuplicateDetectionService
{
    private const MIN_RELEVANCE_SCORE = 50;

    private const IGNORED_GENERIC_NAMES = [
        'unknown', 'anonymous', 'anon', 'not known', 'notknown', 'not applicable',
        'na', 'n/a', 'nil', 'none', 'nothing', 'others', 'other', 'various',
        'public', 'general public', 'citizen', 'citizens', 'villagers', 'residents',
        'staff', 'officials', 'employees', 'test', 'abc', 'xyz',
    ];

    private const IGNORED_NAME_TOKENS = [
        'mr', 'mrs', 'ms', 'miss', 'shri', 'smt', 'sri', 'dr', 'adv', 'prof', 'rev',
        'kumar', 'kumari', 'nair', 'menon', 'pillai', 'kurup', 'varma', 'panicker',
        'iyer', 'sharma', 'singh', 'devi', 'das', 'raju', 'babu', 'lal',
        'officer', 'inspector', 'constable', 'secretary', 'director', 'clerk', 'tahsildar', 'village',
    ];

    private const IGNORED_TITLE_TOKENS = [
        'mr', 'mrs', 'ms', 'miss', 'shri', 'smt', 'sri', 'dr', 'adv', 'prof', 'rev',
    ];

    private const DESCRIPTION_STOP_WORDS = [
        'petition', 'complaint', 'allegation', 'allegations', 'against', 'regarding',
        'matter', 'subject', 'details', 'detailed', 'please', 'request', 'kindly',
        'madam', 'honourable', 'director', 'vigilance', 'anticorruption', 'bureau',
        'kerala', 'government', 'govt', 'state', 'department', 'office', 'officer',
        'officers', 'official', 'officials', 'police', 'station', 'district', 'village',
        'taluk', 'person', 'persons', 'people', 'there', 'their', 'they', 'them',
        'this', 'that', 'these', 'those', 'which', 'where', 'when', 'while', 'about',
        'under', 'through', 'before', 'after', 'between', 'during', 'would', 'could',
        'should', 'having', 'being', 'been', 'have', 'will', 'with', 'from', 'into',
        'over', 'also', 'only', 'some', 'such', 'other', 'others', 'necessary',
        'action', 'enquiry', 'inquiry', 'investigation', 'report', 'dated', 'date',
        'submitted', 'filed', 'received', 'forward', 'forwarded', 'unknown', 'anonymous',
        'accused', 'suspect', 'complainant', 'public', 'general', 'inward', 'none',
    ];

    private const ADDRESS_STOP_WORDS = [
        'house', 'home', 'road', 'street', 'lane', 'near', 'opposite', 'post', 'office',
        'kerala', 'india', 'pincode', 'district', 'taluk', 'village', 'unknown', 'none',
        'permanent', 'present', 'address', 'building', 'flat', 'floor',
    ];
    /**
     * Compute string similarity percentage (0 - 100) combining similar_text and normalized Levenshtein
     */
    public static function calculateSimilarity(string $str1, string $str2): float
    {
        $s1 = strtolower(trim($str1));
        $s2 = strtolower(trim($str2));

        if ($s1 === '' || $s2 === '') {
            return 0.0;
        }

        if ($s1 === $s2) {
            return 100.0;
        }

        similar_text($s1, $s2, $simPercent);

        $maxLen = max(strlen($s1), strlen($s2));
        if ($maxLen > 0 && function_exists('levenshtein') && $maxLen <= 255) {
            $lev = levenshtein($s1, $s2);
            $levPercent = max(0, (1 - ($lev / $maxLen)) * 100);
            return round(($simPercent * 0.6) + ($levPercent * 0.4), 1);
        }

        return round($simPercent, 1);
    }

    /**
     * Extract meaningful search tokens/words (>= 3 chars)
     */
    public static function extractTokens(string $name): array
    {
        // Split on spaces, commas, dots, hyphens
        $parts = preg_split('/[\s,\.\-_]+/', trim($name));
        $tokens = [];
        foreach ($parts as $p) {
            $cleaned = trim(preg_replace('/[^a-zA-Z0-9\x{0D00}-\x{0D7F}]/u', '', $p));
            if (mb_strlen($cleaned) >= 3) {
                $tokens[] = $cleaned;
            }
        }
        return array_unique($tokens);
    }

    /**
     * Check for potential duplicate petitions using multi-factor relevance scoring
     * (PEN/Phone/Email, Complainant, Suspect, Subject Keywords, District, Dept, Address)
     * and strict false-positive filtering.
     */
    public static function checkDuplicates(
        array $complainants,
        array $accused,
        ?string $description = null,
        ?string $nature = null,
        ?User $user = null,
        ?int $concernedDistrictId = null,
        ?int $excludePetitionId = null
    ): array {
        $user = $user ?? Auth::user();

        $cInput = self::extractPartyInput($complainants, false);
        $aInput = self::extractPartyInput($accused, true);
        $descKeywords = self::extractDescriptionKeywords($description, 12);
        $sqlKeywords = array_slice($descKeywords, 0, 5);
        $trimmedNature = $nature !== null ? trim($nature) : '';

        $allInputDistrictIds = array_values(array_unique(array_filter(array_merge(
            $concernedDistrictId ? [$concernedDistrictId] : [],
            $cInput['district_ids'],
            $aInput['district_ids']
        ))));
        $allInputPincodes = array_values(array_unique(array_merge(
            $cInput['pincodes'],
            $aInput['pincodes']
        )));

        $hasStrongId = !empty($cInput['norm_phones']) || !empty($cInput['emails'])
            || !empty($aInput['norm_phones']) || !empty($aInput['pens']);
        $hasBothPartyNames = !empty($cInput['name_entries']) && !empty($aInput['name_entries']);
        $hasDistrictContext = !empty($allInputDistrictIds) || !empty($allInputPincodes);
        $hasDeptContext = !empty($aInput['department_ids']) || !empty($aInput['designation_ids']);
        $hasOnePartyWithContext = (!empty($cInput['name_entries']) || !empty($aInput['name_entries']))
            && (count($descKeywords) >= 2 || $hasDistrictContext || $hasDeptContext);
        $hasRichSubjectWithContext = count($descKeywords) >= 3 && ($hasDistrictContext || $hasDeptContext);

        // Reject completely noisy or under-specified inputs (e.g., only "Unknown" or generic words)
        if (!$hasStrongId && !$hasBothPartyNames && !$hasOnePartyWithContext && !$hasRichSubjectWithContext) {
            return [];
        }

        $query = Petition::query()
            ->excludeTSectionIfNotAuthorized($user)
            ->where('is_returned_to_inward', false)
            ->whereNull('linked_petition_id')
            ->where('status', '!=', 'Duplicate')
            ->when($excludePetitionId, fn(Builder $q) => $q->where('petition_id', '!=', $excludePetitionId))
            ->with([
                'decision',
                'addresses.district',
                'originalPetition.addresses.district',
                'seat.activeAssignment.user',
                'user',
                'processedBySeat',
                'processedByUser',
            ]);

        $query->where(function (Builder $q) use (
            $cInput,
            $aInput,
            $sqlKeywords,
            $allInputDistrictIds,
            $allInputPincodes,
            $trimmedNature,
            $hasStrongId,
            $hasBothPartyNames,
            $hasOnePartyWithContext,
            $hasRichSubjectWithContext
        ) {
            // 1. Direct unique identifier match (Phone / Email / Accused PEN)
            if ($hasStrongId) {
                $q->orWhere(function (Builder $idQ) use ($cInput, $aInput) {
                    if (!empty($cInput['norm_phones']) || !empty($cInput['emails'])) {
                        $idQ->orWhereHas('addresses', function (Builder $cq) use ($cInput) {
                            $cq->where('person_type', 'Complainant')
                               ->where(fn(Builder $sub) => self::applyPartyIdSqlMatch($sub, $cInput, false));
                        });
                    }
                    if (!empty($aInput['norm_phones']) || !empty($aInput['pens'])) {
                        $idQ->orWhereHas('addresses', function (Builder $aq) use ($aInput) {
                            $aq->where('person_type', 'Accused')
                               ->where(fn(Builder $sub) => self::applyPartyIdSqlMatch($sub, $aInput, true));
                        });
                    }
                });
            }

            // 2. Dual-party match (both Complainant and Suspect names align)
            if ($hasBothPartyNames) {
                $q->orWhere(function (Builder $bothQ) use ($cInput, $aInput) {
                    $bothQ->whereHas('addresses', function (Builder $cq) use ($cInput) {
                        $cq->where('person_type', 'Complainant')
                           ->where(fn(Builder $sub) => self::applyPartyNameSqlMatch($sub, $cInput));
                    })->whereHas('addresses', function (Builder $aq) use ($aInput) {
                        $aq->where('person_type', 'Accused')
                           ->where(fn(Builder $sub) => self::applyPartyNameSqlMatch($sub, $aInput));
                    });
                });
            }

            // 3. Single meaningful party match corroborated by petition context (District/Dept/Subject/Address)
            if ($hasOnePartyWithContext) {
                $q->orWhere(function (Builder $ctxQ) use (
                    $cInput,
                    $aInput,
                    $sqlKeywords,
                    $allInputDistrictIds,
                    $allInputPincodes,
                    $trimmedNature
                ) {
                    $ctxQ->where(function (Builder $partyQ) use ($cInput, $aInput) {
                        if (!empty($cInput['name_entries'])) {
                            $partyQ->orWhereHas('addresses', function (Builder $cq) use ($cInput) {
                                $cq->where('person_type', 'Complainant')
                                   ->where(fn(Builder $sub) => self::applyPartyNameSqlMatch($sub, $cInput));
                            });
                        }
                        if (!empty($aInput['name_entries'])) {
                            $partyQ->orWhereHas('addresses', function (Builder $aq) use ($aInput) {
                                $aq->where('person_type', 'Accused')
                                   ->where(fn(Builder $sub) => self::applyPartyNameSqlMatch($sub, $aInput));
                            });
                        }
                    });

                    $ctxQ->where(function (Builder $supportQ) use (
                        $sqlKeywords,
                        $allInputDistrictIds,
                        $allInputPincodes,
                        $aInput,
                        $trimmedNature
                    ) {
                        if (!empty($allInputDistrictIds)) {
                            $supportQ->orWhereIn('concerned_district_id', $allInputDistrictIds)
                                     ->orWhereHas('addresses', fn(Builder $dq) => $dq->whereIn('district_id', $allInputDistrictIds));
                        }
                        if (!empty($allInputPincodes)) {
                            $supportQ->orWhereHas('addresses', fn(Builder $pq) => $pq->whereIn('pincode', $allInputPincodes));
                        }
                        if (!empty($aInput['department_ids']) || !empty($aInput['designation_ids'])) {
                            $supportQ->orWhereHas('addresses', function (Builder $oq) use ($aInput) {
                                $oq->where('person_type', 'Accused')
                                   ->where(function (Builder $sub) use ($aInput) {
                                       if (!empty($aInput['department_ids'])) {
                                           $sub->orWhereIn('department_id', $aInput['department_ids']);
                                       }
                                       if (!empty($aInput['designation_ids'])) {
                                           $sub->orWhereIn('designation_id', $aInput['designation_ids']);
                                       }
                                   });
                            });
                        }
                        if ($trimmedNature !== '' && !in_array(strtolower($trimmedNature), ['general inward', 'others', 'other'], true)) {
                            $supportQ->orWhere('nature_of_petition', $trimmedNature);
                        }
                        foreach ($sqlKeywords as $kw) {
                            $supportQ->orWhere('description', 'LIKE', "%{$kw}%");
                        }
                    });
                });
            }

            // 4. Strong multi-keyword subject alignment with matching District or Accused Department
            if ($hasRichSubjectWithContext && count($sqlKeywords) >= 3) {
                $q->orWhere(function (Builder $subQ) use ($sqlKeywords, $allInputDistrictIds, $aInput) {
                    $subQ->where(function (Builder $locQ) use ($allInputDistrictIds, $aInput) {
                        if (!empty($allInputDistrictIds)) {
                            $locQ->orWhereIn('concerned_district_id', $allInputDistrictIds)
                                 ->orWhereHas('addresses', fn(Builder $dq) => $dq->whereIn('district_id', $allInputDistrictIds));
                        }
                        if (!empty($aInput['department_ids'])) {
                            $locQ->orWhereHas('addresses', fn(Builder $oq) => $oq->where('person_type', 'Accused')
                                ->whereIn('department_id', $aInput['department_ids']));
                        }
                    });

                    $cases = [];
                    $bindings = [];
                    foreach ($sqlKeywords as $kw) {
                        $cases[] = "CASE WHEN COALESCE(description, '') LIKE ? THEN 1 ELSE 0 END";
                        $bindings[] = '%' . $kw . '%';
                    }
                    $subQ->whereRaw('(' . implode(' + ', $cases) . ') >= 3', $bindings);
                });
            }
        });

        $candidates = $query
            ->orderBy('date_of_petition_received', 'desc')
            ->orderBy('petition_id', 'desc')
            ->take(60)
            ->get();

        $context = [
            'c_input' => $cInput,
            'a_input' => $aInput,
            'desc_keywords' => $descKeywords,
            'district_ids' => $allInputDistrictIds,
            'pincodes' => $allInputPincodes,
            'address_tokens' => array_values(array_unique(array_merge($cInput['address_tokens'], $aInput['address_tokens']))),
            'nature' => $trimmedNature,
            'user' => $user,
        ];

        $scored = $candidates
            ->map(fn(Petition $p) => self::scoreCandidate($p, $context))
            ->filter()
            ->sortByDesc(fn(array $row) => [
                $row['match_confidence'],
                $row['date'] !== 'N/A' ? (strtotime($row['date']) ?: 0) : 0,
                $row['petition_id'],
            ])
            ->values()
            ->take(8);

        return $scored->toArray();
    }

    /**
     * Extract normalized names, identifiers, and address context from complainant/accused inputs.
     */
    private static function extractPartyInput(array $parties, bool $isAccused): array
    {
        $nameEntries = [];
        $seenNormNames = [];
        $rawPhones = [];
        $normPhones = [];
        $emails = [];
        $pens = [];
        $districtIds = [];
        $pincodes = [];
        $addressTokens = [];
        $departmentIds = [];
        $designationIds = [];

        foreach ($parties as $party) {
            if (!is_array($party)) {
                continue;
            }

            $rawName = trim((string) ($party['name'] ?? $party['person_name'] ?? ''));
            $normName = self::normalizePartyName($rawName);
            if ($normName !== '' && !isset($seenNormNames[$normName])) {
                $seenNormNames[$normName] = true;
                $nameEntries[] = [
                    'raw' => $rawName,
                    'norm' => $normName,
                    'tokens' => self::extractDistinctiveTokens($normName),
                ];
            }

            $rawPhone = trim((string) ($party['phone'] ?? ''));
            $normPhone = self::normalizePhone($rawPhone);
            if ($normPhone !== null) {
                $rawPhones[] = $rawPhone;
                $normPhones[] = $normPhone;
            }

            $email = strtolower(trim((string) ($party['email'] ?? '')));
            if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $emails[] = $email;
            }

            if ($isAccused) {
                $pen = self::normalizePen($party['pen_number'] ?? null);
                if ($pen !== null) {
                    $pens[] = $pen;
                }
                if (!empty($party['department_id']) && is_numeric($party['department_id'])) {
                    $departmentIds[] = (int) $party['department_id'];
                }
                if (!empty($party['designation_id']) && is_numeric($party['designation_id'])) {
                    $designationIds[] = (int) $party['designation_id'];
                }
            }

            // Read nested addresses[] (from UI state) as well as flat address fields (from API payloads)
            $addressItems = is_array($party['addresses'] ?? null) ? $party['addresses'] : [$party];
            foreach ($addressItems as $addr) {
                if (!is_array($addr)) {
                    continue;
                }
                if (!empty($addr['district_id']) && is_numeric($addr['district_id'])) {
                    $districtIds[] = (int) $addr['district_id'];
                }
                $pin = trim((string) ($addr['pincode'] ?? ''));
                if (preg_match('/^\d{6}$/', $pin) && $pin !== '000000') {
                    $pincodes[] = $pin;
                }
                $addrText = trim((string) ($addr['address'] ?? $addr['full_address'] ?? ''));
                if ($addrText !== '') {
                    $addressTokens = array_merge($addressTokens, self::extractSignificantWords($addrText, self::ADDRESS_STOP_WORDS, 4, 8));
                }
            }
        }

        return [
            'name_entries' => $nameEntries,
            'raw_phones' => array_values(array_unique($rawPhones)),
            'norm_phones' => array_values(array_unique($normPhones)),
            'emails' => array_values(array_unique($emails)),
            'pens' => array_values(array_unique($pens)),
            'district_ids' => array_values(array_unique($districtIds)),
            'pincodes' => array_values(array_unique($pincodes)),
            'address_tokens' => array_values(array_unique($addressTokens)),
            'department_ids' => array_values(array_unique($departmentIds)),
            'designation_ids' => array_values(array_unique($designationIds)),
        ];
    }

    /**
     * Apply SQL predicates for exact phone, email, or PEN matches.
     */
    private static function applyPartyIdSqlMatch(Builder $sub, array $partyInput, bool $isAccused): void
    {
        if (!empty($partyInput['raw_phones'])) {
            $sub->orWhereIn('phone', $partyInput['raw_phones']);
        }
        foreach ($partyInput['norm_phones'] as $normPhone) {
            $sub->orWhereRaw(
                "REPLACE(REPLACE(REPLACE(COALESCE(phone, ''), ' ', ''), '-', ''), '+', '') LIKE ?",
                ["%{$normPhone}"]
            );
        }
        if (!$isAccused && !empty($partyInput['emails'])) {
            $sub->orWhereIn(DB::raw("LOWER(COALESCE(email, ''))"), $partyInput['emails']);
        }
        if ($isAccused && !empty($partyInput['pens'])) {
            $sub->orWhereIn(DB::raw("UPPER(COALESCE(pen_number, ''))"), $partyInput['pens']);
        }
    }

    /**
     * Apply SQL predicates for full name, full Soundex, and distinctive token matches.
     */
    private static function applyPartyNameSqlMatch(Builder $sub, array $partyInput): void
    {
        foreach ($partyInput['name_entries'] as $entry) {
            $raw = $entry['raw'];
            $norm = $entry['norm'];

            $sub->orWhere('person_name', 'LIKE', "%{$raw}%");
            if ($norm !== mb_strtolower($raw, 'UTF-8')) {
                $sub->orWhereRaw("LOWER(REPLACE(COALESCE(person_name, ''), '.', ' ')) LIKE ?", ["%{$norm}%"]);
            }
            $sub->orWhereRaw('SOUNDEX(person_name) = SOUNDEX(?)', [$norm]);

            foreach ($entry['tokens'] as $token) {
                $sub->orWhere('person_name', 'LIKE', "%{$token}%");
                $sub->orWhereRaw("SOUNDEX(SUBSTRING_INDEX(TRIM(person_name), ' ', 1)) = SOUNDEX(?)", [$token]);
                $sub->orWhereRaw("SOUNDEX(SUBSTRING_INDEX(TRIM(person_name), ' ', -1)) = SOUNDEX(?)", [$token]);
            }
        }
    }

    /**
     * Score one candidate petition against the user's input and return its formatted card or null if irrelevant.
     */
    private static function scoreCandidate(Petition $p, array $context): ?array
    {
        $cInput = $context['c_input'];
        $aInput = $context['a_input'];

        $addresses = $p->displayAddresses();
        $dbComplainants = $addresses->where('person_type', 'Complainant');
        $dbAccused = $addresses->where('person_type', 'Accused');

        // 1. Unique Identifiers
        $dbCPhones = $dbComplainants->pluck('phone')->map(fn($v) => self::normalizePhone($v))->filter()->toArray();
        $dbAPhones = $dbAccused->pluck('phone')->map(fn($v) => self::normalizePhone($v))->filter()->toArray();
        $dbCEmails = $dbComplainants->pluck('email')->map(fn($v) => strtolower(trim((string) $v)))->filter()->toArray();
        $dbAPens = $dbAccused->pluck('pen_number')->map(fn($v) => self::normalizePen($v))->filter()->toArray();

        $exactPhoneMatch = !empty(array_intersect($cInput['norm_phones'], $dbCPhones))
            || !empty(array_intersect($aInput['norm_phones'], $dbAPhones));
        $exactEmailMatch = !empty(array_intersect($cInput['emails'], $dbCEmails));
        $exactPenMatch = !empty(array_intersect($aInput['pens'], $dbAPens));

        // 2. Name Matching (using filtered meaningful names & distinctive tokens)
        $dbCNames = $dbComplainants->pluck('person_name')->filter()->toArray();
        $dbANames = $dbAccused->pluck('person_name')->filter()->toArray();

        $cMatch = self::scorePartyNameMatch($cInput['name_entries'], $dbCNames, 'Complainant', 35);
        $aMatch = self::scorePartyNameMatch($aInput['name_entries'], $dbANames, 'Suspect', 35);

        // 3. Subject / Description Keyword Similarity
        $descResult = self::scoreDescriptionSimilarity($context['desc_keywords'], (string) ($p->description ?? ''));

        // 4. District Match (concerned_district_id or party address district_id)
        $dbDistrictIds = array_values(array_unique(array_filter(array_merge(
            $p->concerned_district_id ? [(int) $p->concerned_district_id] : [],
            $addresses->pluck('district_id')->filter()->map(fn($d) => (int) $d)->toArray()
        ))));
        $districtMatch = !empty(array_intersect($context['district_ids'], $dbDistrictIds));

        // 5. Department & Designation Match (Accused public servants)
        $deptScore = 0;
        if (!empty($aInput['department_ids'])) {
            $dbDepts = $dbAccused->pluck('department_id')->filter()->map(fn($d) => (int) $d)->toArray();
            if (!empty(array_intersect($aInput['department_ids'], $dbDepts))) {
                $deptScore += 7;
            }
        }
        if (!empty($aInput['designation_ids'])) {
            $dbDesignations = $dbAccused->pluck('designation_id')->filter()->map(fn($d) => (int) $d)->toArray();
            if (!empty(array_intersect($aInput['designation_ids'], $dbDesignations))) {
                $deptScore += 3;
            }
        }

        // 6. Address / Pincode Match
        $addressScore = 0;
        $dbPincodes = $addresses->pluck('pincode')->filter()->map(fn($v) => trim((string) $v))->toArray();
        if (!empty(array_intersect($context['pincodes'], $dbPincodes))) {
            $addressScore += 6;
        }
        if (!empty($context['address_tokens'])) {
            $dbAddrText = $addresses->pluck('full_address')->filter()->implode(' ');
            $dbAddrTokens = self::extractSignificantWords($dbAddrText, self::ADDRESS_STOP_WORDS, 4, 15);
            $addrOverlap = count(array_intersect($context['address_tokens'], $dbAddrTokens));
            if ($addrOverlap >= 2 || ($addrOverlap >= 1 && $districtMatch)) {
                $addressScore += 4;
            }
        }

        // 7. Total Relevance Aggregation & Anti-Noise Guard
        $totalScore = 0;
        $matchReasons = [];

        if ($exactPenMatch) {
            $totalScore += 55;
            $matchReasons[] = 'PEN Number Match';
        }
        if ($exactPhoneMatch) {
            $totalScore += 50;
            $matchReasons[] = 'Phone Number Match';
        }
        if ($exactEmailMatch) {
            $totalScore += 50;
            $matchReasons[] = 'Email Match';
        }

        $totalScore += $cMatch['score'];
        if ($cMatch['reason'] !== null) {
            $matchReasons[] = $cMatch['reason'];
        }

        $totalScore += $aMatch['score'];
        if ($aMatch['reason'] !== null) {
            $matchReasons[] = $aMatch['reason'];
        }

        if ($cMatch['is_medium_or_higher'] && $aMatch['is_medium_or_higher']) {
            $totalScore += 20;
        }

        $totalScore += $descResult['score'];
        if ($descResult['reason'] !== null) {
            $matchReasons[] = $descResult['reason'];
        }

        if ($districtMatch) {
            $totalScore += 10;
            $matchReasons[] = 'Same District';
        }

        if ($deptScore > 0) {
            $totalScore += $deptScore;
            $matchReasons[] = 'Same Dept/Designation';
        }

        if ($addressScore > 0) {
            $totalScore += $addressScore;
            if ($addressScore >= 6) {
                $matchReasons[] = 'Address/PIN Match';
            }
        }

        $hasIdAnchor = $exactPenMatch || $exactPhoneMatch || $exactEmailMatch;
        $hasPartyAnchor = $cMatch['is_medium_or_higher'] || $aMatch['is_medium_or_higher'];

        // Reject loose matches that have neither ID/Party alignment nor multi-keyword + location/dept alignment
        if (!$hasIdAnchor && !$hasPartyAnchor) {
            if ($descResult['overlap_count'] < 3 || (!$districtMatch && $deptScore === 0)) {
                return null;
            }
        }

        $natureLower = strtolower($context['nature']);
        if (
            $natureLower !== ''
            && !in_array($natureLower, ['general inward', 'others', 'other'], true)
            && strcasecmp($context['nature'], (string) ($p->nature_of_petition ?? '')) === 0
            && $totalScore >= 30
        ) {
            $totalScore += 3;
        }

        if ($hasIdAnchor && ($hasPartyAnchor || $totalScore >= 70)) {
            $totalScore = max($totalScore, 95);
        }
        if ($cMatch['tier'] === 'exact' && $aMatch['tier'] === 'exact') {
            $totalScore = max($totalScore, ($districtMatch || $descResult['score'] > 0) ? 100 : 95);
        }

        $confidence = min(100, $totalScore);
        if ($confidence < self::MIN_RELEVANCE_SCORE) {
            return null;
        }

        if (count($matchReasons) >= 3) {
            $matchReasons[] = 'Multiple Field Match';
        }

        [$matchType, $matchReasonEn, $badgeColor] = self::resolveBadgePresentation(
            $confidence,
            $hasIdAnchor,
            $cMatch['tier'],
            $aMatch['tier']
        );

        $primaryComplainant = $dbComplainants->first();
        $complainantText = $primaryComplainant
            ? $primaryComplainant->person_name . ($primaryComplainant->district ? ', ' . $primaryComplainant->district->district_name : '')
            : 'N/A';
        if ($dbComplainants->count() > 1) {
            $complainantText .= ' (+' . ($dbComplainants->count() - 1) . ' others)';
        }

        $primaryAccused = $dbAccused->first();
        $accusedText = $primaryAccused
            ? $primaryAccused->person_name . ($primaryAccused->district ? ', ' . $primaryAccused->district->district_name : '')
            : 'N/A';
        if ($dbAccused->count() > 1) {
            $accusedText .= ' (+' . ($dbAccused->count() - 1) . ' others)';
        }

        $user = $context['user'];
        $seatName = $p->processedBySeat?->seat_name ?? $p->seat?->seat_name ?? null;
        $userName = $p->processedByUser?->name ?? $p->seat?->activeAssignment?->user?->name ?? $p->user?->name ?? null;
        $canViewWf = $p->canViewWorkflowDetails($user);

        return [
            'petition_id' => $p->petition_id,
            'receipt_no' => $p->receipt_no,
            'file_no' => $p->file_no,
            'date' => $p->date_of_petition_received ? date('d-m-Y', strtotime($p->date_of_petition_received)) : 'N/A',
            'complainant' => $complainantText,
            'accused' => $accusedText,
            'description' => Str::limit(strip_tags((string) $p->description), 100),
            'status' => !$canViewWf ? 'CPSP Processed' : $p->status,
            'decision' => !$canViewWf ? null : ($p->decision ? $p->decision->final_decision : null),
            'seat_name' => $seatName,
            'user_name' => $userName,
            'is_t_section' => $p->isTSection(),
            'match_type' => $matchType,
            'match_confidence' => $confidence,
            'match_reason_en' => $matchReasonEn,
            'match_reasons' => array_values(array_unique(array_slice($matchReasons, 0, 5))),
            'badge_color' => $badgeColor,
        ];
    }

    /**
     * Evaluate Complainant or Suspect names against DB entries while ignoring placeholders and common surnames.
     */
    private static function scorePartyNameMatch(array $inputEntries, array $dbRawNames, string $label, int $maxScore): array
    {
        $none = [
            'score' => 0,
            'tier' => 'none',
            'is_medium_or_higher' => false,
            'reason' => null,
        ];

        if (empty($inputEntries) || empty($dbRawNames)) {
            return $none;
        }

        $best = $none;

        foreach ($inputEntries as $entry) {
            $inNorm = $entry['norm'];
            $inTokens = $entry['tokens'];

            foreach ($dbRawNames as $rawDb) {
                $dbNorm = self::normalizePartyName((string) $rawDb);
                if ($dbNorm === '') {
                    continue;
                }
                $dbTokens = self::extractDistinctiveTokens($dbNorm);

                // Tier 1: Exact normalized full name match
                if ($inNorm === $dbNorm) {
                    return [
                        'score' => $maxScore,
                        'tier' => 'exact',
                        'is_medium_or_higher' => true,
                        'reason' => "{$label} Exact Match",
                    ];
                }

                // Require distinctive token validation when both sides contain distinctive tokens
                $matchedDistinct = 0;
                $phoneticDistinct = 0;
                $fuzzyDistinct = 0;
                foreach ($inTokens as $it) {
                    $bestTokenSim = 0.0;
                    $tokenSoundex = false;
                    foreach ($dbTokens as $dt) {
                        if ($it === $dt) {
                            $bestTokenSim = 100.0;
                            break;
                        }
                        $tSim = self::calculateSimilarity($it, $dt);
                        if ($tSim > $bestTokenSim) {
                            $bestTokenSim = $tSim;
                        }
                        if (soundex($it) !== '' && soundex($it) === soundex($dt)) {
                            $tokenSoundex = true;
                        }
                    }
                    if ($bestTokenSim >= 90.0) {
                        $matchedDistinct++;
                    } elseif ($tokenSoundex) {
                        $phoneticDistinct++;
                    } elseif ($bestTokenSim >= 78.0) {
                        $fuzzyDistinct++;
                    }
                }

                $minTokens = max(1, min(count($inTokens), count($dbTokens)));
                $alignedCount = $matchedDistinct + $phoneticDistinct + $fuzzyDistinct;
                $sim = self::calculateSimilarity($inNorm, $dbNorm);
                $distinctSim = (!empty($inTokens) && !empty($dbTokens))
                    ? self::calculateSimilarity(implode(' ', $inTokens), implode(' ', $dbTokens))
                    : $sim;

                $cand = null;

                // Tier 2: Full-name containment (e.g. initials added) backed by distinctive token alignment
                $shorterLen = min(mb_strlen($inNorm, 'UTF-8'), mb_strlen($dbNorm, 'UTF-8'));
                if (
                    $shorterLen >= 5
                    && (str_contains($dbNorm, $inNorm) || str_contains($inNorm, $dbNorm))
                    && (empty($inTokens) || empty($dbTokens) || $alignedCount >= $minTokens)
                ) {
                    $cand = [
                        'score' => $maxScore - 5,
                        'tier' => 'strong',
                        'is_medium_or_higher' => true,
                        'reason' => "{$label} Name Match",
                    ];
                } elseif (
                    (soundex($inNorm) === soundex($dbNorm) && $alignedCount >= 1 && $distinctSim >= 70.0)
                    || ($phoneticDistinct >= 1 && $alignedCount >= $minTokens)
                ) {
                    // Tier 3: Phonetic Soundex variation (e.g. Mohammed/Muhammed, Sooresh/Suresh)
                    $cand = [
                        'score' => $label === 'Complainant' ? 26 : 25,
                        'tier' => 'phonetic',
                        'is_medium_or_higher' => true,
                        'reason' => "{$label} Phonetic Match",
                    ];
                } elseif ($distinctSim >= 78.0 && $alignedCount >= 1) {
                    // Tier 4: High fuzzy spelling variation
                    $cand = [
                        'score' => 20,
                        'tier' => 'fuzzy',
                        'is_medium_or_higher' => true,
                        'reason' => "{$label} Name Similar",
                    ];
                } elseif ($matchedDistinct >= 1) {
                    // Weak partial single-word match only (insufficient on its own)
                    $cand = [
                        'score' => 8,
                        'tier' => 'partial',
                        'is_medium_or_higher' => false,
                        'reason' => null,
                    ];
                }

                if ($cand !== null && $cand['score'] > $best['score']) {
                    $best = $cand;
                }
            }
        }

        return $best;
    }

    /**
     * Score non-stopword keyword overlap between input subject/description and candidate petition.
     */
    private static function scoreDescriptionSimilarity(array $inKeywords, string $dbDescription): array
    {
        if (empty($inKeywords) || trim($dbDescription) === '') {
            return ['score' => 0, 'overlap_count' => 0, 'reason' => null];
        }

        $dbKeywords = self::extractDescriptionKeywords($dbDescription, 20);
        if (empty($dbKeywords)) {
            return ['score' => 0, 'overlap_count' => 0, 'reason' => null];
        }

        $dbSet = array_flip($dbKeywords);
        $overlap = 0;
        foreach ($inKeywords as $kw) {
            if (isset($dbSet[$kw])) {
                $overlap++;
                continue;
            }
            $stem = rtrim($kw, 's');
            foreach ($dbKeywords as $dkw) {
                if (strlen($stem) >= 5 && str_starts_with($dkw, $stem)) {
                    $overlap++;
                    break;
                }
            }
        }

        if ($overlap === 0) {
            return ['score' => 0, 'overlap_count' => 0, 'reason' => null];
        }

        $denom = max(1, min(count($inKeywords), count($dbKeywords)));
        $ratio = $overlap / $denom;

        if ($overlap >= 4 || ($overlap >= 2 && $ratio >= 0.5)) {
            return ['score' => 20, 'overlap_count' => $overlap, 'reason' => 'Subject Similarity'];
        }
        if ($overlap >= 2 || ($overlap >= 1 && $ratio >= 0.35)) {
            return ['score' => 14, 'overlap_count' => $overlap, 'reason' => 'Subject Similarity'];
        }

        return ['score' => 0, 'overlap_count' => $overlap, 'reason' => null];
    }

    /**
     * Derive primary match tier badge label and color from computed score.
     */
    private static function resolveBadgePresentation(int $confidence, bool $hasIdAnchor, string $cTier, string $aTier): array
    {
        if ($hasIdAnchor || ($cTier === 'exact' && $aTier === 'exact') || $confidence >= 90) {
            return [
                'exact',
                "Exact Match ({$confidence}%)",
                'bg-rose-100 text-rose-800 border-rose-300',
            ];
        }

        if ($cTier === 'phonetic' || $aTier === 'phonetic') {
            return [
                'soundex',
                "Probable Phonetic Match ({$confidence}%)",
                'bg-purple-100 text-purple-800 border-purple-300',
            ];
        }

        return [
            'fuzzy',
            $confidence >= 70 ? "High Relevance ({$confidence}%)" : "Probable Match ({$confidence}%)",
            $confidence >= 70 ? 'bg-amber-100 text-amber-800 border-amber-300' : 'bg-sky-100 text-sky-800 border-sky-300',
        ];
    }

    /**
     * Normalize a party name and return empty string for generic placeholders/titles-only.
     */
    private static function normalizePartyName(?string $name): string
    {
        if ($name === null) {
            return '';
        }

        $lower = mb_strtolower(trim($name), 'UTF-8');
        $cleaned = preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $lower);
        $collapsed = trim((string) preg_replace('/\s+/u', ' ', (string) $cleaned));

        if ($collapsed === '' || in_array($collapsed, self::IGNORED_GENERIC_NAMES, true)) {
            return '';
        }

        $lettersOnly = preg_replace('/[^\p{L}]+/u', '', $collapsed);
        if (mb_strlen((string) $lettersOnly, 'UTF-8') < 3) {
            return '';
        }

        $substantive = array_values(array_diff(
            explode(' ', $collapsed),
            self::IGNORED_TITLE_TOKENS
        ));

        if (empty($substantive)) {
            return '';
        }
        if (count($substantive) === 1 && in_array($substantive[0], self::IGNORED_NAME_TOKENS, true)) {
            return '';
        }

        return $collapsed;
    }

    /**
     * Extract distinctive tokens from a normalized name (skipping generic surnames and titles).
     */
    private static function extractDistinctiveTokens(string $normalizedName): array
    {
        $parts = explode(' ', $normalizedName);
        $tokens = [];
        foreach ($parts as $p) {
            if (mb_strlen($p, 'UTF-8') >= 3 && !in_array($p, self::IGNORED_NAME_TOKENS, true)) {
                $tokens[] = $p;
            }
        }
        return array_values(array_unique($tokens));
    }

    /**
     * Extract significant keywords from subject/description text, prioritizing longer domain terms.
     */
    private static function extractDescriptionKeywords(?string $text, int $limit = 12): array
    {
        $keywords = self::extractSignificantWords((string) $text, self::DESCRIPTION_STOP_WORDS, 4, $limit);
        usort($keywords, fn(string $a, string $b) => mb_strlen($b, 'UTF-8') <=> mb_strlen($a, 'UTF-8'));
        return array_slice($keywords, 0, $limit);
    }

    /**
     * Extract filtered unique words >= $minLength from arbitrary text.
     */
    private static function extractSignificantWords(string $text, array $stopWords, int $minLength, int $limit): array
    {
        $plain = strip_tags($text);
        $lower = mb_strtolower($plain, 'UTF-8');
        $cleaned = preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $lower);
        $words = preg_split('/\s+/u', trim((string) $cleaned)) ?: [];

        $result = [];
        foreach ($words as $w) {
            if (mb_strlen($w, 'UTF-8') < $minLength) {
                continue;
            }
            if (is_numeric($w) || in_array($w, $stopWords, true)) {
                continue;
            }
            $result[$w] = true;
            if (count($result) >= $limit * 2) {
                break;
            }
        }

        return array_slice(array_keys($result), 0, $limit);
    }

    private static function normalizePhone(?string $phone): ?string
    {
        if ($phone === null) {
            return null;
        }
        $digits = preg_replace('/\D+/', '', trim($phone));
        if ($digits === '' || strlen($digits) < 7) {
            return null;
        }
        if (preg_match('/^(\d)\1+$/', $digits)) {
            return null;
        }
        return strlen($digits) > 10 ? substr($digits, -10) : $digits;
    }

    private static function normalizePen(?string $pen): ?string
    {
        if ($pen === null) {
            return null;
        }
        $trimmed = strtoupper(trim($pen));
        if (
            $trimmed === ''
            || strlen($trimmed) < 3
            || in_array(strtolower($trimmed), ['na', 'n/a', 'nil', 'none', 'unknown', 'not known', '---', '000'], true)
        ) {
            return null;
        }
        return $trimmed;
    }

    private static function normalizeSearchPhrase(string $text): string
    {
        $lower = mb_strtolower(trim($text), 'UTF-8');
        $cleaned = preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $lower);
        return trim((string) preg_replace('/\s+/u', ' ', (string) $cleaned));
    }

    /**
     * Search Main/Original petitions for manual linking ("Link to Existing Petition").
     * Duplicate petitions are excluded as direct targets; searching a duplicate's receipt/file/unit number
     * resolves directly to its Main Petition.
     */
    public static function searchDuplicates(string $query, $excludeId = null, ?User $user = null): array
    {
        $user = $user ?? Auth::user();
        $rawQuery = trim($query);

        if ($rawQuery === '') {
            return [];
        }

        $normPhrase = self::normalizeSearchPhrase($rawQuery);
        if ($normPhrase !== '' && in_array($normPhrase, self::IGNORED_GENERIC_NAMES, true)) {
            return [];
        }

        $normPhone = self::normalizePhone($rawQuery);
        $normPen = self::normalizePen($rawQuery);
        $queryTokens = $normPhrase !== '' ? self::extractDistinctiveTokens($normPhrase) : [];
        $allowLooseText = mb_strlen($rawQuery, 'UTF-8') >= 3;
        $realExclude = $excludeId ? (HashidService::decode($excludeId) ?? $excludeId) : null;

        $eagerLoads = [
            'addresses.district',
            'originalPetition.addresses',
            'seat.activeAssignment.user',
            'user',
            'processedBySeat',
            'processedByUser',
            'concernedDistrict',
        ];

        $applyScope = function (Builder $q, bool $applyExclude = true) use ($user, $realExclude) {
            $q->excludeTSectionIfNotAuthorized($user)
              ->where('is_returned_to_inward', false);

            if ($user && !$user->canAccessCpspSection() && !$user->canAccess('access admin dashboard') && !$user->canViewCpspPetitionsReadOnly()) {
                $tSeatIds = \App\Models\Seat::getTSectionSeatIds();
                if (!empty($tSeatIds)) {
                    $q->whereIn('petitions.seat_id', $tSeatIds);
                } else {
                    $q->whereRaw('1 = 0');
                }
            }

            if ($applyExclude && $realExclude) {
                $q->where('petition_id', '!=', $realExclude);
            }
        };

        // 1. Search Main (non-Duplicate) petitions directly
        $petitions = Petition::query()->with($eagerLoads);
        $applyScope($petitions);
        $petitions->where('status', '!=', Petition::STATUS_DUPLICATE);

        $petitions->where(function (Builder $q) use ($rawQuery, $normPhrase, $normPhone, $normPen, $queryTokens, $allowLooseText) {
            $q->where('receipt_no', 'LIKE', "%{$rawQuery}%")
              ->orWhere('file_no', 'LIKE', "%{$rawQuery}%")
              ->orWhere('petition_number_at_unit', 'LIKE', "%{$rawQuery}%");

            if ($allowLooseText) {
                $q->orWhere('nature_of_petition', 'LIKE', "%{$rawQuery}%")
                  ->orWhere('description', 'LIKE', "%{$rawQuery}%")
                  ->orWhereHas('concernedDistrict', fn(Builder $dq) => $dq->where('district_name', 'LIKE', "%{$rawQuery}%"));
            }

            $q->orWhereHas('addresses', function (Builder $q2) use ($rawQuery, $normPhrase, $normPhone, $normPen, $queryTokens) {
                $q2->where('person_name', 'LIKE', "%{$rawQuery}%")
                   ->orWhere('phone', 'LIKE', "%{$rawQuery}%")
                   ->orWhere('pen_number', 'LIKE', "%{$rawQuery}%")
                   ->orWhere('email', 'LIKE', "%{$rawQuery}%")
                   ->orWhere('full_address', 'LIKE', "%{$rawQuery}%");

                if ($normPhrase !== '' && $normPhrase !== mb_strtolower($rawQuery, 'UTF-8')) {
                    $q2->orWhereRaw("LOWER(REPLACE(COALESCE(person_name, ''), '.', ' ')) LIKE ?", ["%{$normPhrase}%"]);
                }
                if ($normPhone !== null) {
                    $q2->orWhereRaw(
                        "REPLACE(REPLACE(REPLACE(COALESCE(phone, ''), ' ', ''), '-', ''), '+', '') LIKE ?",
                        ["%{$normPhone}"]
                    );
                }
                if ($normPen !== null) {
                    $q2->orWhereRaw("UPPER(COALESCE(pen_number, '')) = ?", [$normPen]);
                }
                if (mb_strlen($rawQuery, 'UTF-8') >= 3) {
                    $q2->orWhereRaw('SOUNDEX(person_name) = SOUNDEX(?)', [$normPhrase !== '' ? $normPhrase : $rawQuery])
                       ->orWhereRaw("SOUNDEX(SUBSTRING_INDEX(TRIM(person_name), ' ', 1)) = SOUNDEX(?)", [$normPhrase !== '' ? $normPhrase : $rawQuery]);

                    foreach ($queryTokens as $token) {
                        $q2->orWhere('person_name', 'LIKE', "%{$token}%")
                           ->orWhereRaw("SOUNDEX(SUBSTRING_INDEX(TRIM(person_name), ' ', 1)) = SOUNDEX(?)", [$token])
                           ->orWhereRaw("SOUNDEX(SUBSTRING_INDEX(TRIM(person_name), ' ', -1)) = SOUNDEX(?)", [$token]);
                    }
                }
            });
        });

        $petitions->orderByRaw("
            CASE 
                WHEN receipt_no = ? THEN 1
                WHEN COALESCE(file_no, '') = ? THEN 2
                WHEN COALESCE(petition_number_at_unit, '') = ? THEN 3
                WHEN receipt_no LIKE ? THEN 4
                WHEN COALESCE(file_no, '') LIKE ? THEN 5
                WHEN COALESCE(petition_number_at_unit, '') LIKE ? THEN 6
                WHEN receipt_no LIKE ? THEN 7
                WHEN COALESCE(file_no, '') LIKE ? THEN 8
                WHEN COALESCE(petition_number_at_unit, '') LIKE ? THEN 9
                ELSE 10
            END, date_of_petition_received DESC, petition_id DESC
        ", [
            $rawQuery,
            $rawQuery,
            $rawQuery,
            $rawQuery . '%',
            $rawQuery . '%',
            $rawQuery . '%',
            '%' . $rawQuery . '%',
            '%' . $rawQuery . '%',
            '%' . $rawQuery . '%',
        ]);

        $candidates = $petitions->take(60)->get()->keyBy('petition_id');

        // 2. Smart Convenience: if query matches a Duplicate's receipt/file/unit number, resolve to its Main Petition
        $viaDuplicateMap = [];
        $matchedDupQuery = Petition::query()->with('originalPetition');
        $applyScope($matchedDupQuery, false);
        $matchedDupQuery
            ->where('status', Petition::STATUS_DUPLICATE)
            ->whereNotNull('linked_petition_id')
            ->where(function (Builder $dq) use ($rawQuery) {
                $dq->where('receipt_no', 'LIKE', "%{$rawQuery}%")
                   ->orWhere('file_no', 'LIKE', "%{$rawQuery}%")
                   ->orWhere('petition_number_at_unit', 'LIKE', "%{$rawQuery}%");
            })
            ->take(10);

        $resolvedRootIds = [];
        foreach ($matchedDupQuery->get() as $dup) {
            $cursor = $dup->originalPetition;
            $visited = [$dup->petition_id];
            while ($cursor && $cursor->status === Petition::STATUS_DUPLICATE && $cursor->linked_petition_id) {
                if (in_array($cursor->petition_id, $visited, true)) {
                    $cursor = null;
                    break;
                }
                $visited[] = $cursor->petition_id;
                $cursor = $cursor->originalPetition;
            }
            if ($cursor && $cursor->status !== Petition::STATUS_DUPLICATE) {
                $resolvedRootIds[] = $cursor->petition_id;
                if (!isset($viaDuplicateMap[$cursor->petition_id])) {
                    $viaDuplicateMap[$cursor->petition_id] = $dup->receipt_no;
                }
            }
        }

        $missingRootIds = array_values(array_diff(array_unique($resolvedRootIds), $candidates->keys()->all()));
        if (!empty($missingRootIds)) {
            $extraRoots = Petition::query()->with($eagerLoads);
            $applyScope($extraRoots);
            $extraRoots
                ->where('status', '!=', Petition::STATUS_DUPLICATE)
                ->whereIn('petition_id', $missingRootIds);
            foreach ($extraRoots->get() as $root) {
                $candidates->put($root->petition_id, $root);
            }
        }

        $searchContext = [
            'raw' => $rawQuery,
            'norm_phrase' => $normPhrase,
            'norm_phone' => $normPhone,
            'norm_pen' => $normPen,
            'tokens' => $queryTokens,
            'via_duplicates' => $viaDuplicateMap,
            'user' => $user,
        ];

        return $candidates->values()
            ->map(fn(Petition $petition) => self::scoreManualCandidate($petition, $searchContext))
            ->sortByDesc(fn(array $row) => [
                $row['_score'],
                $row['_sort_date'],
                $row['_sort_id'],
            ])
            ->take(15)
            ->map(function (array $row) {
                unset($row['_score'], $row['_sort_date'], $row['_sort_id']);
                return $row;
            })
            ->values()
            ->toArray();
    }

    /**
     * Score and format one Main Petition candidate for manual duplicate linking.
     */
    private static function scoreManualCandidate(Petition $petition, array $ctx): array
    {
        $rawQuery = $ctx['raw'];
        $normPhrase = $ctx['norm_phrase'];
        $normPhone = $ctx['norm_phone'];
        $normPen = $ctx['norm_pen'];
        $queryTokens = $ctx['tokens'];
        $viaDuplicate = $ctx['via_duplicates'][$petition->petition_id] ?? null;
        $user = $ctx['user'];

        $addresses = $petition->displayAddresses();
        $complainant = $addresses->firstWhere('person_type', 'Complainant');
        $accused = $addresses->firstWhere('person_type', 'Accused');

        $complainantName = $complainant ? $complainant->person_name : 'N/A';
        $accusedName = $accused ? $accused->person_name : 'N/A';

        $score = 0;
        if ($viaDuplicate !== null) {
            $score = max($score, 850);
        }

        // 1. Document / Receipt / File / Unit Number priority
        $receipt = (string) ($petition->receipt_no ?? '');
        $fileNoVal = (string) ($petition->file_no ?? '');
        $unitNoVal = (string) ($petition->petition_number_at_unit ?? '');

        if (strcasecmp($receipt, $rawQuery) === 0) {
            $score = max($score, 1000);
        } elseif ($fileNoVal !== '' && strcasecmp($fileNoVal, $rawQuery) === 0) {
            $score = max($score, 950);
        } elseif ($unitNoVal !== '' && strcasecmp($unitNoVal, $rawQuery) === 0) {
            $score = max($score, 920);
        } elseif (stripos($receipt, $rawQuery) === 0 || ($fileNoVal !== '' && stripos($fileNoVal, $rawQuery) === 0) || ($unitNoVal !== '' && stripos($unitNoVal, $rawQuery) === 0)) {
            $score = max($score, 760);
        } elseif (stripos($receipt, $rawQuery) !== false || ($fileNoVal !== '' && stripos($fileNoVal, $rawQuery) !== false) || ($unitNoVal !== '' && stripos($unitNoVal, $rawQuery) !== false)) {
            $score = max($score, 420);
        }

        // 2. Normalized Identifier & Party Name scoring across all addresses on petition
        $isSoundex = false;
        foreach ($addresses as $addr) {
            $dbPen = self::normalizePen($addr->pen_number);
            if ($normPen !== null && $dbPen !== null && $dbPen === $normPen) {
                $score = max($score, 880);
            }

            $dbPhone = self::normalizePhone($addr->phone);
            if ($normPhone !== null && $dbPhone !== null && ($dbPhone === $normPhone || str_contains($dbPhone, $normPhone))) {
                $score = max($score, 860);
            } elseif (!empty($addr->phone) && stripos((string) $addr->phone, $rawQuery) !== false) {
                $score = max($score, 790);
            }

            if (!empty($addr->email) && strcasecmp((string) $addr->email, $rawQuery) === 0) {
                $score = max($score, 840);
            } elseif (!empty($addr->email) && stripos((string) $addr->email, $rawQuery) !== false) {
                $score = max($score, 520);
            }

            $rawDbName = trim((string) ($addr->person_name ?? ''));
            if ($rawDbName === '') {
                continue;
            }
            $normDbName = self::normalizeSearchPhrase($rawDbName);
            $dbTokens = self::extractDistinctiveTokens($normDbName);

            if ($normPhrase !== '' && $normDbName === $normPhrase) {
                $score = max($score, 720);
            } elseif (stripos($rawDbName, $rawQuery) === 0 || ($normPhrase !== '' && str_starts_with($normDbName, $normPhrase))) {
                $score = max($score, 660);
            } elseif (stripos($rawDbName, $rawQuery) !== false || ($normPhrase !== '' && str_contains($normDbName, $normPhrase))) {
                $sim = (int) round(self::calculateSimilarity($normPhrase ?: $rawQuery, $normDbName));
                $score = max($score, 580 + $sim);
            } else {
                // Check whole-name & token Soundex + Similarity
                $soundexHit = ($normPhrase !== '' && soundex($normDbName) === soundex($normPhrase))
                    || soundex($rawDbName) === soundex($rawQuery);
                $maxTokenSim = self::calculateSimilarity($normPhrase ?: $rawQuery, $normDbName);

                foreach ($queryTokens as $qt) {
                    foreach ($dbTokens as $dt) {
                        if (soundex($qt) !== '' && soundex($qt) === soundex($dt)) {
                            $soundexHit = true;
                        }
                        $tSim = self::calculateSimilarity($qt, $dt);
                        if ($tSim > $maxTokenSim) {
                            $maxTokenSim = $tSim;
                        }
                    }
                }

                if ($soundexHit) {
                    $isSoundex = true;
                    $score = max($score, 480 + (int) round($maxTokenSim));
                } elseif ($maxTokenSim >= 75.0) {
                    $score = max($score, 430 + (int) round($maxTokenSim));
                }
            }

            if (!empty($addr->full_address) && stripos((string) $addr->full_address, $rawQuery) !== false) {
                $score = max($score, 240);
            }
        }

        // Preserve existing Soundex badge semantics when primary name matches via Soundex
        if (!$isSoundex) {
            if ($complainant && soundex($complainantName) === soundex($rawQuery)) {
                $isSoundex = true;
            } elseif ($accused && soundex($accusedName) === soundex($rawQuery)) {
                $isSoundex = true;
            }
        }

        // 3. District, Nature, Description fallbacks
        $districtName = $petition->concernedDistrict?->district_name ?? ($complainant?->district?->district_name ?? null);
        if ($districtName && stripos($districtName, $rawQuery) !== false) {
            $score = max($score, 320);
        }
        if (!empty($petition->nature_of_petition) && stripos((string) $petition->nature_of_petition, $rawQuery) !== false) {
            $score = max($score, 240);
        }
        if (!empty($petition->description) && stripos((string) $petition->description, $rawQuery) !== false) {
            $score = max($score, 150);
        }

        $viaTag = $viaDuplicate ? " [Main of {$viaDuplicate}]" : '';
        $tag = $isSoundex ? ' [Soundex Match]' : '';
        $seatName = $petition->seat?->seat_name ?? $petition->processedBySeat?->seat_name ?? null;
        $userName = $petition->seat?->activeAssignment?->user?->name ?? $petition->processedByUser?->name ?? $petition->user?->name ?? null;
        $seatUserLabel = $seatName ? " [{$seatName}" . ($userName ? " - {$userName}" : '') . ']' : '';

        $fileNo = $petition->file_no ?: null;
        $fileLabel = $fileNo ? " [File: {$fileNo}]" : '';
        $unitPetitionNo = $petition->petition_number_at_unit ?: null;
        $unitLabel = $unitPetitionNo ? " [Unit No: {$unitPetitionNo}]" : '';
        $canViewWf = $petition->canViewWorkflowDetails($user);
        $displayStatus = !$canViewWf ? 'CPSP Processed' : str_replace('_', ' ', (string) $petition->status);

        return [
            'id' => $petition->receipt_no,
            'text' => "{$petition->receipt_no}{$fileLabel}{$unitLabel} - {$petition->nature_of_petition} ({$complainantName}){$seatUserLabel}{$viaTag}{$tag}",
            'receipt_no' => $petition->receipt_no,
            'file_no' => $fileNo,
            'petition_number_at_unit' => $unitPetitionNo,
            'date' => $petition->date_of_petition_received ? date('d-m-Y', strtotime($petition->date_of_petition_received)) : 'N/A',
            'complainant' => $complainantName,
            'accused' => $accusedName,
            'nature' => $petition->nature_of_petition,
            'district' => $districtName,
            'is_soundex' => $isSoundex,
            'seat_name' => $seatName,
            'user_name' => $userName,
            'status' => $displayStatus,
            'is_duplicate' => false,
            'original_receipt_no' => null,
            'matched_via_duplicate' => $viaDuplicate,
            '_score' => $score,
            '_sort_date' => $petition->date_of_petition_received ? (strtotime($petition->date_of_petition_received) ?: 0) : 0,
            '_sort_id' => $petition->petition_id,
        ];
    }
}

