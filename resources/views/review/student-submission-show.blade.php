<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ \App\Support\RichText::plainText($submission->title) }} &middot; LogiTrack</title>
    @vite(['resources/css/logitrack.css', 'resources/js/logitrack.js'])
</head>
<body class="lt-body">
    @include('components.site-navigation')

    <main class="lt-container lt-container--narrow lt-animate">
        <a href="{{ url()->previous() }}" class="lt-back">&larr; Back to submissions</a>
        <div class="lt-page-head">
            <span class="lt-eyebrow">Submitted Capstone</span>
            <h1 class="rich-text-inline">{!! \App\Support\RichText::inline($submission->title) !!}</h1>
            @if(auth()->user()->role === 'admin')
                <p class="lt-page-head__sub">
                    Submitted by {{ $submission->submitter->first_name }} {{ $submission->submitter->last_name }}
                    @if($submission->submitter->student_number)({{ $submission->submitter->student_number }})@endif
                    on {{ $submission->submitted_date->format('F d, Y') }}.
                </p>
            @endif
        </div>

        @if(session('success'))<div class="lt-alert lt-alert--success" role="status">{{ session('success') }}</div>@endif
        @if(session('error'))<div class="lt-alert lt-alert--error" role="alert">{{ session('error') }}</div>@endif

        <section class="lt-card">
            <h2 class="lt-card__title">Abstract</h2>
            <div>{!! \App\Support\RichText::sanitize($submission->abstract) !!}</div>
        </section>

        <section class="lt-card lt-mt-lg">
            <h2 class="lt-card__title">Authors</h2>
            @if($submission->authors->isEmpty())
                <p class="lt-hint">No authors were added to this submission.</p>
            @else
                <ul>
                    @foreach($submission->authors as $author)
                        <li>
                            {{ $author->masterlistRecord?->name ?: 'Unnamed student' }}
                            @if($author->masterlistRecord?->student_number)({{ $author->masterlistRecord->student_number }})@endif
                            @if($author->is_leader)<strong>&middot; Submitted by</strong>@endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        <section class="lt-card lt-mt-lg">
            <h2 class="lt-card__title">Adviser</h2>
            <p>{{ $submission->adviserUser ? trim($submission->adviserUser->first_name.' '.$submission->adviserUser->last_name) : 'Not specified' }}</p>
        </section>

        <section class="lt-card lt-mt-lg">
            <h2 class="lt-card__title">Technical Critic</h2>
            <p>{{ $submission->technicalCriticUser ? trim($submission->technicalCriticUser->first_name.' '.$submission->technicalCriticUser->last_name) : 'Not specified' }}</p>
        </section>

        <section class="lt-card lt-mt-lg">
            <h2 class="lt-card__title">Submitted Files</h2>
            <div class="lt-form">
                @if(auth()->user()->role === 'admin')
                    @foreach([
                        'study' => 'Full Study (PDF)',
                        'manual' => 'System Manual (PDF)',
                        'system' => 'System Files (ZIP)',
                        'mentee-form' => 'Mentee Form',
                        'completion-certificate' => 'Certificate of Completion',
                        'english-critic-certificate' => 'English Critic Certificate',
                        'technical-critic-certificate' => 'Technical Critic Certification',
                    ] as $file => $label)
                        @if($submission->filePath($file))
                            <div class="lt-form__actions">
                                <span>{{ $label }}</span>
                                <a class="lt-btn lt-btn--primary lt-btn--sm" href="{{ route('admin.student-submissions.preview', [$submission, 'file' => $file]) }}" target="_blank" rel="noopener">Preview</a>
                            </div>
                        @endif
                    @endforeach
                @else
                    @foreach([
                        'completion-certificate' => 'Certificate of Completion',
                        'technical-critic-certificate' => 'Technical Critic Certification',
                        'english-critic-certificate' => 'English Critic Certificate',
                    ] as $file => $label)
                        @if($submission->filePath($file))
                            <div class="lt-form__actions">
                                <span>{{ $label }}</span>
                                <a class="lt-btn lt-btn--primary lt-btn--sm" href="{{ route('instructor.student-submissions.preview', [$submission, 'file' => $file]) }}" target="_blank" rel="noopener">Preview</a>
                            </div>
                        @endif
                    @endforeach

                    <h3 class="lt-card__title lt-mt-lg">Other submission files</h3>
                    <p class="lt-card__desc">Request administrator approval to preview these files.</p>
                    @foreach([
                        'study' => 'Full Study (PDF)',
                        'manual' => 'System Manual (PDF)',
                        'system' => 'System Files (ZIP)',
                        'mentee-form' => 'Mentee Form',
                    ] as $file => $label)
                        @if($submission->filePath($file))
                            @php
                                $fileRequest = $submission->fileAccessRequests
                                    ->where('instructor_id', auth()->id())
                                    ->where('file_key', $file)
                                    ->sortByDesc('id')
                                    ->first();
                            @endphp
                            <div class="lt-form__actions">
                                <span>{{ $label }}</span>
                                @if($fileRequest?->status === 'approved')
                                    <a class="lt-btn lt-btn--primary lt-btn--sm" href="{{ route('instructor.student-submissions.preview', [$submission, 'file' => $file]) }}" target="_blank" rel="noopener">Preview</a>
                                @elseif($fileRequest?->status === 'pending')
                                    <span class="lt-badge">Awaiting admin review</span>
                                @else
                                    <form method="POST" action="{{ route('instructor.student-submissions.file-access-requests.store', $submission) }}">
                                        @csrf
                                        <input type="hidden" name="file" value="{{ $file }}">
                                        <button type="submit" class="lt-btn lt-btn--outline lt-btn--sm">{{ $fileRequest?->status === 'rejected' ? 'Request again' : 'Request access' }}</button>
                                    </form>
                                @endif
                            </div>
                        @endif
                    @endforeach
                @endif
            </div>
        </section>

        @if(auth()->user()->role === 'admin')
            <section class="lt-card lt-mt-lg">
                <h2 class="lt-card__title">Instructor file access requests</h2>
                @forelse($submission->fileAccessRequests->sortByDesc('id') as $accessRequest)
                    <div class="lt-form__actions">
                        <span>
                            {{ $accessRequest->instructor?->first_name }} {{ $accessRequest->instructor?->last_name }} requested
                            {{ ['study' => 'Full Study', 'manual' => 'System Manual', 'system' => 'System Files', 'mentee-form' => 'Mentee Form'][$accessRequest->file_key] ?? $accessRequest->file_key }}.
                            Status: {{ ucfirst($accessRequest->status) }}
                        </span>
                        @if($accessRequest->status === 'pending')
                            <form method="POST" action="{{ route('admin.student-submissions.file-access-requests.update', [$submission, $accessRequest]) }}">
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="decision" value="approved">
                                <button type="submit" class="lt-btn lt-btn--primary lt-btn--sm">Approve</button>
                            </form>
                            <form method="POST" action="{{ route('admin.student-submissions.file-access-requests.update', [$submission, $accessRequest]) }}">
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="decision" value="rejected">
                                <button type="submit" class="lt-btn lt-btn--danger lt-btn--sm">Reject</button>
                            </form>
                        @endif
                    </div>
                @empty
                    <p class="lt-hint">There are no instructor file access requests for this submission.</p>
                @endforelse
            </section>

            <section class="lt-card lt-mt-lg">
                <h2 class="lt-card__title">Repository action</h2>
                <p class="lt-card__desc">Approve this submission and make it visible in the LogiTrack repository.</p>
                @if($submission->status === 'approved')
                    <div class="lt-alert lt-alert--success" role="status">This capstone is already in the repository.</div>
                @else
                    <form method="POST" action="{{ route('admin.student-submissions.add-to-repository', $submission) }}">
                        @csrf
                        @method('PATCH')
                        <button type="submit" class="lt-btn lt-btn--primary">Add to repository</button>
                    </form>
                @endif
            </section>

            @if($submission->status === 'submitted')
                <section class="lt-card lt-mt-lg">
                    <h2 class="lt-card__title">Return for correction</h2>
                    <p class="lt-card__desc">Explain what the student needs to correct before resubmitting.</p>
                    <form method="POST" action="{{ route('admin.student-submissions.return', $submission) }}" class="lt-form">
                        @csrf
                        @method('PATCH')
                        <div class="lt-field">
                            <label for="return_reason" class="lt-label">Return reason</label>
                            <textarea id="return_reason" name="return_reason" class="lt-textarea" rows="5" maxlength="1000" required>{{ old('return_reason') }}</textarea>
                        </div>
                        <button type="submit" class="lt-btn lt-btn--danger-strong">Return capstone</button>
                    </form>
                </section>
            @endif
        @endif
    </main>
</body>
</html>
