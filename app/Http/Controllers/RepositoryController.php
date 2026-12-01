<?php

namespace App\Http\Controllers;

use App\Models\Announcement;
use App\Models\ArchivedCapstone;
use App\Models\StudentCapstoneSubmission;
use App\Support\RichText;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

class RepositoryController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->input('search', ''));
        $year = $request->input('year');
        $program = $request->input('program');
        $adviser = trim((string) $request->input('adviser', ''));
        $sort = $request->input('sort', 'newest');
        $perPage = (int) $request->input('per_page', 5);

        if (! in_array($perPage, [5, 10, 20, 50], true)) {
            $perPage = 5;
        }

        if (! in_array($sort, ['newest', 'oldest', 'title_asc', 'title_desc', 'most_viewed'], true)) {
            $sort = 'newest';
        }

        $isDashboard = $request->routeIs('dashboard');
        /*
|--------------------------------------------------------------------------
| DASHBOARD ANNOUNCEMENTS
|--------------------------------------------------------------------------
*/

        $userRole = $request->user()->role;

        $audience = match ($userRole) {
            'student' => ['all', 'students'],
            'instructor' => ['all', 'instructors'],
            'admin' => ['all', 'students', 'instructors'],
            default => [],
        };

        $announcements = Announcement::query()
            ->where('is_published', true)
            ->whereIn('audience', $audience)
            ->when($userRole === 'student', function ($query) use ($request): void {
                $query->where(function ($programQuery) use ($request): void {
                    $programQuery->whereNull('audience_program')
                        ->orWhere('audience_program', $request->user()->program);
                });
            })
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now())
            ->where(function ($query) {
                $query->whereNull('expires_at')
                    ->orWhere('expires_at', '>', now());
            })
            ->with('author')
            ->latest('published_at')
            ->get();
        /*
        |--------------------------------------------------------------------------
        | LOAD APPROVED ARCHIVED / OCR CAPSTONES
        |--------------------------------------------------------------------------
        */

        $archivedCapstones = ArchivedCapstone::where('status', 'approved')
            ->get()
            ->map(function ($item) {
                return $this->prepareLegacyCapstone($item);
            });

        $studentCapstones = StudentCapstoneSubmission::with([
            'submitter',
            'adviserUser',
            'technicalCriticUser',
            'authors.masterlistRecord',
        ])
            ->where('status', 'approved')
            ->get()
            ->map(function ($item) {
                $item->source_type = 'student';
                $item->program = $item->submitter?->program;
                $item->publication_date = $item->submitted_date;
                $item->study_year = $this->publicationYear($item->submitted_date);

                return $item;
            });

        /*
        |--------------------------------------------------------------------------
        | COMBINE ARCHIVED AND STUDENT SUBMISSIONS
        |--------------------------------------------------------------------------
        */

        $allCapstones = $archivedCapstones
            ->concat($studentCapstones)
            ->values();

        /*
        |--------------------------------------------------------------------------
        | DASHBOARD TOTAL COUNTS
        |--------------------------------------------------------------------------
        |
        | IMPORTANT:
        | These counts use the complete approved collection, not the
        | filtered or paginated results.
        |
        */

        // Combined total of all approved archived and student studies.
        $totalCapstoneStudies = $allCapstones->count();

        // Total approved BSIT / Information Technology capstones.
        $totalBsitCapstones = $allCapstones->filter(function ($item) {
            $programName = strtoupper(trim((string) ($item->program ?? '')));

            return str_contains($programName, 'BSIT')
                || str_contains($programName, 'INFORMATION TECHNOLOGY')
                || preg_match('/\bIT\b/', $programName) === 1;
        })->count();

        // Total approved CS / Computer Science theses.
        $totalCsTheses = $allCapstones->filter(function ($item) {
            $programName = strtoupper(trim((string) ($item->program ?? '')));

            return str_contains($programName, 'BSCS')
                || str_contains($programName, 'COMPUTER SCIENCE')
                || preg_match('/\bCS\b/', $programName) === 1;
        })->count();

        /*
        |--------------------------------------------------------------------------
        | AVAILABLE PUBLICATION YEAR FILTERS
        |--------------------------------------------------------------------------
        */

        $years = $allCapstones
            ->pluck('study_year')
            ->filter()
            ->unique()
            ->sortDesc()
            ->values();

        /*
        |--------------------------------------------------------------------------
        | AVAILABLE PROGRAM FILTERS
        |--------------------------------------------------------------------------
        */

        $programs = $allCapstones
            ->pluck('program')
            ->filter()
            ->map(fn ($value) => trim((string) $value))
            ->unique(fn ($value) => mb_strtolower($value))
            ->sort()
            ->values();

        /*
        |--------------------------------------------------------------------------
        | AVAILABLE ADVISER FILTERS
        |--------------------------------------------------------------------------
        */

        $advisers = $allCapstones
            ->map(fn ($item) => $this->getAdviserName($item))
            ->filter()
            ->unique(fn ($value) => mb_strtolower($value))
            ->sort()
            ->values();

        /*
        |--------------------------------------------------------------------------
        | KEYWORD SEARCH
        |--------------------------------------------------------------------------
        */

        $filteredCapstones = $allCapstones;

        if ($search !== '') {
            $keywords = collect(
                preg_split('/\s+/u', mb_strtolower($search), -1, PREG_SPLIT_NO_EMPTY)
            )->unique()->values();

            $filteredCapstones = $filteredCapstones->filter(function ($item) use ($keywords) {

                $searchableText = mb_strtolower(implode(' ', array_filter([
                    RichText::plainText($item->title ?? ''),
                    RichText::plainText($item->abstract ?? ''),
                    $item->program ?? '',
                    $this->getAdviserName($item),
                    $this->getAuthorsText($item),
                ])));

                return $keywords->contains(
                    fn ($word) => mb_stripos($searchableText, $word) !== false
                );
            });
        }

        /*
        |--------------------------------------------------------------------------
        | PUBLICATION YEAR FILTER
        |--------------------------------------------------------------------------
        */

        if ($year !== null && $year !== '') {
            $filteredCapstones = $filteredCapstones->filter(
                fn ($item) => (string) $item->study_year === (string) $year
            );
        }

        /*
        |--------------------------------------------------------------------------
        | PROGRAM FILTER
        |--------------------------------------------------------------------------
        */

        if ($program !== null && $program !== '') {
            $filteredCapstones = $filteredCapstones->filter(
                fn ($item) => mb_strtolower(trim((string) ($item->program ?? '')))
                    === mb_strtolower(trim($program))
            );
        }

        /*
        |--------------------------------------------------------------------------
        | ADVISER FILTER
        |--------------------------------------------------------------------------
        */

        if ($adviser !== '') {
            $filteredCapstones = $filteredCapstones->filter(
                fn ($item) => mb_strtolower($this->getAdviserName($item))
                    === mb_strtolower($adviser)
            );
        }

        /*
        |--------------------------------------------------------------------------
        | SORTING USING PUBLICATION DATE
        |--------------------------------------------------------------------------
        |
        | Newest: Latest publication date first.
        | Oldest: Earliest publication date first.
        | Missing dates are placed at the bottom.
        |
        | Both modern and archived capstones use publication_date.
        |
        */

        $filteredCapstones = match ($sort) {

            // Oldest publication date first.
            'oldest' => $filteredCapstones->sortBy(
                fn ($item) => $this->publicationTimestamp(
                    $item->publication_date ?? null
                ) ?? PHP_INT_MAX
            ),

            // Alphabetical order.
            'title_asc' => $filteredCapstones->sortBy(
                fn ($item) => mb_strtolower(RichText::plainText($item->title ?? ''))
            ),

            // Reverse alphabetical order.
            'title_desc' => $filteredCapstones->sortByDesc(
                fn ($item) => mb_strtolower(RichText::plainText($item->title ?? ''))
            ),

            // Highest views first.
            'most_viewed' => $filteredCapstones->sortByDesc(
                fn ($item) => (int) ($item->views_count ?? 0)
            ),

            // Newest publication date first (default).
            default => $filteredCapstones->sortByDesc(
                fn ($item) => $this->publicationTimestamp(
                    $item->publication_date ?? null
                ) ?? PHP_INT_MIN
            ),
        };

        $filteredCapstones = $filteredCapstones->values();

        /*
        |--------------------------------------------------------------------------
        | DASHBOARD FEATURED STUDIES
        |--------------------------------------------------------------------------
        */

        $dashboardStudies = [
            'best' => $allCapstones->firstWhere('is_best', true),

            'most_viewed' => $allCapstones
                ->sortByDesc('views_count')
                ->first(),
        ];

        $recentUploads = $allCapstones
            ->sortByDesc('created_at')
            ->take(4)
            ->values();

        /*
        |--------------------------------------------------------------------------
        | DASHBOARD OVERVIEW VISIBILITY
        |--------------------------------------------------------------------------
        */

        $showDashboardOverview = $isDashboard
            && $search === ''
            && empty($year)
            && empty($program)
            && $adviser === ''
            && $sort === 'newest';

        /*
        |--------------------------------------------------------------------------
        | MANUAL PAGINATION AFTER SORTING AND FILTERING
        |--------------------------------------------------------------------------
        */

        $currentPage = LengthAwarePaginator::resolveCurrentPage();

        $currentPageItems = $filteredCapstones
            ->slice(($currentPage - 1) * $perPage, $perPage)
            ->values();

        $capstones = new LengthAwarePaginator(
            $currentPageItems,
            $filteredCapstones->count(),
            $perPage,
            $currentPage,
            [
                'path' => LengthAwarePaginator::resolveCurrentPath(),
                'query' => $request->query(),
            ]
        );

        /*
        |--------------------------------------------------------------------------
        | RETURN REPOSITORY VIEW
        |--------------------------------------------------------------------------
        */

        return view('repository.index', [
            'capstones' => $capstones,

            // Search and filters.

            'search' => $search,
            'year' => $year,
            'years' => $years,
            'program' => $program,
            'programs' => $programs,
            'adviser' => $adviser,
            'advisers' => $advisers,
            'sort' => $sort,
            'perPage' => $perPage,

            // Dashboard settings.
            'isDashboard' => $isDashboard,
            'showDashboardOverview' => $showDashboardOverview,
            'dashboardStudies' => $dashboardStudies,
            'recentUploads' => $recentUploads,

            // Dashboard Number 02 metrics.
            'totalCapstoneStudies' => $totalCapstoneStudies,
            'totalBsitCapstones' => $totalBsitCapstones,
            'totalCsTheses' => $totalCsTheses,

            'announcements' => $announcements,
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | SHOW CAPSTONE DETAILS
    |--------------------------------------------------------------------------
    */

    public function show(Request $request, int $capstoneId): View
    {
        $returnParameters = $request->validate([
            'type' => ['nullable', 'in:old,student'],
            'return_to' => ['nullable', 'in:dashboard,repository,instructor_repository'],
            'search' => ['nullable', 'string', 'max:255'],
            'year' => ['nullable', 'digits:4', 'integer', 'min:1900', 'max:'.(now()->year + 1)],
            'program' => ['nullable', 'string', 'max:255'],
            'adviser' => ['nullable', 'string', 'max:255'],
            'sort' => ['nullable', 'in:newest,oldest,title_asc,title_desc,most_viewed'],
            'per_page' => ['nullable', 'integer', 'in:5,10,20,50'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $returnRoute = match ($returnParameters['return_to'] ?? null) {
            'dashboard' => 'dashboard',
            'instructor_repository' => 'instructor.repository.index',
            default => 'repository.index',
        };

        $backUrl = route($returnRoute, array_filter([
            'search' => $returnParameters['search'] ?? null,
            'year' => $returnParameters['year'] ?? null,
            'program' => $returnParameters['program'] ?? null,
            'adviser' => $returnParameters['adviser'] ?? null,
            'sort' => $returnParameters['sort'] ?? null,
            'per_page' => $returnParameters['per_page'] ?? null,
            'page' => $returnParameters['page'] ?? null,
        ], fn ($value) => $value !== null && $value !== ''));

        $type = $returnParameters['type']
            ?? (ArchivedCapstone::whereKey($capstoneId)->exists()
                ? 'old'
                : 'student');

        if ($type === 'old') {

            $capstone = ArchivedCapstone::query()
                ->where('status', 'approved')
                ->findOrFail($capstoneId);

            $capstone = $this->prepareLegacyCapstone($capstone);

            $capstone->increment('views_count');

        } elseif ($type === 'student') {
            $capstone = StudentCapstoneSubmission::with([
                'submitter',
                'adviserUser',
                'technicalCriticUser',
                'authors.masterlistRecord',
            ])
                ->where('status', 'approved')
                ->findOrFail($capstoneId);

            $capstone->source_type = 'student';
            $capstone->program = $capstone->submitter?->program;
            $capstone->publication_date = $capstone->submitted_date;
            $capstone->increment('views_count');
        }

        return view('repository.show', compact('capstone', 'backUrl'));
    }

    /*
    |--------------------------------------------------------------------------
    | EDIT CAPSTONE
    |--------------------------------------------------------------------------
    */

    public function edit(Request $request, int $capstoneId): View
    {
        $type = $request->validate([
            'type' => ['required', 'in:old'],
        ])['type'];

        $capstone = ArchivedCapstone::query()
            ->where('status', 'approved')
            ->findOrFail($capstoneId);

        return view('repository.edit', compact('capstone', 'type'));
    }

    /*
    |--------------------------------------------------------------------------
    | UPDATE CAPSTONE
    |--------------------------------------------------------------------------
    */

    public function update(Request $request, int $capstoneId): RedirectResponse
    {
        $titleHtml = RichText::sanitize($request->input('title'));
        $abstractHtml = RichText::sanitize($request->input('abstract'));
        $requestData = $request->all();
        $requestData['title'] = RichText::plainText($titleHtml);
        $requestData['abstract'] = RichText::plainText($abstractHtml);

        $validated = Validator::make($requestData, [
            'type' => ['required', 'in:old'],
            'title' => ['required', 'string', 'max:255'],
            'abstract' => ['nullable', 'string'],
            'program' => ['nullable', 'string', 'max:255'],
            'publication_date' => ['nullable', 'string', 'max:255'],
            'adviser' => ['nullable', 'string', 'max:255'],
            'institution' => ['nullable', 'string', 'max:255'],
            'authors' => ['nullable', 'string'],
        ])->validate();

        $capstone = ArchivedCapstone::query()
            ->where('status', 'approved')
            ->findOrFail($capstoneId);

        $capstone->update([
            'title' => $titleHtml,
            'abstract' => $abstractHtml,
            'program' => $validated['program'] ?? null,
            'publication_date' => $validated['publication_date'] ?? null,
            'adviser' => $validated['adviser'] ?? null,
            'institution' => $validated['institution'] ?? null,
            'authors' => isset($validated['authors'])
                ? array_map('trim', explode(',', $validated['authors']))
                : null,
        ]);

        return redirect()
            ->route('repository.show', [
                'capstoneId' => $capstone->id,
                'type' => $validated['type'],
            ])
            ->with('success', 'Capstone metadata updated successfully.');
    }

    public function destroy(Request $request, int $capstoneId): RedirectResponse
    {
        abort_unless(auth()->user()?->role === 'admin', 403);

        $type = $request->validate([
            'type' => ['required', 'in:old,student'],
        ])['type'];

        if ($type === 'old') {
            $capstone = ArchivedCapstone::query()
                ->where('status', 'approved')
                ->findOrFail($capstoneId);
            $imagePaths = array_filter([
                $capstone->metadata_image_path,
                ...($capstone->metadata_image_paths ?? []),
            ]);

            $capstone->delete();
            Storage::disk('public')->delete($imagePaths);
        } else {
            $submission = StudentCapstoneSubmission::query()
                ->where('status', 'approved')
                ->findOrFail($capstoneId);
            $filePaths = array_filter([
                $submission->study_path,
                $submission->manual_path,
                $submission->system_path,
                $submission->mentee_form_path,
                $submission->completion_certificate_path,
                $submission->english_critic_certificate_path,
                $submission->technical_critic_certificate_path,
            ]);

            $submission->delete();
            Storage::disk('private')->delete($filePaths);
        }

        return back()->with('success', 'The study was deleted from the repository.');
    }

    public function setBestStudy(Request $request, int $capstoneId): RedirectResponse
    {
        $request->validate([
            'type' => ['nullable', 'in:old'],
        ]);

        DB::transaction(function () use ($capstoneId): void {
            $capstone = ArchivedCapstone::query()
                ->where('status', 'approved')
                ->lockForUpdate()
                ->findOrFail($capstoneId);

            ArchivedCapstone::query()
                ->where('is_best', true)
                ->update(['is_best' => false]);

            $capstone->update(['is_best' => true]);
        });

        return back()->with('success', 'Best capstone study updated.');
    }

    /*
    |--------------------------------------------------------------------------
    | PUBLICATION DATE TIMESTAMP
    |--------------------------------------------------------------------------
    |
    | Converts submission dates and archived date strings into timestamps.
    | Returns null when the date is empty or invalid.
    |
    */

    private function publicationTimestamp(mixed $publicationDate): ?int
    {
        if ($publicationDate === null || trim((string) $publicationDate) === '') {
            return null;
        }

        $timestamp = strtotime((string) $publicationDate);

        return $timestamp === false ? null : $timestamp;
    }

    /*
    |--------------------------------------------------------------------------
    | LEGACY CAPSTONE PREPARATION
    |--------------------------------------------------------------------------
    */

    private function prepareLegacyCapstone(ArchivedCapstone $capstone): ArchivedCapstone
    {
        $capstone->source_type = 'old';

        $capstone->year_section = $capstone->publication_date;

        $capstone->study_year = $this->publicationYear(
            $capstone->publication_date
        );

        return $capstone;
    }

    /*
    |--------------------------------------------------------------------------
    | GET ADVISER NAME
    |--------------------------------------------------------------------------
    */

    private function getAdviserName($capstone): string
    {
        if (($capstone->source_type ?? null) === 'old') {
            return trim((string) ($capstone->adviser ?? ''));
        }

        if (($capstone->source_type ?? null) === 'student') {
            return trim(implode(' ', array_filter([
                $capstone->adviserUser?->first_name,
                $capstone->adviserUser?->last_name,
            ])));
        }

        return '';
    }

    /*
    |--------------------------------------------------------------------------
    | GET AUTHORS TEXT
    |--------------------------------------------------------------------------
    */

    private function getAuthorsText($capstone): string
    {
        $authors = $capstone->authors ?? null;

        if (is_array($authors)) {
            return implode(' ', $authors);
        }

        if (is_string($authors)) {
            return $authors;
        }

        if (($capstone->source_type ?? null) === 'student') {
            return $capstone->authors
                ->map(fn ($author): string => $author->masterlistRecord?->name
                    ?: trim(implode(' ', array_filter([
                        $author->masterlistRecord?->first_name,
                        $author->masterlistRecord?->last_name,
                    ]))))
                ->filter()
                ->implode(' ');
        }

        return '';
    }

    /*
    |--------------------------------------------------------------------------
    | EXTRACT PUBLICATION YEAR
    |--------------------------------------------------------------------------
    */

    private function publicationYear(mixed $publicationDate): ?int
    {
        if (preg_match('/\b((?:19|20)\d{2})\b/', (string) $publicationDate, $matches) !== 1) {
            return null;
        }

        return (int) $matches[1];
    }
}
