<?php

namespace App\Services;

use App\Models\ZakatCalculation;
use App\Exceptions\DomainException;
use App\Exceptions\InvalidCollectionTransitionException;
use App\Models\CollectionPhoto;
use App\Models\CollectionRequest;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * In-kind Zakat collection: a payer requests a pickup or self-delivery, and the
 * organization moves it through the collection lifecycle (see
 * CollectionRequest::TRANSITIONS). Every step is written to the audit trail,
 * building a full chain of custody.
 */
class CollectionService
{
    public function __construct(private readonly AuditLogger $audit)
    {
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, ?User $payer): CollectionRequest
    {
        /** @var Organization $org */
        $org = Organization::query()->findOrFail($data['organization_id']);

        if ($org->status !== Organization::STATUS_ACTIVE) {
            throw new DomainException('That organization is not currently accepting collections.');
        }
        if (! $org->accepts_in_kind) {
            throw new DomainException('That organization does not accept in-kind Zakat.');
        }

        $this->guardCenter($data, $org);
        if (! empty($data['zakat_calculation_id'])
            && ! ZakatCalculation::query()->where('country_code', $org->country_code)->whereKey($data['zakat_calculation_id'])->exists()) {
            throw new DomainException('That Zakat calculation belongs to another country.');
        }

        return DB::transaction(function () use ($data, $payer, $org) {
            $collection = CollectionRequest::create([
                'reference' => $this->uniqueReference(),
                'organization_id' => $org->id,
                'collection_center_id' => $data['collection_center_id'] ?? null,
                'user_id' => $payer?->id,
                'guest_name' => $payer ? null : ($data['guest_name'] ?? null),
                'contact_phone' => $data['contact_phone'],
                'contact_alt' => $data['contact_alt'] ?? null,
                'zakat_calculation_id' => $data['zakat_calculation_id'] ?? null,
                'method' => $data['method'],
                'goods' => $data['goods'],
                'address' => $data['address'] ?? null,
                'latitude' => $data['latitude'] ?? null,
                'longitude' => $data['longitude'] ?? null,
                'location_notes' => $data['location_notes'] ?? null,
                'preferred_date' => $data['preferred_date'] ?? null,
                'preferred_time_slot' => $data['preferred_time_slot'] ?? null,
                'notes' => $data['notes'] ?? null,
                'status' => CollectionRequest::STATUS_REQUESTED,
            ]);

            $this->audit->log('collection.requested', $collection, actor: $payer,
                organizationId: $org->id);

            return $collection;
        });
    }

    /**
     * Move a collection to a new status, applying the fields relevant to that
     * step and stamping the chain-of-custody timestamps.
     *
     * @param  array<string, mixed>  $data
     */
    public function transition(CollectionRequest $collection, string $to, array $data, User $actor): CollectionRequest
    {
        if (! $collection->canTransitionTo($to)) {
            throw InvalidCollectionTransitionException::between($collection->status, $to);
        }

        $old = ['status' => $collection->status];
        $attributes = ['status' => $to] + $this->attributesFor($to, $data, $collection, $actor);

        $collection->update($attributes);

        $this->audit->log("collection.{$to}", $collection, $old, ['status' => $to], $actor,
            $collection->organization_id);

        return $collection->refresh();
    }

    /** The payer confirms the collected goods (fraud control). */
    public function confirmByPayer(CollectionRequest $collection, ?User $payer = null): CollectionRequest
    {
        // Only once the goods have actually changed hands.
        $handedOver = $collection->method === 'pickup'
            ? [CollectionRequest::STATUS_COLLECTED, CollectionRequest::STATUS_RECEIVED, CollectionRequest::STATUS_VERIFIED, CollectionRequest::STATUS_DISTRIBUTED]
            : [CollectionRequest::STATUS_RECEIVED, CollectionRequest::STATUS_VERIFIED, CollectionRequest::STATUS_DISTRIBUTED];

        if (! in_array($collection->status, $handedOver, true)) {
            throw new DomainException('You can confirm once your goods have been handed over.');
        }

        $collection->update([
            'payer_confirmed_at' => now(),
            'confirmation_method' => $collection->confirmation_method ?? 'reference',
        ]);

        $this->audit->log('collection.payer_confirmed', $collection, actor: $payer,
            organizationId: $collection->organization_id);

        return $collection;
    }

