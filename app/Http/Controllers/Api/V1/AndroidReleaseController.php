<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\AndroidReleaseService;
use Illuminate\Http\JsonResponse;

class AndroidReleaseController extends Controller
{
    public function __invoke(AndroidReleaseService $releases): JsonResponse
    {
        $release = $releases->current();

        return response()->json([
            'data' => [
                'version' => (string) $release['version'],
                'version_code' => (int) $release['version_code'],
                'update_url' => (string) $release['update_url'],
            ],
        ]);
    }
}
