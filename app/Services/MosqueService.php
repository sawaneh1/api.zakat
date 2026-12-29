<?php

namespace App\Services;

use App\Models\Mosque;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Registration/create logic for mosques. Admin verification lives separately in
 * MosqueVerificationService.
 */
class MosqueService
{
    public function __construct(private readonly AuditLogger $audit)
    {
    }

    /**
     * Register a mosque (goes to pending) and promote a plain donor to
     * mosque_admin so they can manage the mosque's campaigns.
     *
     * @param  array<string, mixed>  $data
     */
    public function register(array $data, User $user): Mosque
    {
        return DB::transaction(function () use ($data, $user) {
            $mosque = Mosque::create([
                'user_id' => $user->id,
                'name' => $data['name'],
                'location' => $data['location'],
                'registration_doc_url' => $data['registration_doc_url'] ?? null,
                'verification_status' => Mosque::STATUS_PENDING,
            ]);

            if ($user->role === User::ROLE_DONOR) {
                $user->update(['role' => User::ROLE_MOSQUE_ADMIN]);
            }

            $this->audit->log('mosque.registered', $mosque, actor: $user, new: ['name' => $mosque->name]);

            return $mosque;
        });
    }
}
