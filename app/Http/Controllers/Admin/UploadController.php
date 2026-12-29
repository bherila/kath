<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreFileRequest;
use App\Http\Requests\StorePhotoRequest;
use App\Http\Requests\StoreTrackRequest;
use App\Models\Upload;
use Illuminate\Http\JsonResponse;
use InvalidArgumentException;

/** Takes photos, attachments and tracks from the editor. Answers with what the block should keep. */
class UploadController extends Controller
{
    public function photo(StorePhotoRequest $request): JsonResponse
    {
        try {
            return response()->json(Upload::storePhoto($request->file('photo'), $request->user())->forBlock(), 201);
        } catch (InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }
    }

    public function file(StoreFileRequest $request): JsonResponse
    {
        return response()->json(Upload::storeFile($request->file('file'), $request->user())->forBlock(), 201);
    }

    public function track(StoreTrackRequest $request): JsonResponse
    {
        try {
            return response()->json(Upload::storeTrack($request->file('track'), $request->user())->forBlock(), 201);
        } catch (InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }
    }
}
