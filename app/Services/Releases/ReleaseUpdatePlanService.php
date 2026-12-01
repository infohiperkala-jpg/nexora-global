<?php

declare(strict_types=1);

namespace App\Services\Releases;

use App\Models\ReleaseUpdatePlan;
use App\Models\ReleaseUpload;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

class ReleaseUpdatePlanService
{
    public function __construct(private readonly ReleaseChangePreviewService $preview)
    {
    }

    public function create(string $uploadUuid, User $user): ReleaseUpdatePlan
    {
        $upload = ReleaseUpload::query()
            ->where('upload_uuid', $uploadUuid)
            ->where('uploaded_by', $user->id)
            ->firstOrFail();

        $preview = $this->fullPreview($uploadUuid);
        $manifest = $upload->verified_manifest;
        if (! is_array($manifest)) {
            throw new InvalidArgumentException('A verified signed manifest is required to create a release plan.');
        }

        return ReleaseUpdatePlan::query()->create([
            'plan_uuid' => (string) Str::uuid(),
            'release_upload_id' => $upload->id,
            'created_by' => $user->id,
            'status' => 'prepared',
            'release_id' => $manifest['release_id'],
            'release_version' => $manifest['version'],
            'manifest_sha256' => hash('sha256', $this->canonicalJson($manifest)),
            'preview_sha256' => $this->previewHash($preview),
            'summary' => $preview['summary'],
            'preview' => [
                'changes' => $preview['changes'],
                'deletions' => $preview['deletions'],
                'pagination' => $preview['pagination'],
                'read_only' => true,
            ],
            'expires_at' => now()->addMinutes(max(5, (int) config('release.plan_ttl_minutes', 30))),
        ]);
    }

    public function revalidate(string $planUuid, User $user): ReleaseUpdatePlan
    {
        return DB::transaction(function () use ($planUuid, $user): ReleaseUpdatePlan {
            $plan = ReleaseUpdatePlan::query()
                ->where('plan_uuid', $planUuid)
                ->where('created_by', $user->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($plan->status !== 'prepared') {
                throw new InvalidArgumentException('Only a prepared release plan can be revalidated.');
            }
            if ($plan->expires_at->isPast()) {
                $plan->update(['status' => 'expired']);
                return $plan->fresh();
            }

            $upload = $plan->upload;
            if (! $upload || (int) $upload->uploaded_by !== (int) $user->id) {
                throw new RuntimeException('The release plan owner or upload record is no longer valid.');
            }

            $preview = $this->fullPreview($upload->upload_uuid);
            $manifest = $upload->verified_manifest;
            if (! is_array($manifest)) {
                throw new RuntimeException('The verified release manifest is no longer available.');
            }

            $manifestHash = hash('sha256', $this->canonicalJson($manifest));
            $previewHash = $this->previewHash($preview);
            if (! hash_equals($plan->manifest_sha256, $manifestHash)
                || ! hash_equals($plan->preview_sha256, $previewHash)) {
                $plan->update(['status' => 'stale', 'stale_at' => now()]);
                return $plan->fresh();
            }

            $plan->update(['status' => 'ready', 'validated_at' => now()]);
            return $plan->fresh();
        }, 3);
    }

    private function fullPreview(string $uploadUuid): array
    {
        $preview = $this->preview->preview($uploadUuid, 1, 10000);
        if (($preview['pagination']['total'] ?? null) !== count($preview['changes'] ?? [])) {
            throw new RuntimeException('The release change preview exceeds the supported plan inventory size.');
        }
        return $preview;
    }

    private function previewHash(array $preview): string
    {
        $snapshot = [
            'upload_id' => $preview['upload_id'],
            'release_id' => $preview['release_id'],
            'version' => $preview['version'],
            'summary' => $preview['summary'],
            'changes' => $preview['changes'],
        ];
        return hash('sha256', $this->canonicalJson($snapshot));
    }

    private function canonicalJson(array $value): string
    {
        return json_encode($this->sortRecursively($value), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    private function sortRecursively(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }
        if (array_is_list($value)) {
            return array_map(fn (mixed $item): mixed => $this->sortRecursively($item), $value);
        }
        ksort($value, SORT_STRING);
        foreach ($value as $key => $item) {
            $value[$key] = $this->sortRecursively($item);
        }
        return $value;
    }
}
