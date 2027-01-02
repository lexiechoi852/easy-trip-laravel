<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Review attractions</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; font: 16px/1.5 system-ui, sans-serif; color: #1f2937; background: #f3f4f6; }
        header { position: sticky; top: 0; z-index: 1; display: flex; flex-wrap: wrap; align-items: center; gap: 8px 20px; padding: 12px 20px; background: #fff; border-bottom: 1px solid #d1d5db; }
        h1 { margin: 0; font-size: 20px; }
        nav { display: flex; gap: 4px; }
        nav a { padding: 6px 12px; border-radius: 8px; color: inherit; text-decoration: none; }
        nav a[aria-current] { background: #0e7490; color: #fff; }
        select, button { font: inherit; padding: 6px 14px; border: 1px solid #9ca3af; border-radius: 8px; background: #fff; color: inherit; }
        button { cursor: pointer; }
        button.publish { background: #0e7490; border-color: #0e7490; color: #fff; }
        button:disabled { opacity: .45; cursor: not-allowed; }
        main { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(300px, 100%), 1fr)); gap: 20px; padding: 20px; }
        .card { display: flex; flex-direction: column; padding-bottom: 16px; background: #fff; border: 1px solid #d1d5db; border-radius: 10px; overflow: hidden; }
        .card > :where(:not(a, .no-photo)) { margin: 0 16px 10px; }
        .card img, .no-photo { display: block; width: 100%; height: 210px; object-fit: cover; background: #e5e7eb; }
        .no-photo { display: grid; place-items: center; margin-bottom: 10px; color: #4b5563; }
        .card .credit { margin-top: 4px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .credit, .facts { font-size: 13px; color: #4b5563; }
        h2 { font-size: 19px; line-height: 1.3; }
        .card .facts { margin-top: -8px; }
        summary { cursor: pointer; list-style: none; }
        summary::-webkit-details-marker { display: none; }
        .toggle { color: #0e7490; text-decoration: underline; }
        .toggle::after { content: "Read all"; }
        details[open] .short { display: none; }
        details[open] .toggle::after { content: "Show less"; }
        details p { margin: 6px 0 0; }
        .toggle { white-space: nowrap; }
        .links { display: flex; gap: 14px; }
        .links a { color: #0e7490; }
        .card form { display: flex; align-items: center; gap: 8px; margin-top: auto; margin-bottom: 0; }
        .card.done { background: #f9fafb; }
        .card.done img { opacity: .45; }
        .problem { color: #b91c1c; }
        .empty { margin: 0; padding: 20px 20px 0; }
    </style>
</head>
<body>
    <header>
        <h1>Review attractions</h1>
        <nav aria-label="Status">
            @foreach (['pending' => 'To review', 'published' => 'Published', 'rejected' => 'Rejected'] as $value => $label)
                <a href="/drafts?status={{ $value }}" @if ($value === $status) aria-current="page" @endif>{{ $label }} (<span data-count="{{ $value }}">{{ $counts[$value] ?? 0 }}</span>)</a>
            @endforeach
        </nav>
        <form>
            <input type="hidden" name="status" value="{{ $status }}">
            <label>Kind
                <select name="kind" onchange="this.form.submit()">
                    <option value="">All</option>
                    @foreach ($kinds as $name => $total)
                        <option value="{{ $name }}" @selected($name === $kind)>{{ $name }} ({{ $total }})</option>
                    @endforeach
                </select>
            </label>
        </form>
    </header>

    @if ($drafts->isEmpty())
        <p class="empty">Nothing here. Run <code>php artisan attractions:import toronto</code> to find places.</p>
    @endif

    @if ($status === 'published')
        <p class="empty">Run <code>php artisan attractions:export</code> to save these for the next release.</p>
    @endif

    <main>
        @foreach ($drafts as $draft)
            @include('drafts.card')
        @endforeach
    </main>

    <script>
        // Saves without reloading, so the page keeps its place in a long list.
        const count = (status) => document.querySelector(`[data-count="${status}"]`);
        const statusOf = (card) => ['pending', 'published', 'rejected'].find((status) => card.classList.contains(status));

        document.querySelector('main').addEventListener('submit', async (event) => {
            event.preventDefault();
            const card = event.target.closest('.card');
            const body = new FormData(event.target, event.submitter);
            card.querySelectorAll('button').forEach((button) => { button.disabled = true; });

            const response = await fetch(event.target.action, { method: 'POST', body }).catch(() => null);
            if (!response || ![200, 422].includes(response.status)) {
                alert('That was not saved. Reload the page and try again.');
                card.querySelectorAll('button').forEach((button) => { button.disabled = false; });
                return;
            }

            const holder = document.createElement('div');
            holder.innerHTML = await response.text();
            const updated = holder.firstElementChild;
            const [before, after] = [statusOf(card), statusOf(updated)];
            if (before !== after) {
                count(before).textContent--;
                count(after).textContent++;
            }
            updated.classList.toggle('done', after !== @json($status));
            card.replaceWith(updated);
            updated.querySelector('button:not(:disabled)')?.focus({ preventScroll: true });
        });
    </script>
</body>
</html>
