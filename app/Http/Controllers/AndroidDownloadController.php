<?php

namespace App\Http\Controllers;

use App\Services\AndroidReleaseService;
use Illuminate\View\View;

class AndroidDownloadController extends Controller
{
    public function __invoke(AndroidReleaseService $releases): View
    {
        return view('android-download', ['androidRelease' => $releases->current()]);
    }
}
