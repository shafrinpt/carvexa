<?php

namespace App\Policies;

use App\Models\InsuranceClaim;
use App\Models\InsuranceEnquiry;
use App\Models\InsurancePolicy;
use App\Models\InsuranceQuotation;
use App\Models\Media;
use App\Models\User;

class MediaPolicy
{
    private const CUSTOMER_COLLECTIONS = ['vehicle_rc', 'insurance_policy', 'insurance_enquiry', 'insurance_claim'];

    private const INSURANCE_COLLECTIONS = ['insurance_policy', 'insurance_enquiry', 'insurance_claim', 'insurance_quotation'];

    public function view(?User $user, Media $media): bool
    {
        if (! $media->isPrivate()) {
            return true;
        }
        if (! $user) {
            return false;
        }
        if ($user->hasRole(User::ROLE_ADMIN, User::ROLE_MANAGER)) {
            return true;
        }
        if ($user->hasRole(User::ROLE_STAFF)) {
            return $media->collection === 'vehicle_rc';
        }
        if ($user->hasRole(User::ROLE_PARTNER)) {
            return in_array($media->collection, self::INSURANCE_COLLECTIONS, true) && $this->belongsToPartner($media, $user);
        }

        // Customers: own uploads, or documents attached to their own records.
        return $media->uploaded_by === $user->id || $media->mediable?->user_id === $user->id;
    }

    public function upload(User $user, string $collection): bool
    {
        if ($user->isCustomer()) {
            return in_array($collection, self::CUSTOMER_COLLECTIONS, true);
        }
        if ($user->hasRole(User::ROLE_PARTNER)) {
            return in_array($collection, self::INSURANCE_COLLECTIONS, true);
        }
        if ($user->hasRole(User::ROLE_STAFF)) {
            return $collection === 'vehicle_rc';
        }

        return true; // admin, manager
    }

    public function modify(User $user, Media $media): bool
    {
        if ($user->hasRole(User::ROLE_ADMIN, User::ROLE_MANAGER)) {
            return true;
        }

        return $media->uploaded_by === $user->id;
    }

    private function belongsToPartner(Media $media, User $user): bool
    {
        $owner = $media->mediable;
        $partnerId = match (true) {
            $owner instanceof InsuranceEnquiry, $owner instanceof InsurancePolicy, $owner instanceof InsuranceClaim,
            $owner instanceof InsuranceQuotation => $owner->insurance_partner_id,
            default => null,
        };

        return $partnerId !== null && $partnerId === $user->insurance_partner_id;
    }
}
