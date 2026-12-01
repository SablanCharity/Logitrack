<?php

namespace App\Http\Controllers;

use App\Models\StudentMasterlistRecord;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class StudentMasterlistController extends Controller
{
    public function downloadTemplate(): BinaryFileResponse
    {
        return response()->download(
            public_path('student-masterlist-template.csv'),
            'student-masterlist-template.csv',
            ['Content-Type' => 'text/csv; charset=UTF-8'],
        );
    }

    public function index(Request $request): View
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'program_filter' => ['nullable', 'in:BSCS,BSIT'],
        ]);
        $search = trim((string) ($validated['search'] ?? ''));
        $programFilter = $validated['program_filter'] ?? null;

        $capstoneStatuses = DB::table('group_capstone_members')
            ->join('group_capstone_submissions', 'group_capstone_submissions.id', '=', 'group_capstone_members.group_capstone_submission_id')
            ->leftJoin('student_masterlist_records', 'student_masterlist_records.id', '=', 'group_capstone_members.student_masterlist_record_id')
            ->leftJoin('users', 'users.id', '=', 'group_capstone_members.student_id')
            ->where(function ($query): void {
                $query->whereNotNull('group_capstone_members.student_id')
                    ->orWhereNotNull('group_capstone_members.student_masterlist_record_id');
            })
            ->selectRaw('COALESCE(student_masterlist_records.student_number, users.student_number) as student_number')
            ->addSelect('group_capstone_submissions.status', 'group_capstone_submissions.updated_at')
            ->get()
            ->merge(
                DB::table('student_capstone_authors')
                    ->join('student_capstone_submissions', 'student_capstone_submissions.id', '=', 'student_capstone_authors.student_capstone_submission_id')
                    ->join('student_masterlist_records', 'student_masterlist_records.id', '=', 'student_capstone_authors.student_masterlist_record_id')
                    ->select('student_masterlist_records.student_number', 'student_capstone_submissions.status', 'student_capstone_submissions.updated_at')
                    ->get(),
            )
            ->merge(
                DB::table('student_capstone_submissions')
                    ->join('users', 'users.id', '=', 'student_capstone_submissions.submitted_by')
                    ->select('users.student_number', 'student_capstone_submissions.status', 'student_capstone_submissions.updated_at')
                    ->get(),
            )
            ->filter(fn (object $submission): bool => $submission->student_number !== null)
            ->sortByDesc('updated_at')
            ->groupBy('student_number')
            ->map(fn ($submissions): string => $submissions->first()->status);

        return view('admin.student-masterlist', [
            'records' => StudentMasterlistRecord::query()
                ->when($search !== '', function ($query) use ($search): void {
                    $query->where(function ($query) use ($search): void {
                        $query->where('student_number', 'like', "%{$search}%")
                            ->orWhere('name', 'like', "%{$search}%")
                            ->orWhere('first_name', 'like', "%{$search}%")
                            ->orWhere('last_name', 'like', "%{$search}%");
                    });
                })
                ->when($programFilter, fn ($query) => $query->where('program', $programFilter))
                ->latest()
                ->paginate(20),
            'capstoneStatuses' => $capstoneStatuses,
            'search' => $search,
            'programFilter' => $programFilter,
        ]);
    }

    public function upload(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'masterlist' => ['required', 'file', 'mimes:csv,txt', 'max:10240'],
        ]);

        $handle = fopen($validated['masterlist']->getRealPath(), 'rb');

        if ($handle === false) {
            return back()->withErrors([
                'masterlist' => 'The uploaded CSV file could not be read.',
            ]);
        }

        $required = ['student_number', 'name', 'program'];
        $headers = [];

        while (($headerRow = fgetcsv($handle)) !== false) {
            $normalizedHeaders = array_map(fn ($header): string => $this->normalizeHeader($header), $headerRow);

            if (array_diff($required, $normalizedHeaders) === []) {
                $headers = $normalizedHeaders;
                break;
            }
        }

        if ($headers === []) {
            fclose($handle);

            return back()->withErrors([
                'masterlist' => 'The CSV must include student_number, name, and program columns.',
            ]);
        }

        $rows = [];
        $studentNumbers = [];
        $duplicateRowCount = 0;
        $seenStudentNumbers = [];
        $hasInvalidProgram = false;

        while (($row = fgetcsv($handle)) !== false) {
            $row = array_slice(array_pad($row, count($headers), null), 0, count($headers));
            $data = array_combine($headers, $row);

            if (! $data || trim((string) ($data['student_number'] ?? '')) === '') {
                continue;
            }

            $studentNumber = trim((string) $data['student_number']);

            if (isset($seenStudentNumbers[$studentNumber])) {
                $duplicateRowCount++;

                continue;
            }

            $programInput = mb_strtolower(trim((string) ($data['program'] ?? '')));
            $program = match ($programInput) {
                'bscs', 'bachelor of science in computer studies', 'bachelor of science in computer science' => 'BSCS',
                'bsit', 'bachelor of science in information technology' => 'BSIT',
                default => strtoupper(trim((string) ($data['program'] ?? ''))),
            };
            $data['student_number'] = $studentNumber;
            $data['program'] = $program;
            $rows[] = $data;

            if (! in_array($program, ['BSCS', 'BSIT'], true)) {
                $hasInvalidProgram = true;
            }

            $studentNumbers[] = $studentNumber;
            $seenStudentNumbers[$studentNumber] = true;
        }

        fclose($handle);

        if ($hasInvalidProgram) {
            return back()->withErrors([
                'masterlist' => 'Every student row must have BSCS or BSIT in the program column.',
            ]);
        }

        $existingStudentNumbers = array_fill_keys(
            StudentMasterlistRecord::query()
                ->whereIn('student_number', $studentNumbers)
                ->pluck('student_number')
                ->all(),
            true,
        );
        $newRows = [];

        foreach ($rows as $data) {
            if (isset($existingStudentNumbers[$data['student_number']])) {
                $duplicateRowCount++;

                continue;
            }

            $newRows[] = $data;
        }

        if ($newRows === []) {
            if ($duplicateRowCount > 0) {
                return back()->with('warning', $this->duplicateWarning($duplicateRowCount));
            }

            return back()->with('success', 'Masterlist uploaded successfully. All extracted students are enrolled and available for registration.');
        }

        DB::transaction(function () use ($newRows, $validated): void {
            foreach ($newRows as $data) {
                StudentMasterlistRecord::create([
                    'student_number' => $data['student_number'],
                    'name' => trim((string) ($data['name'] ?? '')) ?: null,
                    'email' => trim((string) ($data['email'] ?? '')) ?: null,
                    'program' => $data['program'],
                    'status' => 'listed',
                    'source_file' => $validated['masterlist']->getClientOriginalName(),
                ]);
            }
        });

        $response = back()->with('success', 'Masterlist uploaded successfully. All extracted students are enrolled and available for registration.');

        if ($duplicateRowCount > 0) {
            $response->with('warning', $this->duplicateWarning($duplicateRowCount));
        }

        return $response;
    }

    private function normalizeHeader(mixed $header): string
    {
        return trim(
            strtolower(preg_replace('/[^a-z0-9]+/i', '_', trim((string) $header)) ?? ''),
            '_',
        );
    }

    private function duplicateWarning(int $duplicateRowCount): string
    {
        return sprintf(
            'Duplicate student records cannot be added. %d duplicate row%s were skipped; existing records were left unchanged.',
            $duplicateRowCount,
            $duplicateRowCount === 1 ? '' : 's',
        );
    }

    public function destroy(Request $request, StudentMasterlistRecord $record): RedirectResponse
    {
        abort_unless($request->user()?->role === 'admin', 403);

        $record->delete();

        return back()->with('success', 'Student masterlist record deleted. Any existing student account remains active.');
    }

    public function destroySelected(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->role === 'admin', 403);

        $validated = $request->validate([
            'records' => ['required', 'array', 'min:1'],
            'records.*' => ['required', 'integer', 'distinct', 'exists:student_masterlist_records,id'],
        ]);

        $deletedCount = DB::transaction(fn (): int => StudentMasterlistRecord::query()
            ->whereKey($validated['records'])
            ->delete());

        return back()->with('success', sprintf(
            '%d student masterlist record%s deleted. Existing student accounts remain active.',
            $deletedCount,
            $deletedCount === 1 ? '' : 's',
        ));
    }
}
