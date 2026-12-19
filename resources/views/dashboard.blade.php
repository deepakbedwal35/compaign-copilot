<h1>{{ $brand->name }}</h1>
<p>Logged in as {{ auth()->user()->email }}</p>
<p>Participants: {{ $brand->participants()->count() }}</p>

<form method="POST" action="{{ route('chat') }}">
    @csrf
    <label for="message">Ask about your campaign</label>
    <input id="message" name="message" required maxlength="1000">
    <button type="submit">Ask</button>
</form>

@if (session('reply'))
    <p>{{ session('reply') }}</p>
@endif
<h2>Campaigns</h2>

@forelse ($campaigns as $campaign)
    <article>
        <h3>{{ $campaign->name }}</h3>
        <p>Subject: {{ $campaign->subject }}</p>
        <p>{{ $campaign->message }}</p>
        <p>{{ $campaign->recipients_count }} recipients · {{ $campaign->status }}</p>

        @if ($campaign->status === 'draft')
            <form method="POST" action="{{ route('campaigns.approve', $campaign->id) }}">
                @csrf
                <button type="submit">Approve campaign</button>
            </form>
        @endif
    </article>
@empty
    <p>No campaigns yet.</p>
@endforelse

<form method="POST" action="/logout">
    @csrf
    <button type="submit">Log out</button>
</form>

