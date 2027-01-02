<article class="card {{ $draft->status }}" id="draft-{{ $draft->id }}">
    @if ($draft->image)
        <a href="{{ $draft->photoPage() }}" target="_blank" rel="noopener">
            <img src="{{ $draft->thumbnail() }}" alt="{{ $draft->name }}" loading="lazy" referrerpolicy="no-referrer">
        </a>
        <p class="credit">{{ $draft->image_artist ?? 'Unknown photographer' }}, {{ $draft->image_licence ?? 'licence unknown' }}</p>
    @else
        <div class="no-photo">No photo</div>
    @endif

    <h2>{{ $draft->name }}</h2>
    <p class="facts">{{ $draft->kind }} · Wikipedia in {{ $draft->languages }} {{ Str::plural('language', $draft->languages) }}</p>

    @if (Str::length($draft->description) > 260)
        <details>
            <summary><span class="short">{{ Str::limit($draft->description, 220) }}</span> <span class="toggle"></span></summary>
            <p>{{ $draft->description }}</p>
        </details>
    @else
        <p>{{ $draft->description }}</p>
    @endif

    <p class="links">
        <a href="{{ $draft->source_url }}" target="_blank" rel="noopener">Wikipedia</a>
        @if ($draft->url)
            <a href="{{ $draft->url }}" target="_blank" rel="noopener">Website</a>
        @endif
        <a href="https://www.openstreetmap.org/?mlat={{ $draft->latitude }}&mlon={{ $draft->longitude }}#map=16/{{ $draft->latitude }}/{{ $draft->longitude }}" target="_blank" rel="noopener">Map</a>
    </p>

    @isset($problem)
        <p class="problem" role="alert">{{ $problem }}</p>
    @endisset

    <form method="post" action="/drafts/{{ $draft->id }}">
        @csrf
        @method('patch')
        @if ($draft->status === 'pending')
            <button class="publish" name="status" value="published" @disabled(! $draft->image)>Publish</button>
            <button name="status" value="rejected">Reject</button>
        @else
            <strong role="status">{{ ucfirst($draft->status) }}</strong>
            @if ($draft->status === 'rejected' || $draft->canUnpublish())
                <button name="status" value="pending">Undo</button>
            @endif
        @endif
    </form>
</article>