    /**
     * Issue a one-time PIN to the payer's phone so the collector can prove the
     * payer was present and consented. Returned in the response only outside
     * production (in production it is delivered by SMS).
     */
    public function issueOtp(CollectionRequest $collection, User $actor): string
    {
        $otp = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        $collection->update([
            'confirmation_otp' => Hash::make($otp),
            'confirmation_otp_expires_at' => now()->addMinutes(15),
        ]);

        $sent = $collection->contact_phone
            ? app(\App\Services\Sms\SmsSender::class)->send(
                $collection->contact_phone,
                "MyZakat: your collection confirmation code is {$otp}. It expires in 15 minutes. "
                ."Only share it with the collector in front of you. Ref {$collection->reference}",
            )
            : false;

        $this->audit->log('collection.otp_issued', $collection, actor: $actor,
            organizationId: $collection->organization_id, new: ['sms_sent' => $sent]);

        return $otp;
    }

    /** Confirm by the OTP the payer received. */
    public function confirmWithOtp(CollectionRequest $collection, string $otp, User $actor): CollectionRequest
    {
        $valid = $collection->confirmation_otp
            && $collection->confirmation_otp_expires_at
            && $collection->confirmation_otp_expires_at->isFuture()
            && Hash::check($otp, $collection->confirmation_otp);

        if (! $valid) {
            throw new DomainException('The confirmation code is invalid or has expired.');
        }

        $collection->update([
            'payer_confirmed_at' => now(),
            'confirmation_method' => 'otp',
            'confirmation_otp' => null,
            'confirmation_otp_expires_at' => null,
        ]);

        $this->audit->log('collection.payer_confirmed', $collection, [], ['method' => 'otp'], $actor,
            $collection->organization_id);

        return $collection;
    }

    /** Confirm by capturing the payer's signature on the collector's device. */
    public function confirmWithSignature(CollectionRequest $collection, string $signature, User $actor): CollectionRequest
    {
        $collection->update([
            'payer_confirmed_at' => now(),
            'confirmation_method' => 'signature',
            'confirmation_signature' => $signature,
        ]);

        $this->audit->log('collection.payer_confirmed', $collection, [], ['method' => 'signature'], $actor,
            $collection->organization_id);

        return $collection;
    }

    public function addPhoto(CollectionRequest $collection, string $url, ?string $caption, User $uploader): CollectionPhoto
    {
        $photo = $collection->photos()->create([
            'url' => $url,
            'caption' => $caption,
            'uploaded_by' => $uploader->id,
        ]);

        $this->audit->log('collection.photo_added', $collection, actor: $uploader,
            organizationId: $collection->organization_id);

        return $photo;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributesFor(string $to, array $data, CollectionRequest $collection, User $actor): array
    {
        return match ($to) {
            CollectionRequest::STATUS_SCHEDULED => [
                'scheduled_at' => $data['scheduled_at'] ?? now(),
                'assigned_collector_id' => $this->resolveCollector($data['assigned_collector_id'] ?? null, $collection),
            ],
            CollectionRequest::STATUS_COLLECTED => array_filter([
                'estimated_weight' => $data['estimated_weight'] ?? null,
                'estimated_value' => $data['estimated_value'] ?? null,
                'goods' => $data['goods'] ?? null,
                'collector_notes' => $data['collector_notes'] ?? null,
            ], fn ($v) => $v !== null) + [
                'collected_at' => now(),
                'collector_confirmed_at' => now(),
            ],
            CollectionRequest::STATUS_RECEIVED => ['received_at' => now()],
            CollectionRequest::STATUS_VERIFIED => ['verified_at' => now(), 'verified_by' => $actor->id],
            CollectionRequest::STATUS_DISTRIBUTED => ['distributed_at' => now()],
            default => [],
        };
    }

    private function resolveCollector(?string $collectorId, CollectionRequest $collection): ?string
    {
        if (! $collectorId) {
            return $collection->assigned_collector_id;
        }

        $collector = User::query()->find($collectorId);
        if (
            ! $collector
            || $collector->role !== User::ROLE_COLLECTOR
            || $collector->organization_id !== $collection->organization_id
        ) {
            throw new DomainException('The assigned collector must belong to this organization.');
        }

        return $collector->id;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function guardCenter(array $data, Organization $org): void
    {
        if (($data['method'] ?? null) !== CollectionRequest::METHOD_SELF_DELIVERY) {
            return;
        }

        $centerId = $data['collection_center_id'] ?? null;
        $center = $centerId ? $org->centers()->active()->find($centerId) : null;

        if (! $center) {
            throw new DomainException('Choose an active collection center for self-delivery.');
        }
    }

    private function uniqueReference(): string
    {
        do {
            $reference = 'COL-'.strtoupper(Str::random(8));
        } while (CollectionRequest::acrossCountries()->where('reference', $reference)->exists());

        return $reference;
    }
}
