<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Review Extracted Metadata &middot; LogiTrack</title>
    @vite(['resources/css/logitrack.css', 'resources/js/logitrack.js'])
</head>

<body class="lt-body">

    @include('components.site-navigation')

    <main class="lt-container lt-animate">
        <a href="{{ route('ocr.upload') }}" class="lt-back">&larr; Upload Another Document</a>

        <div class="lt-page-head">
            <div class="lt-page-head__row">
                <div>
                    <span class="lt-eyebrow">OCR Verification</span>
                    <h1>Review Extracted Metadata</h1>
                </div>
                <span class="lt-badge lt-badge--verified">Status: {{ ucfirst($archivedCapstone->status) }}</span>
            </div>
            <p class="lt-page-head__sub">Verify and edit the fields extracted from the scanned document before final approval.</p>
        </div>

        @if(session('success'))
            <div class="lt-alert lt-alert--success" role="status">
                <span class="lt-alert__icon">&#10003;</span>
                <div>{{ session('success') }}</div>
            </div>
        @endif

        @if(session('error'))
            <div class="lt-alert lt-alert--error" role="alert">
                <span class="lt-alert__icon">!</span>
                <div>{{ session('error') }}</div>
            </div>
        @endif

        <div class="lt-review">
            <!-- Left Column: Form to Edit Extracted Metadata -->
            <div class="lt-review__stack">
                <section class="lt-card">
                    <h2 class="lt-card__title">Edit Metadata</h2>

                    <form method="POST" action="{{ route('ocr.update', $archivedCapstone->id) }}" class="lt-form">
                        @csrf
                        @method('PUT')

                        <div class="lt-field">
                            <label for="archived-title-editor" class="lt-label">Extracted Title</label>
                            <input type="hidden" id="title" name="title" data-label="Extracted Title" value="{{ old('title', \App\Support\RichText::editorHtml($archivedCapstone->title)) }}">
                            <div id="archived-title-editor" class="rich-text-editor" data-rich-text-editor data-input="title" data-initial-html="{{ \App\Support\RichText::editorHtml(old('title', $archivedCapstone->title)) }}"></div>
                            <span class="rich-text-error" data-rich-text-error hidden>Enter a title.</span>
                        </div>

                        <div class="lt-field">
                            <label for="archived-abstract-editor" class="lt-label">Extracted Abstract</label>
                            <input type="hidden" id="abstract" name="abstract" data-label="Extracted Abstract" value="{{ old('abstract', \App\Support\RichText::editorHtml($archivedCapstone->abstract)) }}">
                            <div id="archived-abstract-editor" class="rich-text-editor rich-text-editor--abstract" data-rich-text-editor data-input="abstract" data-initial-html="{{ \App\Support\RichText::editorHtml(old('abstract', $archivedCapstone->abstract)) }}"></div>
                            <span class="rich-text-error" data-rich-text-error hidden>Enter an abstract.</span>
                        </div>

                        <div class="lt-field">
                            <label for="authors" class="lt-label">Authors (comma separated)</label>
                            <input type="text" id="authors" name="authors" class="lt-input" value="{{ old('authors', is_array($archivedCapstone->authors) ? implode(', ', $archivedCapstone->authors) : $archivedCapstone->authors) }}">
                        </div>

                        <div class="lt-field">
                            <label for="adviser" class="lt-label">Adviser</label>
                            <input type="text" id="adviser" name="adviser" class="lt-input" value="{{ old('adviser', $archivedCapstone->adviser) }}">
                        </div>

                        <div class="lt-field">
                            <label for="program" class="lt-label">Program</label>
                            <input type="text" id="program" name="program" class="lt-input" value="{{ old('program', $archivedCapstone->program) }}">
                        </div>

                        <div class="lt-field">
                            <label for="publication_date" class="lt-label">Publication Date / Year</label>
                            <input type="text" id="publication_date" name="publication_date" class="lt-input" value="{{ old('publication_date', $archivedCapstone->publication_date) }}">
                        </div>

                        <button type="submit" class="lt-btn lt-btn--primary">Save Corrections</button>
                    </form>
                </section>
            </div>

            <!-- Right Column: Raw OCR Text & Final Approval Action -->
            <aside class="lt-panel-sticky">
                <section class="lt-card lt-review-forms">
                    <h2 class="lt-card__title">Raw OCR Extraction</h2>
                    <p class="lt-card__desc">Reference text scanned directly from the document file.</p>

                    @php
                        $imagePaths = $archivedCapstone->metadata_image_paths
                            ?? array_filter([$archivedCapstone->metadata_image_path]);
                    @endphp
                    @if($imagePaths !== [])
                        <div style="display: grid; gap: 12px; margin-bottom: 20px;">
                            @foreach($imagePaths as $imagePath)
                                <img src="{{ asset('storage/'.$imagePath) }}" alt="Uploaded archived capstone page" style="max-width: 100%; border-radius: 6px;">
                            @endforeach
                        </div>
                    @endif

                    <div style="background: #f8fafc; padding: 12px; border-radius: 6px; font-family: monospace; font-size: 12px; max-height: 250px; overflow-y: auto; margin-bottom: 20px; white-space: pre-wrap;">
                        {{ $archivedCapstone->ocr_text }}
                    </div>

                    @if(auth()->user()->role === 'admin')
                        <form method="POST" action="{{ route('ocr.approve', $archivedCapstone->id) }}">
                            @csrf
                            @method('PATCH')
                            <button type="submit" class="lt-btn lt-btn--green" style="width: 100%;">
                                Approve &amp; Push to Repository
                            </button>
                        </form>
                    @endif
                </section>
            </aside>
        </div>
    </main>

</body>
</html>
