<?php

use App\Http\Controllers\ReelWorkerController;
use Illuminate\Support\Facades\Route;

Route::post('/reel-worker/claim', [ReelWorkerController::class, 'claim']);
Route::post('/reel-worker/{job}/progress', [ReelWorkerController::class, 'progress'])->whereUuid('job');
Route::post('/reel-worker/{job}/upload/{file}', [ReelWorkerController::class, 'upload'])
    ->whereUuid('job')->where('file', 'source|[0-9]{1,2}');
