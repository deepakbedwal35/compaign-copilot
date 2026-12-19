<?php

use App\Http\Controllers\ChatController;
use App\Models\Conversation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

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
    $chats = Conversation::forAdmin($request->user())->latest('updated_at')->latest('id')->get();
    $selected = $request->query('chat');
    abort_if($selected !== null && ! is_string($selected), 404);
    $active = $selected === 'new' ? null : ($selected === null ? $chats->first() : $chats->find($selected));
    abort_if($request->has('chat') && $selected !== 'new' && ! $active, 404);

    return view('dashboard', [
        'brand' => $brand,
        'chats' => $chats,
        'active' => $active,
        'chatTurns' => $active?->turns ?? collect(),
        'campaigns' => $brand->campaigns()
            ->with([
                'recipients.participant' => fn ($query) => $query->where('brand_id', $brand->id)->select('id', 'name'),
                'approver' => fn ($query) => $query->where('brand_id', $brand->id)->select('id', 'name'),
            ])
            ->withCount(['recipients', 'recipients as delivered' => fn ($query) => $query->whereNotNull('sent_at')])
            ->latest('created_at')->latest('id')->get(),
    ]);
})->middleware('auth')->name('dashboard');

Route::patch('/chats/{id}', function (Request $request, int $id) {
    $chat = Conversation::forAdmin($request->user())->findOrFail($id);
    $chat->title = $request->validate(['title' => 'required|string|max:100'])['title'];
    $chat->save();

    return redirect()->route('dashboard', ['chat' => $id]);
})->whereNumber('id')->middleware('auth')->name('chats.rename');

Route::post('/logout', function (Request $request) {
    Auth::logout();
    $request->session()->invalidate();
    $request->session()->regenerateToken();

    return redirect('/login');
})->middleware('auth');

Route::post('/campaigns/{id}/approve', function (Request $request, int $id) {
    $request->validate(['chat' => ['sometimes', 'regex:/^(new|[1-9][0-9]*)$/']]);
    $chatId = $request->input('chat');
    if ($chatId && $chatId !== 'new') {
        $chatId = Conversation::forAdmin($request->user())->findOrFail($chatId)->id;
    }
    $campaign = $request->user()->brand->campaigns()->findOrFail($id);

    $updated = $request->user()->brand->campaigns()
        ->whereKey($campaign->id)
        ->where('status', 'draft')
        ->update([
            'status' => 'approved',
            'approved_by' => $request->user()->id,
            'approved_at' => now(),
            'approval_chat_id' => $chatId === 'new' ? null : $chatId,
        ]);

    abort_if($updated === 0, 409, 'This campaign is no longer a draft.');

    return redirect()->route('dashboard', ['chat' => $chatId]);
})->whereNumber('id')->middleware('auth')->name('campaigns.approve');
Route::post('/chat', ChatController::class)
    ->middleware(['auth', 'throttle:10,1'])
    ->name('chat');
