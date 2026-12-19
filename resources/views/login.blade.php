@extends('layout')
@section('content')
<main class="login">
<form method="POST" action="/login">
    @csrf
    <div class="logo"><i><svg><use href="#plane"/></svg></i> Campaign Copilot</div>
    <h1>Welcome back</h1>
    <p>Sign in to your brand workspace.</p>
    <label>Email address<input type="email" name="email" value="{{ old('email') }}" autocomplete="username" required></label>
    <label>Password<input type="password" name="password" autocomplete="current-password" required></label>
    @if ($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
    <button class="primary">Sign in</button>
</form>
</main>
@endsection
