<?php

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

use App\Http\Controllers\Admin\ServerLogController;
use App\Http\Controllers\CsvController;

Route::get('/', function () {
    return view('welcome');
});

Route::get('admin/logs/login/{account}', [ServerLogController::class, 'login'])
    ->middleware('signed')->name('admin.logs.login');

Route::get('logs', [\Rap2hpoutre\LaravelLogViewer\LogViewerController::class, 'index'])
    ->middleware('system-admin-web');

// /activities removed: replaced by the Activity page in the portal (task 12)

// Route::get('/csv', [CsvController::class, 'index']);
