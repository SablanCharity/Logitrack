<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Notifications &middot; LogiTrack</title>
    @vite(['resources/css/logitrack.css', 'resources/js/logitrack.js'])
</head>
<body class="lt-body">
    @include('components.site-navigation')

    <main class="lt-container lt-animate">
        <div class="lt-page-head">
            <span class="lt-eyebrow">Admin</span>
            <h1>Notifications</h1>
            <p class="lt-page-head__sub">New student capstone submissions and instructor file access requests.</p>
        </div>

        @if(session('success'))<div class="lt-alert lt-alert--success" role="status">{{ session('success') }}</div>@endif
        @if(session('error'))<div class="lt-alert lt-alert--error" role="alert">{{ session('error') }}</div>@endif

        @if($unreadCount > 0)
            <form method="POST" action="{{ route('admin.notifications.read-all') }}" class="lt-mb-lg">
                @csrf
                @method('PATCH')
                <button type="submit" class="lt-btn lt-btn--outline">Mark all as read</button>
            </form>
        @endif

        @forelse($notifications as $notification)
            @php($data = $notification->data)
            <section class="lt-card lt-mb-lg" style="border-left: 4px solid {{ $notification->unread() ? 'var(--lt-primary, #176b5b)' : 'transparent' }}">
                <div class="lt-page-head__row">
                    <div>
                        <h2 class="lt-card__title">{{ $data['title'] ?? 'Capstone activity' }}</h2>
                        <p>{{ $data['message'] ?? '' }}</p>
                        <span class="lt-hint">{{ $notification->created_at->format('M d, Y g:i A') }} · {{ $notification->unread() ? 'Unread' : 'Read' }}</span>
                    </div>
                    <div class="lt-page-head__actions">
                        @if(!empty($data['action_url']))
                            <a class="lt-btn lt-btn--primary lt-btn--sm" href="{{ $data['action_url'] }}">Review</a>
                        @endif
                        @if($notification->unread())
                            <form method="POST" action="{{ route('admin.notifications.read', $notification->id) }}">
                                @csrf
                                @method('PATCH')
                                <button type="submit" class="lt-btn lt-btn--outline lt-btn--sm">Mark read</button>
                            </form>
                        @endif
                    </div>
                </div>
            </section>
        @empty
            <div class="lt-empty">
                <div class="lt-empty__title">No notifications yet</div>
                <p>New student submissions and instructor file access requests will appear here.</p>
            </div>
        @endforelse

        {{ $notifications->links() }}
    </main>
</body>
</html>
