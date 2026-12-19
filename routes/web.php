<?php

use App\Http\Controllers\ChatController;
use App\Models\ChatTurn;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

// Route::get('/', function () {
//     return view('welcome');
// });

Route::view('/login', 'login')->name('login');
Route::post('/login', function (Request $request) {
    $credentials = $request->validate([
        'email' => ['required', 'email'],
        'password' => ['required', 'string'],
    ]);

    if (! Auth::attempt($credentials)) {
        return back()->withErrors(['email' => 'Incorrect email or password.'])
            ->onlyInput('email');
    }

    $request->session()->regenerate();

    return redirect('/');
})->middleware('throttle:5,1');

Route::get('/', function (Request $request) {
    $brand = $request->user()->brand;

    return view('dashboard', [
        'brand' => $brand,
        'chatTurns' => ChatTurn::forAdmin($request->user())->orderBy('id')->get(),
        'campaigns' => $brand->campaigns()
            ->withCount('recipients')
            ->latest('id')
            ->get(),
    ]);
})->middleware('auth');

Route::post('/logout', function (Request $request) {
    Auth::logout();
    $request->session()->invalidate();
    $request->session()->regenerateToken();

    return redirect('/login');
})->middleware('auth');

Route::post('/campaigns/{id}/approve', function (Request $request, int $id) {
    $campaign = $request->user()->brand->campaigns()->findOrFail($id);

    $updated = $campaign->newQuery()
        ->whereKey($campaign->id)
        ->where('status', 'draft')
        ->update(['status' => 'approved']);

    abort_if($updated === 0, 409, 'This campaign is no longer a draft.');
    $request->session()->put('approved_campaign_id', $campaign->id);

    return redirect('/');
})->whereNumber('id')->middleware('auth')->name('campaigns.approve');
Route::post('/chat', ChatController::class)
    ->middleware(['auth', 'throttle:10,1'])
    ->name('chat');
