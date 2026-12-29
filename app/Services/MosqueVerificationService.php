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
    public function __construct(private readonly AuditLogger $audit)
    {
    }

    public function verify(Mosque $mosque, User $admin): Mosque
    {
        return $this->transition($mosque, Mosque::STATUS_VERIFIED, $admin, 'mosque.verified');
    }

    public function reject(Mosque $mosque, User $admin): Mosque
    {
        return $this->transition($mosque, Mosque::STATUS_REJECTED, $admin, 'mosque.rejected');
    }

    private function transition(Mosque $mosque, string $status, User $admin, string $action): Mosque
    {
        $this->guardPending($mosque);

        $old = ['verification_status' => $mosque->verification_status];
        $mosque->update([
            'verification_status' => $status,
            'verified_at' => now(),
            'verified_by' => $admin->id,
        ]);

        $this->audit->log($action, $mosque, $old, ['verification_status' => $status], $admin);

        return $mosque;
    }

    private function guardPending(Mosque $mosque): void
    {
        if ($mosque->verification_status !== Mosque::STATUS_PENDING) {
            throw new DomainException('Only a pending mosque can be verified or rejected.');
        }
    }
}
