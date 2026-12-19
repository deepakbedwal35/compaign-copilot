<h1>{{ $brand->name }}</h1>
<p>Logged in as {{ auth()->user()->email }}</p>
<p>Participants: {{ $brand->participants()->count() }}</p>

<form method="POST" action="/logout">
    @csrf
    <button type="submit">Log out</button>
</form>