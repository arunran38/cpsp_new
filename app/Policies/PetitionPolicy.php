<?php

namespace App\Policies;

use App\Models\Petition;
use App\Models\User;
use App\Services\TSectionPermissionRegistry;
use Illuminate\Auth\Access\Response;

class PetitionPolicy
{
    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return true; // Filtering is handled in the query
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, Petition $petition): bool
    {
        return $this->authorizeView($user, $petition);
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return $user->canAccess('create petitions') && 
            ($user->canAccessCpspSection() || $user->canAccessTSection() || $user->canAccess('access admin dashboard'));
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, Petition $petition): bool
    {
        if (!$user->canAccess('update petitions')) {
            return false;
        }

        // Section isolation
        if ($petition->isTSection()) {
            if (!$user->canAccessTSection()) {
                return false;
            }
        } else {
            if (!$user->canAccessCpspSection() && !$user->canAccess('access admin dashboard')) {
                if ($petition->user_id !== ($user->user_id ?? $user->id)) {
                    return false;
                }
            }
        }

        if ($user->canAccess('access admin dashboard')) {
            return true;
        }

        return $this->authorizeModification($user, $petition);
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, Petition $petition): bool
    {
        if (!$user->canAccess('delete petitions')) {
            return false;
        }

        // Section isolation
        if ($petition->isTSection()) {
            if (!$user->canAccessTSection()) {
                return false;
            }
            return $user->canAccess('access admin dashboard');
        } else {
            if (!$user->canAccessCpspSection() && !$user->canAccess('access admin dashboard')) {
                return false;
            }
        }

        if ($user->canAccess('access admin dashboard')) {
            return true;
        }

        return $this->authorizeModification($user, $petition);
    }

    /**
     * Determine whether the user can view sensitive workflow details (VR, forwardings, decisions).
     */
    public function viewWorkflow(User $user, Petition $petition): bool
    {
        return $petition->canViewWorkflowDetails($user);
    }

    /**
     * Determine whether the user can link another petition to this target petition as its original/reference.
     * CPSP-section users with link clearance can link to any active CPSP petition regardless of seat/creator.
     */
    public function linkTarget(User $user, Petition $originalPetition): bool
    {
        if (!$user->canAccess('link petitions') && !$user->canLinkRelatedPetitions()) {
            return false;
        }

        if ($originalPetition->is_returned_to_inward) {
            return false;
        }

        // Confidentiality isolation for T-Section originals
        if ($originalPetition->isTSection()) {
            if (!$user->canAccessTSection() && !$user->canAccessTSectionPending() && !$user->canAccess('access admin dashboard')) {
                return false;
            }
            return true;
        }

        // CPSP target petition: Admin or any CPSP-section cleared user with link privilege can link across all CPSP seats
        if ($user->canAccess('access admin dashboard')
            || $user->hasRole(['super admin', 'Super Admin', 'developer', 'Developer', 'admin', 'Admin'])
            || $user->canAccessCpspSection()) {
            return true;
        }

        // Cross-section link target (e.g. T-Section officer linking to a CPSP petition)
        if ($user->canLinkRelatedPetitions() && $user->canViewCpspPetitionsReadOnly()) {
            return !$originalPetition->isFromInward()
                || $originalPetition->is_cpsp_processed
                || $originalPetition->user_id === ($user->user_id ?? $user->id);
        }

        return $this->authorizeView($user, $originalPetition);
    }

    /**
     * Internal authorization logic for viewing a petition.
     */
    private function authorizeView(User $user, Petition $petition): bool
    {
        $currentSeatUser = $user->currentSeatUser();
        $currentSeat = $currentSeatUser?->seat;
        $isTSectionSeat = $currentSeat && $currentSeat->isTSection();
        $isTSectionUser = $isTSectionSeat || $user->isTSectionRole();
        $userId = $user->user_id ?? $user->id;

        // 1. T-Section Confidential / Secret Section Enforcement
        if ($petition->isTSection()) {
            if (!$user->canAccessTSection() && !$user->canAccessTSectionPending()) {
                return false;
            }
            if ($user->canAccess('access admin dashboard')) {
                return true;
            }
            if ($isTSectionSeat) {
                return $petition->seat_id === $currentSeat->seat_id || $petition->user_id === $userId;
            }
            return true;
        }

        // 2. CPSP Section: T-Section users viewing CPSP petitions
        if ($isTSectionUser && !$user->canAccessCpspSection() && !$user->canAccess('access admin dashboard')) {
            // Creator can view
            if ($petition->user_id === $userId) {
                return true;
            }
            // T-Section user with read-only clearance can view registered/processed CPSP petitions
            if ($user->canViewCpspPetitionsReadOnly()) {
                // Inward petitions: T-Section users can ONLY view inward petitions assigned to their specific T-Section seat
                if ($petition->isFromInward() && !$petition->is_cpsp_processed && !$petition->is_returned_to_inward) {
                    return $currentSeat && $petition->seat_id === $currentSeat->seat_id;
                }
                return true;
            }
            return false;
        }

        // 3. Inward Petitions: When assigned to T-Section, only assigned T-Section seat occupant can view
        if ($petition->isFromInward() && $isTSectionUser && !$user->canAccess('access admin dashboard')) {
            return $currentSeat && $petition->seat_id === $currentSeat->seat_id;
        }

        // Admin / Super Admin / Developer / Dashboard access
        if ($user->canAccess('access admin dashboard') || 
            $user->hasRole(['super admin', 'Super Admin', 'developer', 'Developer', 'admin', 'Admin']) ||
            ($currentSeat && $currentSeat->hasRole(['super admin', 'Super Admin', 'developer', 'Developer', 'admin', 'Admin']))) {
            return true;
        }

        // Check if user is the creator
        if ($petition->user_id === $userId) {
            return true;
        }

        // Check if user belongs to the seat assigned to this petition
        if ($currentSeat && $petition->seat_id === $currentSeat->seat_id) {
            return true;
        }

        // User with global view permission (e.g. CPSP with view all petitions)
        if ($user->canAccess('view all petitions') && !session('is_impersonating_seat')) {
            return true;
        }

        // Users with inward/transfer viewing permission can view inward origin petitions (within CPSP scope)
        if ($petition->isFromInward() && ($user->canAccess('view file transfer') || $user->canAccess('create inward petitions'))) {
            return true;
        }

        // If user is strictly Inward role and not admin/CPSP: restricted to their own petitions
        $isInwardUser = $user->hasRole(['inward', 'Inward']) || 
            ($currentSeat && (
                $currentSeat->hasRole(['inward', 'Inward']) || 
                str_contains(strtolower($currentSeat->seat_name), 'inward')
            ));
        $isPureInwardOnly = $isInwardUser && !$user->hasRole(['cpsp', 'CPSP']) && !($currentSeat && $currentSeat->hasRole(['cpsp', 'CPSP']));
        if ($isPureInwardOnly && !$user->canAccess('view all petitions')) {
            return false;
        }

        // CPSP seat user can view an unprocessed inward petition transferred to their seat
        if (!$petition->is_cpsp_processed && !$petition->is_returned_to_inward && $currentSeat && $petition->seat_id === $currentSeat->seat_id) {
            return true;
        }

        // If it's a duplicate, allow access if the user can access the original petition
        if ($petition->linked_petition_id) {
            $original = Petition::find($petition->linked_petition_id);
            if ($original) {
                if ($original->user_id === $userId) return true;
                if ($currentSeat && $original->seat_id === $currentSeat->seat_id) return true;
            }
        }

        return false;
    }

    /**
     * Internal authorization logic for modifying/deleting a petition.
     */
    private function authorizeModification(User $user, Petition $petition): bool
    {
        $currentSeat = $user->currentSeatUser()?->seat;
        $isTSectionUser = ($currentSeat && $currentSeat->isTSection()) || $user->isTSectionRole();

        // 1. T-Section petition modification
        if ($petition->isTSection()) {
            if (!$user->canAccessTSection() && !$user->canAccess('access admin dashboard')) {
                return false;
            }
            if ($user->canAccess('access admin dashboard')) {
                return true;
            }
            return $currentSeat && $petition->seat_id === $currentSeat->seat_id;
        }

        // 2. CPSP petition modification: T-Section users can NEVER modify CPSP petitions
        if ($isTSectionUser && !$user->canAccessCpspSection() && !$user->canAccess('access admin dashboard')) {
            return false;
        }

        // Creator can modify
        if ($petition->user_id === $user->id) {
            return true;
        }

        // User belongs to the assigned seat
        $currentSeat = $user->currentSeatUser();
        if ($currentSeat && $petition->seat_id === $currentSeat->seat_id) {
            return true;
        }

        // For unprocessed inward petition: only if assigned to current seat or unassigned
        if (!$petition->is_cpsp_processed && !$petition->is_returned_to_inward && $currentSeat) {
            if (!$petition->seat_id || $petition->seat_id === $currentSeat->seat_id) {
                return true;
            }
        }

        return false;
    }
}
