<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Submitted Capstones &middot; LogiTrack</title>
    @vite(['resources/css/logitrack.css', 'resources/js/logitrack.js'])
</head>
<body class="lt-body">
    @include('components.site-navigation')

    <main class="lt-container lt-animate">
        <div class="lt-page-head">
            <span class="lt-eyebrow">{{ $audience }} Review</span>
            <h1>Submitted Capstones</h1>
            <p class="lt-page-head__sub">
                {{ $audience === 'Admin' ? 'Review student submissions and manage file access requests.' : 'Review submissions where you are the adviser or technical critic.' }}
            </p>
        </div>

        @if(session('success'))<div class="lt-alert lt-alert--success" role="status">{{ session('success') }}</div>@endif

        @if($submissions->isEmpty())
            <div class="lt-empty">
                <div class="lt-empty__title">No student submissions</div>
                <p>There are no uploaded capstone submissions to review.</p>
            </div>
        @else
            <div class="lt-table-wrap">
                <table class="lt-table">
                    <thead>
                        <tr>
                            <th>Title</th>
                            @if($audience === 'Admin')
                                <th>Submitted By</th>
                                <th>Date Submitted</th>
                                <th>Status</th>
                            @else
                                <th>Adviser</th>
                                <th>Technical Critic</th>
                                <th>Authors</th>
                            @endif
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($submissions as $submission)
                            <tr>
                                <td style="min-width: 260px;">{!! \App\Support\RichText::inline($submission->title) !!}</td>
                                @if($audience === 'Admin')
                                    <td>{{ $submission->submitter->first_name }} {{ $submission->submitter->last_name }}</td>
                                    <td>{{ $submission->submitted_date->format('M d, Y') }}</td>
                                    <td>
                                        {{ ucfirst($submission->status) }}
                                        @if($submission->pending_file_access_requests_count > 0)
                                            <span class="lt-table__sub">{{ $submission->pending_file_access_requests_count }} file access request(s) pending</span>
                                        @endif
                                    </td>
                                @else
                                    <td>{{ trim(($submission->adviserUser?->first_name ?? '').' '.($submission->adviserUser?->last_name ?? '')) ?: 'N/A' }}</td>
                                    <td>{{ trim(($submission->technicalCriticUser?->first_name ?? '').' '.($submission->technicalCriticUser?->last_name ?? '')) ?: 'N/A' }}</td>
                                    <td>
                                        @foreach($submission->authors as $author)
                                            <span class="lt-table__sub">{{ $author->masterlistRecord?->name ?: 'Unnamed student' }}</span>
                                        @endforeach
                                    </td>
                                @endif
                                <td>
                                    <a class="lt-btn lt-btn--primary lt-btn--sm" href="{{ route($audience === 'Admin' ? 'admin.student-submissions.show' : 'instructor.student-submissions.show', $submission) }}">
                                        View
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </main>
</body>
</html>
