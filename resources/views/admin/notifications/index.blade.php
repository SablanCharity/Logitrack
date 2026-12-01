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

    <main class="lt-container lt-animate lt-notification-page">
        <div class="lt-page-head lt-page-head__row">
            <div>
                <span class="lt-eyebrow">Admin</span>
                <h1>Notifications</h1>
                <p class="lt-page-head__sub">New student capstone submissions and instructor file access requests.</p>
            </div>
            <div class="lt-notification-page__actions">
                <span class="lt-notification-summary" aria-live="polite">
                    <span class="material-symbols-outlined" aria-hidden="true">notifications</span>
                    <strong>{{ $unreadCount }}</strong>
                    unread
                </span>
                @if($unreadCount > 0)
                    <form method="POST" action="{{ route('admin.notifications.read-all') }}">
                        @csrf
                        @method('PATCH')
                        <button type="submit" class="lt-btn lt-btn--ghost lt-btn--sm">
                            <span class="material-symbols-outlined" aria-hidden="true">done_all</span>
                            Mark all as read
                        </button>
                    </form>
                @endif
            </div>
        </div>

        @if(session('success'))<div class="lt-alert lt-alert--success" role="status">{{ session('success') }}</div>@endif
        @if(session('error'))<div class="lt-alert lt-alert--error" role="alert">{{ session('error') }}</div>@endif

        <div class="lt-notification-list">
            @forelse($notifications as $notification)
                @php($data = $notification->data)
                <article class="lt-card lt-notification-card {{ $notification->unread() ? 'is-unread' : 'is-read' }}">
                    <div class="lt-notification-card__content">
                        <div class="lt-notification-card__heading">
                            <h2 class="lt-card__title">{{ $data['title'] ?? 'Capstone activity' }}</h2>
                            <span class="lt-notification-state {{ $notification->unread() ? 'is-unread' : 'is-read' }}">
                                {{ $notification->unread() ? 'Unread' : 'Read' }}
                            </span>
                        </div>
                        <p class="lt-notification-card__message">{{ $data['message'] ?? '' }}</p>
                        <time class="lt-notification-card__date" datetime="{{ $notification->created_at->toIso8601String() }}">
                            {{ $notification->created_at->format('M d, Y g:i A') }}
                        </time>
                    </div>
                    <div class="lt-notification-card__actions">
                        @if(!empty($data['action_url']))
                            <a class="lt-btn lt-btn--primary lt-btn--sm" href="{{ $data['action_url'] }}">
                                <span class="material-symbols-outlined" aria-hidden="true">open_in_new</span>
                                Review
                            </a>
                        @endif
                        @if($notification->unread())
                            <form method="POST" action="{{ route('admin.notifications.read', $notification->id) }}">
                                @csrf
                                @method('PATCH')
                                <button type="submit" class="lt-btn lt-btn--ghost lt-btn--sm">
                                    <span class="material-symbols-outlined" aria-hidden="true">done</span>
                                    Mark read
                                </button>
                            </form>
                        @endif
                    </div>
                </article>
            @empty
                <div class="lt-card lt-notification-empty">
                    <span class="material-symbols-outlined" aria-hidden="true">notifications_off</span>
                    <h2 class="lt-card__title">No notifications yet</h2>
                    <p>New student submissions and instructor file access requests will appear here.</p>
                </div>
            @endforelse
        </div>

        <div class="lt-pager">{{ $notifications->links() }}</div>
    </main>
</body>
</html>
