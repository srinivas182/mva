<?php

namespace App\Jobs;

use App\Models\ModelAsset;
use App\Services\AiMediaClient;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Inspects an uploaded model, optimises it for low-cost phones and records whether it fits
 * the budget (≤ 50,000 triangles, textures ≤ 1024 px, file ≤ 3 MB).
 */
class ProcessModelAsset implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 600;

    public function __construct(public ModelAsset $asset) {}

    public function handle(AiMediaClient $ai): void
    {
        $asset = $this->asset;
        $inspection = $ai->inspectModel($asset->original_path);
        $original = $inspection;
        $optimised = $ai->optimiseModel($asset->original_path);
        if ($optimised) {
            $path = "models/optimised/{$asset->id}.glb";
            Storage::disk('local')->put($path, base64_decode($optimised['glb_base64']));
            $inspection = $optimised['inspection'];
            $asset->optimised_path = $path;
            $asset->optimised_bytes = $inspection['bytes'];
        }
        $asset->fill([
            'triangles' => $inspection['triangles'],
            'max_texture' => $inspection['max_texture'],
            'parts' => $inspection['parts'],
            'inspection' => ['delivered' => $inspection, 'original' => $original, 'optimised' => (bool) $optimised],
            'status' => $inspection['publishable'] ? 'checked' : 'needs_fix',
            'error' => null,
        ])->save();
    }

    public function failed(Throwable $e): void
    {
        $this->asset->update(['status' => 'needs_fix', 'error' => mb_substr($e->getMessage(), 0, 1000)]);
    }
}
