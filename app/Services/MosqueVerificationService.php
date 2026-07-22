<?php

namespace App\Services;

use App\Exceptions\DomainException;
use App\Models\Mosque;
use App\Models\User;

/**
 * Handles the admin verification lifecycle for mosques. A mosque may only move
 * out of pending once.
 */
class MosqueVerificationService
{
    public function verify(Mosque $mosque, User $admin): Mosque
    {
        $this->guardPending($mosque);

        $mosque->update([
            'verification_status' => Mosque::STATUS_VERIFIED,
            'verified_at' => now(),
            'verified_by' => $admin->id,
        ]);

        return $mosque;
    }

    public function reject(Mosque $mosque, User $admin): Mosque
    {
        $this->guardPending($mosque);

        $mosque->update([
            'verification_status' => Mosque::STATUS_REJECTED,
            'verified_at' => now(),
            'verified_by' => $admin->id,
        ]);

        return $mosque;
    }

    private function guardPending(Mosque $mosque): void
    {
        if ($mosque->verification_status !== Mosque::STATUS_PENDING) {
            throw new DomainException('Only a pending mosque can be verified or rejected.');
        }
    }
}
