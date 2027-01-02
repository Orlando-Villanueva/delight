<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\BookProgressService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class BooksController extends Controller
{
    public function __invoke(Request $request, BookProgressService $progressService): Response
    {
        /** @var User $user */
        $user = $request->user();
        $progress = $progressService->getOverallProgress($user);

        return Inertia::render('Books', ['bookProgress' => $progressService->localizedBookProgress($progress, $user)]);
    }
}
