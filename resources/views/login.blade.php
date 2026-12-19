<h1>Campaign Copilot</h1>

<form method="POST" action="/login">
    @csrf
    <label>Email <input type="email" name="email" value="{{ old('email') }}" required></label>
    <label>Password <input type="password" name="password" required></label>
    <button type="submit">Log in</button>
</form>

@if ($errors->any())
    <p>{{ $errors->first() }}</p>
@endif