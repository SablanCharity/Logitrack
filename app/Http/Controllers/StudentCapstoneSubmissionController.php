<?php

namespace App\Http\Controllers;

use App\Mail\StudentCapstoneSubmissionStatusUpdated;
use App\Mail\StudentCapstoneFileAccessDecision;
use App\Models\CapstoneSubmissionWindow;
use App\Models\StudentCapstoneAuthor;
use App\Models\StudentCapstoneFileAccessRequest;
use App\Models\StudentCapstoneSubmission;
use App\Models\StudentMasterlistRecord;
use App\Models\User;
use App\Notifications\AdminCapstoneActivity;
use App\Rules\ValidZipFile;
use App\Support\RichText;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;
use Throwable;

class StudentCapstoneSubmissionController extends Controller
{
    public function create(): View
    {
        $submitterMasterlistRecord = StudentMasterlistRecord::query()
            ->where('program', auth()->user()->program)
            ->where('student_number', auth()->user()->student_number)
            ->first();
        $submission = auth()->user()->studentCapstoneSubmissions()->latest()->first();

        if ($submission === null && $submitterMasterlistRecord !== null) {
            $submission = StudentCapstoneSubmission::query()
                ->whereHas('authors', function ($query) use ($submitterMasterlistRecord): void {
                    $query->where('student_masterlist_record_id', $submitterMasterlistRecord->id);
                })
                ->latest()
                ->first();
        }

        $instructors = User::query()
            ->where('role', 'instructor')
            ->where('is_approved', true)
            ->where('is_active', true)
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->get();

        return view('student.submission-create', [
            'submissionWindow' => CapstoneSubmissionWindow::current(),
            'submission' => $submission,
            'canEditReturnedSubmission' => $submission?->status === 'returned'
                && $submission->submitted_by === auth()->id(),
            'masterlistRecords' => StudentMasterlistRecord::query()
                ->where('program', auth()->user()->program)
                ->whereNotIn('id', StudentCapstoneAuthor::query()->select('student_masterlist_record_id'))
                ->whereNotIn('student_number', User::query()
                    ->whereNotNull('student_number')
                    ->whereHas('studentCapstoneSubmissions')
                    ->select('student_number'))
                ->orderBy('name')
                ->orderBy('student_number')
                ->get(),
            'submitterMasterlistRecord' => $submitterMasterlistRecord,
            'instructors' => $instructors,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        if (! CapstoneSubmissionWindow::current()->isCurrentlyOpen()) {
            return back()->with('error', 'Capstone submissions are currently closed. Please check the submission dates or contact the administrator.');
        }

        $titleHtml = RichText::sanitize($request->input('title'));
        $abstractHtml = RichText::sanitize($request->input('abstract'));
        $requestData = $request->all();
        $requestData['title'] = RichText::plainText($titleHtml);
        $requestData['abstract'] = RichText::plainText($abstractHtml);

        $validated = Validator::make($requestData, [
            'title' => ['required', 'string', 'max:255'],
            'abstract' => ['required', 'string'],
            'adviser' => ['required', 'integer', 'exists:users,id'],
            'technical_critic' => ['required', 'integer', 'exists:users,id'],
            'submitted_date' => ['required', 'date'],
            'authors' => ['required', 'array', 'min:1', 'max:3'],
            'authors.*' => ['required', 'integer', 'distinct'],
            'study' => ['required', 'file', 'mimes:pdf', 'max:51200'],
            'manual' => ['required', 'file', 'mimes:pdf', 'max:51200'],
            'system' => ['required', 'file', new ValidZipFile, 'max:204800'],
            'mentee_form' => ['required', 'file', 'mimes:pdf,doc,docx', 'max:20480'],
            'completion_certificate' => ['required', 'file', 'mimes:pdf', 'max:20480'],
            'english_critic_certificate' => ['required', 'file', 'mimes:pdf', 'max:20480'],
            'technical_critic_certificate' => ['required', 'file', 'mimes:pdf', 'max:20480'],
        ])->validate();

        $adviser = User::query()
            ->whereKey($validated['adviser'])
            ->where('role', 'instructor')
            ->where('is_approved', true)
            ->where('is_active', true)
            ->first();

        if (! $adviser) {
            return back()->withInput()->withErrors([
                'adviser' => 'Select an active approved instructor as the adviser.',
            ]);
        }

        $technicalCritic = User::query()
            ->whereKey($validated['technical_critic'])
            ->where('role', 'instructor')
            ->where('is_approved', true)
            ->where('is_active', true)
            ->first();

        if (! $technicalCritic) {
            return back()->withInput()->withErrors([
                'technical_critic' => 'Select an active approved instructor as the technical critic.',
            ]);
        }

        $submitterRecord = StudentMasterlistRecord::query()
            ->where('program', auth()->user()->program)
            ->where('student_number', auth()->user()->student_number)
            ->first();

        if (! $submitterRecord) {
            return back()->withInput()->withErrors([
                'authors' => 'Your student record could not be found in the selected program masterlist.',
            ]);
        }

        $authorIds = collect($validated['authors'])
            ->push($submitterRecord->id)
            ->unique()
            ->values();

        if ($authorIds->count() > 3) {
            return back()->withInput()->withErrors([
                'authors' => 'The submitting student must be included among the maximum of 3 authors.',
            ]);
        }

        $contentHash = hash('sha256', $this->normalize($validated['title']).'|'.$this->normalize($validated['abstract']));
        $storedPaths = [];

        try {
            $submission = DB::transaction(function () use ($validated, $titleHtml, $abstractHtml, $adviser, $technicalCritic, $authorIds, $contentHash, &$storedPaths): StudentCapstoneSubmission|RedirectResponse {
                $authors = StudentMasterlistRecord::query()
                    ->where('program', auth()->user()->program)
                    ->whereIn('id', $authorIds)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id');

                if ($authors->count() !== $authorIds->count()) {
                    return back()->withInput()->withErrors([
                        'authors' => 'Every author must be selected from your program masterlist.',
                    ]);
                }

                $hasExistingSubmission = StudentCapstoneSubmission::query()
                    ->where('submitted_by', auth()->id())
                    ->orWhereHas('authors', function ($query) use ($authorIds): void {
                        $query->whereIn('student_masterlist_record_id', $authorIds);
                    })
                    ->exists();

                if ($hasExistingSubmission) {
                    return back()->withInput()->withErrors([
                        'authors' => 'You or one or more selected students have already been included in a capstone submission. Each student may participate in only one submission.',
                    ]);
                }

                if (StudentCapstoneSubmission::query()->where('content_hash', $contentHash)->exists()) {
                    return back()->withInput()->withErrors([
                        'title' => 'This title and abstract have already been submitted. Please check your title and abstract because the same study is already on record.',
                    ]);
                }

                $directory = 'capstone-submissions/'.auth()->id();
                $studyPath = $validated['study']->store($directory, 'private');
                $storedPaths[] = $studyPath;
                $manualPath = $validated['manual']->store($directory, 'private');
                $storedPaths[] = $manualPath;
                $systemPath = $validated['system']->store($directory, 'private');
                $storedPaths[] = $systemPath;
                $menteeFormPath = $validated['mentee_form']->store($directory, 'private');
                $storedPaths[] = $menteeFormPath;
                $completionCertificatePath = $validated['completion_certificate']->store($directory, 'private');
                $storedPaths[] = $completionCertificatePath;
                $englishCriticCertificatePath = $validated['english_critic_certificate']->store($directory, 'private');
                $storedPaths[] = $englishCriticCertificatePath;
                $technicalCriticCertificatePath = $validated['technical_critic_certificate']->store($directory, 'private');
                $storedPaths[] = $technicalCriticCertificatePath;

                $submission = StudentCapstoneSubmission::create([
                    'submitted_by' => auth()->id(),
                    'title' => $titleHtml,
                    'abstract' => $abstractHtml,
                    'adviser' => $adviser->id,
                    'technical_critic' => $technicalCritic->id,
                    'content_hash' => $contentHash,
                    'submitted_date' => $validated['submitted_date'],
                    'study_path' => $studyPath,
                    'manual_path' => $manualPath,
                    'system_path' => $systemPath,
                    'mentee_form_path' => $menteeFormPath,
                    'completion_certificate_path' => $completionCertificatePath,
                    'english_critic_certificate_path' => $englishCriticCertificatePath,
                    'technical_critic_certificate_path' => $technicalCriticCertificatePath,
                    'status' => 'submitted',
                ]);

                $users = User::query()
                    ->whereIn('student_number', $authors->pluck('student_number'))
                    ->get()
                    ->keyBy('student_number');

                $authors->each(function (StudentMasterlistRecord $author) use ($submission, $users): void {
                    $user = $users->get($author->student_number);

                    StudentCapstoneAuthor::create([
                        'student_capstone_submission_id' => $submission->id,
                        'student_masterlist_record_id' => $author->id,
                        'user_id' => $user?->id,
                        'is_leader' => $user?->is(auth()->user()) ?? false,
                    ]);
                });

                return $submission;
            });
        } catch (QueryException $exception) {
            if ($storedPaths !== []) {
                Storage::disk('private')->delete($storedPaths);
            }

            if (! $this->isDuplicateContentHash($exception)) {
                throw $exception;
            }

            return back()->withInput()->withErrors([
                'title' => 'This title and abstract have already been submitted. Please check your title and abstract because the same study is already on record.',
            ]);
        }

        if ($submission instanceof RedirectResponse) {
            return $submission;
        }

        $this->notifyAdmins([
            'event' => 'capstone_submitted',
            'title' => 'New capstone submission',
            'message' => 'A student submitted "'.RichText::plainText($submission->title).'" for review.',
            'submission_id' => $submission->id,
            'action_url' => route('admin.student-submissions.show', $submission),
        ]);

        $this->emailStatusUpdate($submission);

        return redirect()->route('student.submissions.create')
            ->with('success', 'Your complete capstone submission was uploaded successfully.');
    }

    public function update(Request $request, StudentCapstoneSubmission $submission): RedirectResponse
    {
        abort_unless($submission->submitted_by === auth()->id(), 403);
        abort_unless($submission->status === 'returned', 403);

        if (! CapstoneSubmissionWindow::current()->isCurrentlyOpen()) {
            return back()->with('error', 'Capstone submissions are currently closed. Please check the submission dates or contact the administrator.');
        }

        $titleHtml = RichText::sanitize($request->input('title'));
        $abstractHtml = RichText::sanitize($request->input('abstract'));
        $requestData = $request->all();
        $requestData['title'] = RichText::plainText($titleHtml);
        $requestData['abstract'] = RichText::plainText($abstractHtml);

        $validated = Validator::make($requestData, [
            'title' => ['required', 'string', 'max:255'],
            'abstract' => ['required', 'string'],
            'adviser' => ['required', 'integer', 'exists:users,id'],
            'technical_critic' => ['required', 'integer', 'exists:users,id'],
            'submitted_date' => ['required', 'date'],
            'study' => ['nullable', 'file', 'mimes:pdf', 'max:51200'],
            'manual' => ['nullable', 'file', 'mimes:pdf', 'max:51200'],
            'system' => ['nullable', 'file', new ValidZipFile, 'max:204800'],
            'mentee_form' => ['nullable', 'file', 'mimes:pdf,doc,docx', 'max:20480'],
            'completion_certificate' => ['nullable', 'file', 'mimes:pdf', 'max:20480'],
            'english_critic_certificate' => ['nullable', 'file', 'mimes:pdf', 'max:20480'],
            'technical_critic_certificate' => ['nullable', 'file', 'mimes:pdf', 'max:20480'],
        ])->validate();

        $adviser = User::query()
            ->whereKey($validated['adviser'])
            ->where('role', 'instructor')
            ->where('is_approved', true)
            ->where('is_active', true)
            ->first();

        if (! $adviser) {
            return back()->withInput()->withErrors([
                'adviser' => 'Select an active approved instructor as the adviser.',
            ]);
        }

        $technicalCritic = User::query()
            ->whereKey($validated['technical_critic'])
            ->where('role', 'instructor')
            ->where('is_approved', true)
            ->where('is_active', true)
            ->first();

        if (! $technicalCritic) {
            return back()->withInput()->withErrors([
                'technical_critic' => 'Select an active approved instructor as the technical critic.',
            ]);
        }

        $contentHash = hash('sha256', $this->normalize($validated['title']).'|'.$this->normalize($validated['abstract']));

        if (StudentCapstoneSubmission::query()
            ->where('content_hash', $contentHash)
            ->where('id', '!=', $submission->id)
            ->exists()) {
            return back()->withInput()->withErrors([
                'title' => 'This title and abstract have already been submitted. Please check your title and abstract because the same study is already on record.',
            ]);
        }

        $storedPaths = [];
        $previousPaths = [];

        try {
            $updated = DB::transaction(function () use ($validated, $titleHtml, $abstractHtml, $adviser, $technicalCritic, $submission, $contentHash, &$storedPaths, &$previousPaths): bool {
                $lockedSubmission = StudentCapstoneSubmission::query()
                    ->whereKey($submission->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($lockedSubmission->submitted_by !== auth()->id() || $lockedSubmission->status !== 'returned') {
                    return false;
                }

                $attributes = [
                    'title' => $titleHtml,
                    'abstract' => $abstractHtml,
                    'adviser' => $adviser->id,
                    'technical_critic' => $technicalCritic->id,
                    'content_hash' => $contentHash,
                    'submitted_date' => $validated['submitted_date'],
                    'status' => 'submitted',
                    'return_reason' => null,
                ];
                $directory = 'capstone-submissions/'.auth()->id();

                foreach ([
                    'study' => 'study_path',
                    'manual' => 'manual_path',
                    'system' => 'system_path',
                    'mentee_form' => 'mentee_form_path',
                    'completion_certificate' => 'completion_certificate_path',
                    'english_critic_certificate' => 'english_critic_certificate_path',
                    'technical_critic_certificate' => 'technical_critic_certificate_path',
                ] as $field => $pathColumn) {
                    if (! isset($validated[$field])) {
                        continue;
                    }

                    $newPath = $validated[$field]->store($directory, 'private');
                    $storedPaths[] = $newPath;
                    $previousPaths[] = $lockedSubmission->{$pathColumn};
                    $attributes[$pathColumn] = $newPath;
                }

                $lockedSubmission->update($attributes);

                return true;
            });
        } catch (QueryException $exception) {
            if ($storedPaths !== []) {
                Storage::disk('private')->delete($storedPaths);
            }

            if (! $this->isDuplicateContentHash($exception)) {
                throw $exception;
            }

            return back()->withInput()->withErrors([
                'title' => 'This title and abstract have already been submitted. Please check your title and abstract because the same study is already on record.',
            ]);
        }

        if (! $updated) {
            if ($storedPaths !== []) {
                Storage::disk('private')->delete($storedPaths);
            }

            abort(403);
        }

        if ($previousPaths !== []) {
            Storage::disk('private')->delete($previousPaths);
        }

        $this->notifyAdmins([
            'event' => 'capstone_resubmitted',
            'title' => 'Capstone resubmitted',
            'message' => 'A student resubmitted "'.RichText::plainText($submission->title).'" for review.',
            'submission_id' => $submission->id,
            'action_url' => route('admin.student-submissions.show', $submission),
        ]);

        $this->emailStatusUpdate($submission->refresh());

        return redirect()->route('student.submissions.create')
            ->with('success', 'Your changes were resubmitted for review.');
    }

    public function instructorIndex(): View
    {
        abort_unless(auth()->user()->role === 'instructor', 403);

        return view('review.student-submissions', [
            'submissions' => StudentCapstoneSubmission::with([
                'adviserUser',
                'technicalCriticUser',
                'authors.masterlistRecord',
            ])
                ->where(function ($query): void {
                    $query->where('adviser', auth()->id())
                        ->orWhere('technical_critic', auth()->id());
                })
                ->latest()
                ->get(),
            'audience' => 'Instructor',
        ]);
    }

    public function adminIndex(): View
    {
        $this->ensureReviewer();

        return view('review.student-submissions', [
            'submissions' => StudentCapstoneSubmission::with('submitter')
                ->withCount([
                    'fileAccessRequests as pending_file_access_requests_count' => fn ($query) => $query->where('status', 'pending'),
                ])
                ->latest()
                ->get(),
            'audience' => 'Admin',
        ]);
    }

    public function show(StudentCapstoneSubmission $submission): View
    {
        $this->ensureSubmissionAccess($submission);

        $submission->loadMissing([
            'submitter',
            'adviserUser',
            'technicalCriticUser',
            'authors.masterlistRecord',
            'fileAccessRequests.instructor',
            'fileAccessRequests.reviewer',
        ]);

        return view('review.student-submission-show', compact('submission'));
    }

    public function preview(StudentCapstoneSubmission $submission, string $file)
    {
        $this->ensureSubmissionAccess($submission);

        $restrictedFiles = ['study', 'manual', 'system', 'mentee-form'];

        if (auth()->user()->role === 'instructor' && in_array($file, $restrictedFiles, true)) {
            $hasAccess = $submission->fileAccessRequests()
                ->where('instructor_id', auth()->id())
                ->where('file_key', $file)
                ->where('status', 'approved')
                ->exists();

            abort_unless($hasAccess, 403, 'Admin approval is required to preview this file.');
        } elseif (auth()->user()->role === 'instructor'
            && ! in_array($file, ['completion-certificate', 'english-critic-certificate', 'technical-critic-certificate'], true)) {
            abort(403);
        }

        $path = $submission->filePath($file);

        abort_unless($path && Storage::disk('private')->exists($path), 404);

        return response()->file(Storage::disk('private')->path($path), [
            'Content-Disposition' => 'inline; filename="'.basename($path).'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store, no-cache, must-revalidate',
        ]);
    }

    public function requestFileAccess(Request $request, StudentCapstoneSubmission $submission): RedirectResponse
    {
        $this->ensureSubmissionAccess($submission);
        abort_unless(auth()->user()->role === 'instructor', 403);

        $file = $request->validate([
            'file' => ['required', 'in:study,manual,system,mentee-form'],
        ])['file'];

        $requests = $submission->fileAccessRequests()
            ->where('instructor_id', auth()->id())
            ->where('file_key', $file);

        if ((clone $requests)->where('status', 'approved')->exists()) {
            return back()->with('success', 'You already have access to this file.');
        }

        if ((clone $requests)->where('status', 'pending')->exists()) {
            return back()->with('success', 'Your access request is already awaiting admin review.');
        }

        $accessRequest = $submission->fileAccessRequests()->create([
            'instructor_id' => auth()->id(),
            'file_key' => $file,
            'status' => 'pending',
        ]);

        $this->notifyAdmins([
            'event' => 'file_access_requested',
            'title' => 'Instructor file access request',
            'message' => auth()->user()->first_name.' '.auth()->user()->last_name.' requested access to '.$this->fileLabel($file).' for "'.RichText::plainText($submission->title).'".',
            'submission_id' => $submission->id,
            'file_access_request_id' => $accessRequest->id,
            'action_url' => route('admin.student-submissions.show', $submission),
        ]);

        return back()->with('success', 'Your file access request was sent to the administrator.');
    }

    public function decideFileAccessRequest(
        Request $request,
        StudentCapstoneSubmission $submission,
        StudentCapstoneFileAccessRequest $accessRequest
    ): RedirectResponse {
        abort_unless(auth()->user()->role === 'admin', 403);
        abort_unless((int) $accessRequest->student_capstone_submission_id === (int) $submission->id, 404);
        abort_unless($accessRequest->status === 'pending', 409, 'This request has already been reviewed.');

        $decision = $request->validate([
            'decision' => ['required', 'in:approved,rejected'],
        ])['decision'];

        $accessRequest->update([
            'status' => $decision,
            'reviewed_by' => auth()->id(),
            'reviewed_at' => now(),
        ]);

        $accessRequest->loadMissing(['instructor', 'submission']);

        try {
            Mail::to($accessRequest->instructor->email)
                ->send(new StudentCapstoneFileAccessDecision($accessRequest));
        } catch (Throwable $exception) {
            Log::warning('Instructor file access decision email could not be sent.', [
                'file_access_request_id' => $accessRequest->id,
                'instructor_id' => $accessRequest->instructor_id,
                'exception' => $exception::class,
            ]);

            return back()->with('success', 'File access request '.$decision.'.')
                ->with('error', 'The decision was saved, but the instructor email could not be sent.');
        }

        return back()->with('success', 'File access request '.$decision.'. The instructor was notified by email.');
    }

    public function returnSubmission(Request $request, StudentCapstoneSubmission $submission): RedirectResponse
    {
        abort_unless(auth()->user()->role === 'admin', 403);

        if ($submission->status !== 'submitted') {
            return back()->with('error', 'Only a newly submitted capstone can be returned. The student must resubmit it before it can be returned again.');
        }

        $validated = $request->validate([
            'return_reason' => ['required', 'string', 'max:1000'],
        ]);

        $submission->update([
            'status' => 'returned',
            'return_reason' => $validated['return_reason'],
        ]);
        $this->emailStatusUpdate($submission);

        return redirect()
            ->route('admin.student-submissions.show', $submission)
            ->with('success', 'The capstone was returned to the student for correction.');
    }

    public function addToRepository(StudentCapstoneSubmission $submission): RedirectResponse
    {
        abort_unless(auth()->user()->role === 'admin', 403);

        if ($submission->status === 'approved') {
            return back()->with('error', 'This capstone is already in the repository.');
        }

        $submission->update([
            'status' => 'approved',
            'return_reason' => null,
        ]);
        $this->emailStatusUpdate($submission);

        return redirect()
            ->route('repository.show', [
                'capstoneId' => $submission->id,
                'type' => 'student',
            ])
            ->with('success', 'The capstone was added to the repository.');
    }

    private function ensureReviewer(): void
    {
        abort_unless(in_array(auth()->user()->role, ['admin', 'instructor'], true), 403);
    }

    private function notifyAdmins(array $activity): void
    {
        User::query()
            ->where('role', 'admin')
            ->where('is_active', true)
            ->get()
            ->each(fn (User $admin) => $admin->notify(new AdminCapstoneActivity($activity)));
    }

    private function fileLabel(string $file): string
    {
        return [
            'study' => 'the full study',
            'manual' => 'the system manual',
            'system' => 'the system files',
            'mentee-form' => 'the mentee form',
        ][$file] ?? 'a submission file';
    }

    private function ensureSubmissionAccess(
        StudentCapstoneSubmission $submission
    ): void {
        $user = auth()->user();

        abort_unless(
            $user && in_array($user->role, ['admin', 'instructor'], true),
            403
        );

        // Administrators can access all submissions.
        if ($user->role === 'admin') {
            return;
        }

        // Instructors can only access submissions assigned to them.
        abort_unless(
            (int) $submission->adviser === (int) $user->id
                || (int) $submission->technical_critic === (int) $user->id,
            403
        );
    }

    private function emailStatusUpdate(StudentCapstoneSubmission $submission): void
    {
        $submission->loadMissing('submitter');

        Mail::to($submission->submitter->email)
            ->send(new StudentCapstoneSubmissionStatusUpdated($submission));
    }

    private function normalize(string $value): string
    {
        return preg_replace('/\s+/', ' ', mb_strtolower(trim($value))) ?? trim($value);
    }

    private function isDuplicateContentHash(QueryException $exception): bool
    {
        return str_contains($exception->getMessage(), 'student_capstone_submissions_content_hash_unique')
            || str_contains($exception->getMessage(), 'student_capstone_submissions.content_hash');
    }
}
