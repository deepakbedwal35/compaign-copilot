@extends('layout')
@section('content')
<div class="workspace">
<nav>
    <div class="logo"><i><svg><use href="#plane"/></svg></i> Campaign Copilot</div>
    <a class="primary" href="/?chat=new"><span>＋</span> New chat</a>
    <label class="search"><svg><use href="#search"/></svg><input type="search" id="filter" placeholder="Search chat titles" aria-label="Search chat titles"></label>
    <h2>Chat history</h2>
    <div class="history">
        @foreach ($chats as $chat)
            <a href="/?chat={{ $chat->id }}" title="{{ $chat->title }}" @if($active?->is($chat)) aria-current="page" @endif>
                <svg><use href="#bubble"/></svg><span>{{ $chat->title }}</span>
            </a>
        @endforeach
        <p id="empty" @if($chats->isNotEmpty()) hidden @endif>{{ $chats->isEmpty() ? 'Your chats will appear here.' : 'No matching chats.' }}</p>
    </div>
    <footer>
        <i>{{ mb_strtoupper(mb_substr($brand->name, 0, 1)) }}</i>
        <div><strong>{{ $brand->name }}</strong><small>{{ auth()->user()->email }}</small></div>
        <form method="POST" action="/logout">@csrf<button aria-label="Log out" title="Log out"><svg><use href="#out"/></svg></button></form>
    </footer>
</nav>
<main class="chat">
    <header>
        <strong>{{ $active?->title ?? 'New chat' }}</strong>
        @if($active)
            <button onclick="document.getElementById('rename').showModal()" title="Rename chat" aria-label="Rename chat"><svg><use href="#edit"/></svg></button>
            <dialog id="rename">
                <form method="POST" action="{{ route('chats.rename', $active->id) }}">
                    @csrf @method('PATCH')
                    <label>Chat title<input name="title" maxlength="100" value="{{ $active->title }}" required></label>
                    <button type="button" onclick="this.closest('dialog').close()">Cancel</button>
                    <button class="primary">Save title</button>
                </form>
            </dialog>
        @endif
        <small>{{ $brand->name }}</small>
    </header>
    <section class="messages" aria-label="Conversation">
        @forelse($chatTurns as $turn)
            <div class="turn">
                <div class="question">{{ $turn->question }}</div>
                <div class="answer"><i><svg><use href="#spark"/></svg></i><div>{{ $turn->reply }}</div></div>
            </div>
        @empty
            <div class="welcome">
                <i><svg><use href="#spark"/></svg></i>
                <h1>What would you like<br>to send today?</h1>
                <p>Choose a starting point or describe your campaign.</p>
                @foreach ([
                    'Request feedback' => 'Draft a feedback request for attendees of the most recent webinar who haven’t left a review.',
                    'Thank reviewers' => 'Draft a thank-you for everyone who reviewed the most recent webinar.',
                    'Check delivery' => 'How many people received the last campaign?',
                ] as $title => $prompt)
                    <button class="prompt" data-text="{{ $prompt }}">{{ $title }} <span>↗</span></button>
                @endforeach
            </div>
        @endforelse
    </section>
    <form id="composer" action="{{ route('chat') }}" method="POST">
        @csrf
        <input type="hidden" name="chat" value="{{ $active?->id ?? 'new' }}">
        @if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
        <div class="box">
            <textarea name="message" rows="2" required maxlength="1000" aria-label="Message Copilot" placeholder="Ask Copilot or describe your campaign…">{{ old('message') }}</textarea>
            <button class="primary" aria-label="Send message"><svg><use href="#plane"/></svg></button>
        </div>
        <small id="hint" role="status">Enter to send · Shift + Enter for a new line</small>
    </form>
</main>
<aside>
    <header>Campaigns <b>{{ $campaigns->count() }}</b></header>
    <section>
        @forelse($campaigns as $campaign)
            <details @if($loop->first || $campaign->status === 'draft') open @endif>
                <summary><span class="badge {{ $campaign->status }}">{{ $campaign->status === 'approved' && $campaign->queued_at ? 'Queued' : ucfirst($campaign->status) }}</span> <small>#{{ $campaign->id }}</small><strong>{{ $campaign->name }}</strong></summary>
                <div class="copy">
                    <strong>{{ $campaign->subject }}</strong>
                    <p>{{ $campaign->message }}</p>
                    <small>{{ $campaign->delivered }} of {{ $campaign->recipients_count }} delivered</small>
                    <details class="audience" @if($campaign->status === 'draft') open @endif>
                        <summary>Recipients ({{ $campaign->recipients_count }})</summary>
                        <ul>
                            @foreach($campaign->recipients as $recipient)
                                <li>{{ $recipient->participant?->name ?? 'Unavailable' }}</li>
                            @endforeach
                        </ul>
                    </details>
                    @if($campaign->approver)
                        <small>Approved by {{ $campaign->approver->name }} · {{ $campaign->approved_at?->format('M j, Y H:i T') }}</small>
                    @endif
                    @if($campaign->status === 'draft')
                        <form method="POST" action="{{ route('campaigns.approve', $campaign->id) }}">
                            @csrf
                            <input type="hidden" name="chat" value="{{ $active?->id ?? 'new' }}">
                            <button class="primary">Approve campaign</button>
                        </form>
                    @elseif($campaign->status === 'approved' && ! $campaign->queued_at)
                        <form method="POST" action="{{ route('chat') }}">
                            @csrf
                            <input type="hidden" name="chat" value="{{ $active?->id ?? 'new' }}">
                            <button class="primary" name="message" value="Send #{{ $campaign->id }}">Send campaign #{{ $campaign->id }}</button>
                        </form>
                    @endif
                </div>
            </details>
        @empty
            <p>Your first draft will appear here for review.</p>
        @endforelse
    </section>
</aside>
</div>
<script>
const filter = document.querySelector('#filter');
filter.oninput = () => {
    const links = document.querySelectorAll('.history a');
    for (const link of links) link.hidden = !link.title.toLowerCase().includes(filter.value.toLowerCase().trim());
    document.querySelector('#empty').hidden = !!document.querySelector('.history a:not([hidden])');
};
const messages = document.querySelector('.messages');
messages.scrollTop = messages.scrollHeight;
const form = document.querySelector('#composer');
const input = form.querySelector('textarea');
document.querySelectorAll('.prompt').forEach(button => button.onclick = () => {
    input.value = button.dataset.text;
    input.focus();
});
input.onkeydown = event => {
    if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) {
        event.preventDefault();
        form.requestSubmit();
    }
};
form.onsubmit = event => {
    if (!input.value.trim() || form.dataset.busy) return event.preventDefault();
    form.dataset.busy = 'true';
    form.querySelector('button').disabled = true;
    document.querySelector('#hint').textContent = 'Working on your request…';
};
</script>
@endsection
