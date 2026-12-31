<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\StoreBlockPresetRequest;
use App\Models\BlockPreset;
use App\Models\Site;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class BlockPresetController
{
    public function index(string $type): JsonResponse
    {
        return response()->json(BlockPreset::where('type', $type)->orderBy('name')->get())
            ->header('Cache-Control', 'private, no-store');
    }

    public function store(StoreBlockPresetRequest $request, string $type): JsonResponse
    {
        $data = $request->validated();
        $preset = DB::transaction(function () use ($type, $data): BlockPreset {
            Site::whereKey(Site::currentId())->lockForUpdate()->firstOrFail();
            $existing = BlockPreset::where('type', $type);
            if ($existing->count() >= 40) {
                throw ValidationException::withMessages(['name' => 'Remove a preset before saving another. Each block type can have up to 40.']);
            }
            if ($existing->where('name', $data['name'])->exists()) {
                throw ValidationException::withMessages(['name' => 'That preset name is already in use.']);
            }

            return BlockPreset::create(['type' => $type] + $data);
        }, 3);

        return response()->json($preset, 201);
    }

    public function destroy(string $type, string $id): JsonResponse
    {
        BlockPreset::where('type', $type)->findOrFail($id)->delete();

        return response()->json(null, 204);
    }
}
