<?php

use App\Http\Controllers\LabelController;
use App\Http\Controllers\McpController;
use App\Http\Controllers\OidcController;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;

// 入口はログイン後の画面（公開デモのときだけ説明ページ）
Route::get('/', fn () => config('kfactorydesk.demo') ? view('demo-landing') : redirect('/admin'));

// Google Workspace／Microsoft 365 で入る（KFACTORYDESK_AUTH が google か microsoft のときだけ）
Route::middleware(['web', 'throttle:30,1'])->group(function () {
    Route::get('/auth/oidc', [OidcController::class, 'redirect'])->name('oidc.redirect');
    Route::get('/auth/oidc/callback', [OidcController::class, 'callback'])->name('oidc.callback');
});

// 看板・ラベル・棚番の印刷（ログインしている人だけ）
Route::middleware(['web', \Filament\Http\Middleware\Authenticate::class])->group(function () {
    Route::get('/labels/order/{order}', [LabelController::class, 'order'])->name('labels.order');
    Route::get('/labels/racks', [LabelController::class, 'racks'])->name('labels.racks');
});

// AI の入口（MCP・JSON-RPC）。合言葉（KFACTORYDESK_MCP_TOKEN）が無ければ使えない
Route::post('/mcp', McpController::class)->withoutMiddleware([PreventRequestForgery::class, ValidateCsrfToken::class])->middleware('throttle:120,1');
