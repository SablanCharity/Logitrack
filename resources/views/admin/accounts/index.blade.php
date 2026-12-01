<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Instructor Accounts &middot; LogiTrack</title>
    @vite(['resources/css/logitrack.css', 'resources/js/logitrack.js'])
</head>
<body class="lt-body">
    @include('components.site-navigation')
    <main class="lt-container lt-animate">
        <div class="lt-page-head">
            <span class="lt-eyebrow">Admin &middot; Instructor Management</span>
            <div class="lt-page-head__row">
                <div>
                    <h1>Instructor Accounts</h1>
                    <p class="lt-page-head__sub">Upload an instructor list and manage existing administrator or instructor accounts.</p>
                </div>
            </div>
        </div>
        @if(session('success'))
            <div class="lt-alert lt-alert--success" role="status"><span class="lt-alert__icon">&#10003;</span><div>{{ session('success') }}</div></div>
        @endif
        <section class="lt-card">
            <div class="lt-card__head">
                <div>
                    <h2 class="lt-card__title">Upload Instructor List</h2>
                    <p class="lt-card__desc">Use the CSV template with email and name columns, or upload a supported spreadsheet.</p>
                </div>
                <a href="{{ route('admin.accounts.template') }}" class="lt-btn lt-btn--gold">
                    <span class="material-symbols-outlined" aria-hidden="true">download</span>
                    <span>Download CSV Template</span>
                </a>
            </div>
            @if($errors->any())
                <div class="lt-alert lt-alert--error" role="alert"><span class="lt-alert__icon">!</span><div>{{ $errors->first() }}</div></div>
            @endif
            <form method="POST" action="{{ route('admin.accounts.import') }}" enctype="multipart/form-data" class="lt-form">
                @csrf
                <div class="lt-field">
                    <label for="file" class="lt-label">Instructor file</label>
                    <input id="file" type="file" name="file" accept=".csv,.txt,.xls,.xlsx" class="lt-input" required>
                    <span class="lt-hint">Each imported instructor receives a temporary password by email and must change it after signing in.</span>
                </div>
                <button type="submit" class="lt-btn lt-btn--primary">Import instructors</button>
            </form>
        </section>
        <section class="lt-card">
            <div class="lt-card__head">
                <form method="GET" action="{{ route('admin.accounts.index') }}" class="lt-input-wrap" style="max-width: 360px;">
                    <span class="material-symbols-outlined lt-input-icon" aria-hidden="true">search</span>
                    <input type="search" name="q" value="{{ $search }}" class="lt-input" placeholder="Search instructor accounts..." aria-label="Search instructor accounts">
                </form>
                @if($search !== '' && $accounts->isEmpty())
                    <div class="lt-empty lt-mt"><div class="lt-empty__title">No match found</div><p>No instructor account matches your search.</p></div>
                @endif
            </div>
            <div class="lt-table-wrap">
                <table class="lt-table" id="instructor-accounts-table">
                    <thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Status</th><th>Action</th></tr></thead>
                    <tbody>
                        @foreach($accounts as $account)
                            <tr>
                                <td>{{ $account->first_name }} {{ $account->last_name }}</td>
                                <td>{{ $account->email }}</td>
                                <td>{{ ucfirst($account->role) }}</td>
                                <td><span class="lt-badge {{ $account->is_active ? 'lt-badge--approved' : 'lt-badge--rejected' }}">{{ $account->is_active ? 'Active' : 'Disabled' }}</span></td>
                                <td>
                                    <div class="lt-actions">
                                        <a href="{{ route('admin.accounts.edit', $account) }}" class="lt-btn lt-btn--outline lt-btn--sm">Edit</a>
                                        <form method="POST" action="{{ route('admin.accounts.toggle-active', $account) }}" data-confirm="{{ $account->is_active ? 'Disable this account? The account can be activated again later.' : 'Activate this account?' }}" data-confirm-title="{{ $account->is_active ? 'Disable account' : 'Activate account' }}" data-confirm-button="{{ $account->is_active ? 'Disable' : 'Activate' }}" @if($account->is_active) data-confirm-danger @endif>@csrf @method('PATCH')<button type="submit" class="lt-btn lt-btn--outline lt-btn--sm">{{ $account->is_active ? 'Disable' : 'Activate' }}</button></form>
                                        <form method="POST" action="{{ route('admin.accounts.destroy', $account) }}" data-confirm="Delete this account permanently? It will be deactivated forever and cannot be reactivated." data-confirm-title="Delete account permanently" data-confirm-button="Delete permanently" data-confirm-danger>@csrf @method('DELETE')<button type="submit" class="lt-btn lt-btn--danger-strong lt-btn--sm">Delete</button></form>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    </main>
</body>
</html>
