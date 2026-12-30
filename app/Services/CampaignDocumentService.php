<?php

namespace App\Services;

use App\Exceptions\DomainException;
use App\Models\Campaign;
use App\Models\CampaignDocument;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class CampaignDocumentService
{
    public const MAX_DOCUMENTS = 15;

    public function __construct(private readonly AuditLogger $audit)
    {
    }

    public function add(Campaign $campaign, UploadedFile $file, string $type, User $owner): CampaignDocument
    {
        return DB::transaction(function () use ($campaign, $file, $type, $owner) {
            $fresh = $this->lockEditable($campaign);
            if ($fresh->documents()->count() >= self::MAX_DOCUMENTS) {
                throw new DomainException('You can add up to '.self::MAX_DOCUMENTS.' documents. Remove one first.');
            }

            // Random name on the private disk; the original name is display-only.
            $path = $file->store("campaign-documents/{$fresh->id}", CampaignDocument::DISK);
            if ($path === false) {
                throw new DomainException('The file could not be saved. Please try again.');
            }

            $document = $fresh->documents()->create([
                'type' => $type,
                'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
                'path' => $path,
                'mime_type' => $file->getMimeType(),
                'size' => $file->getSize(),
                'uploaded_by' => $owner->id,
            ]);
            $this->audit->log('campaign.document_added', $fresh, new: ['type' => $type], actor: $owner);

            return $document;
        });
    }

    public function remove(Campaign $campaign, CampaignDocument $document, User $owner): void
    {
        DB::transaction(function () use ($campaign, $document, $owner) {
            $fresh = $this->lockEditable($campaign);
            $document->delete();
            $this->audit->log('campaign.document_removed', $fresh, old: ['type' => $document->type], actor: $owner);
        });
        Storage::disk(CampaignDocument::DISK)->delete($document->path);
    }

    private function lockEditable(Campaign $campaign): Campaign
    {
        $fresh = Campaign::query()->lockForUpdate()->findOrFail($campaign->id);
        if (! $fresh->isEditableByOwner()) {
            throw new DomainException('This request has been checked, so its documents can no longer change.');
        }

        return $fresh;
    }
}
