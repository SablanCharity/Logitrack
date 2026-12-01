<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ \App\Support\RichText::plainText($capstone->title) }} - LogiTrack Repository</title>
    @vite(['resources/css/logitrack.css', 'resources/js/logitrack.js'])
</head>

<body class="lt-body">

    @include('components.site-navigation')

    <main class="lt-container lt-animate">

        <a href="{{ $backUrl }}" class="lt-back">&larr; Back</a>

        <div class="lt-page-head">
            <div class="lt-page-head__row">
                <div>
                    <span class="lt-eyebrow">LogiTrack Repository</span>
                    <h1 class="rich-text-inline">{!! \App\Support\RichText::inline($capstone->title) !!}</h1>
                </div>
                <div class="lt-page-head__actions">
                    <span class="lt-badge lt-badge--approved">Approved</span>
                    @if(auth()->user()->role === 'admin' && $capstone->source_type !== 'student')
                        <a href="{{ route('admin.repository.edit', ['capstoneId' => $capstone->id, 'type' => $capstone->source_type]) }}" class="lt-btn lt-btn--outline">Edit Metadata</a>
                    @endif
                </div>
            </div>
        </div>

        <div class="lt-review">

            <div class="lt-review__stack">

                <section class="lt-card">
                    <h2 class="lt-card__title">Abstract</h2>
                    <div class="lt-doc__abstract lt-mt">{!! \App\Support\RichText::sanitize($capstone->abstract) !!}</div>
                </section>

                <section class="lt-card">
                    <h2 class="lt-card__title">Authors</h2>
                    <ul class="lt-authors lt-mt">
                    @if($capstone->source_type === 'old')
                        @foreach($capstone->authors ?? [] as $authorName)
                            <li>
                                <span class="lt-avatar">{{ strtoupper(substr($authorName, 0, 1)) }}</span>
                                {{ $authorName }}
                            </li>
                        @endforeach
                    @else
                        @foreach($capstone->authors as $author)
                            <li>
                                <span class="lt-avatar">{{ strtoupper(substr($author->masterlistRecord?->name ?? 'U', 0, 1)) }}</span>
                                {{ $author->masterlistRecord?->name ?: trim(($author->masterlistRecord?->first_name ?? '').' '.($author->masterlistRecord?->last_name ?? '')) }}
                                @if($author->is_leader)
                                    <strong>(Submitted by)</strong>
                                @endif
                            </li>
                        @endforeach
                    @endif
                    </ul>
                </section>

            </div>

            <aside class="lt-panel-sticky">

                <section class="lt-auto">
                    <div class="lt-auto__title">Capstone Information</div>

                    <div class="lt-auto__grid lt-auto__grid--stack">
                        <div class="lt-auto__item">
                            <div class="lt-auto__key">Program</div>
                            <div class="lt-auto__val">{{ match (strtoupper(trim((string) $capstone->program))) {
                                'BSIT', 'IT' => 'Bachelor of Science in Information Technology',
                                'BSCS', 'CS' => 'Bachelor of Science in Computer Science',
                                default => $capstone->program,
                            } }}</div>
                        </div>

                        <div class="lt-auto__item">
                            <div class="lt-auto__key">{{ $capstone->source_type === 'student' ? 'Date Submitted' : 'Publication Date' }}</div>
                            <div class="lt-auto__val">
                                @if(isset($capstone->source_type) && $capstone->source_type === 'old')
                                    {{ $capstone->publication_date ?? 'N/A' }}
                                @else
                                    {{ optional($capstone->publication_date)->format('F d, Y') ?? 'N/A' }}
                                @endif
                            </div>
                        </div>

                        <div class="lt-auto__item">
                            <div class="lt-auto__key">Adviser</div>
                            <div class="lt-auto__val">
                                @if($capstone->source_type === 'student')
                                    {{ trim(($capstone->adviserUser?->first_name ?? '').' '.($capstone->adviserUser?->last_name ?? '')) ?: 'N/A' }}
                                @else
                                    {{ $capstone->adviser ?? 'N/A' }}
                                @endif
                            </div>
                        </div>
                        @if($capstone->source_type === 'student')
                            <div class="lt-auto__item">
                                <div class="lt-auto__key">Technical Critic</div>
                                <div class="lt-auto__val">
                                    {{ trim(($capstone->technicalCriticUser?->first_name ?? '').' '.($capstone->technicalCriticUser?->last_name ?? '')) ?: 'N/A' }}
                                </div>
                            </div>
                        @endif
                    </div>
                </section>

                <div class="lt-repo-status">
                    <div class="lt-repo-status__label">Repository Status: <strong>Approved</strong></div>
                    <p>
                        This capstone has been reviewed and approved for inclusion
                        in the LogiTrack repository.
                    </p>
                </div>

            </aside>

        </div>

    </main>

</body>
</html>
