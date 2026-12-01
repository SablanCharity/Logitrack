<?php

namespace App\Http\Controllers;

use App\Models\ArchivedCapstone;
use App\Models\StudentCapstoneSubmission;
use App\Services\Ocr\MetadataExtractionService;
use App\Services\Ocr\TesseractService;
use App\Support\RichText;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

class ArchivedCapstoneController extends Controller
{
    // Show upload form for scanning old capstones
    public function create()
    {
        if (auth()->user()?->role !== 'admin') {
            abort(403, 'Unauthorized action.');
        }

        return view('ocr.upload');
    }

    // Handle image upload, run Tesseract and Metadata Extraction
    public function store(Request $request, TesseractService $tesseract, MetadataExtractionService $extractor)
    {
        if (auth()->user()?->role !== 'admin') {
            abort(403, 'Unauthorized action.');
        }

        $validated = $request->validate([
            'images' => ['required', 'array', 'min:1', 'max:2'],
            'images.*' => ['required', 'image', 'mimes:jpeg,png,jpg', 'max:10240'],
        ]);

        try {
            $imagePaths = [];
            $textPages = [];

            foreach ($validated['images'] as $image) {
                $imagePath = $image->store('ocr_uploads', 'local');
                $imagePaths[] = $imagePath;
                $textPages[] = $tesseract->extractText(Storage::disk('local')->path($imagePath));
            }

            $imagePath = $imagePaths[0];
            $rawText = implode("\n\n", $textPages);

            // Extract structured metadata
            $metadata = $extractor->extract($rawText);

            // Save as a pending old capstone record for human review
            $archivedCapstone = ArchivedCapstone::create([
                'title' => $metadata['title'] ?? '',
                'abstract' => $metadata['abstract'],
                'authors' => $metadata['authors'],
                'adviser' => $metadata['adviser'],
                'program' => $metadata['program'],
                'department' => $metadata['department'],
                'institution' => $metadata['institution'],
                'publication_date' => $metadata['publication_date'],
                'metadata_image_path' => $imagePath,
                'metadata_image_paths' => $imagePaths,
                'ocr_text' => $rawText,
                'status' => 'pending',
            ]);

            return redirect()->route('ocr.review', $archivedCapstone->id)
                ->with('success', 'OCR processing complete. Please review and verify the extracted metadata.');

        } catch (\Exception $e) {
            return back()->withErrors(['images' => 'OCR processing failed: '.$e->getMessage()]);
        }
    }

    // Display the human review and verification form
    public function review(ArchivedCapstone $archivedCapstone)
    {
        if (! in_array(auth()->user()?->role, ['admin', 'ojt'])) {
            abort(403, 'Unauthorized action.');
        }

        return view('ocr.review', compact('archivedCapstone'));
    }

    // Update/Correct the extracted metadata after human review
    public function update(Request $request, ArchivedCapstone $archivedCapstone)
    {
        if (! in_array(auth()->user()?->role, ['admin', 'ojt'])) {
            abort(403, 'Unauthorized action.');
        }

        if (auth()->user()?->role === 'ojt' && $archivedCapstone->status === 'approved') {
            abort(403, 'Approved capstones cannot be changed by OJTs.');
        }

        $titleHtml = RichText::sanitize($request->input('title'));
        $abstractHtml = RichText::sanitize($request->input('abstract'));
        $requestData = $request->all();
        $requestData['title'] = RichText::plainText($titleHtml);
        $requestData['abstract'] = RichText::plainText($abstractHtml);

        $validated = Validator::make($requestData, [
            'title' => ['required', 'string', 'max:255'],
            'abstract' => ['nullable', 'string'],
            'authors' => ['nullable', 'string'],
            'adviser' => ['nullable', 'string', 'max:255'],
            'program' => ['nullable', 'string', 'max:255'],
            'department' => ['nullable', 'string', 'max:255'],
            'institution' => ['nullable', 'string', 'max:255'],
            'publication_date' => ['nullable', 'string', 'max:255'],
        ])->validate();

        $validated['title'] = $titleHtml;
        $validated['abstract'] = $abstractHtml;

        if (isset($validated['authors']) && is_string($validated['authors'])) {
            $validated['authors'] = array_map('trim', explode(',', $validated['authors']));
        }

        $archivedCapstone->update([
            ...$validated,
            'status' => 'reviewed',
            'reviewed_by' => auth()->id(),
            'reviewed_at' => now(),
        ]);

        return redirect()->route('ocr.review', $archivedCapstone->id)
            ->with('success', 'Capstone metadata successfully updated and marked as reviewed.');
    }

    // Final Admin approval to officially push/recognize into the repository flow
    public function approve(ArchivedCapstone $archivedCapstone)
    {
        if (auth()->user()?->role !== 'admin') {
            abort(403, 'Only administrators can approve capstones into the final repository.');
        }

        if ($this->hasRepositoryDuplicate($archivedCapstone)) {
            return redirect()
                ->route('ocr.review', $archivedCapstone)
                ->with('error', 'This capstone duplicates a study already published in the repository. It cannot be approved.');
        }

        $archivedCapstone->update([
            'status' => 'approved',
            'approved_by' => auth()->id(),
            'approved_at' => now(),
        ]);

        return redirect()->route('repository.index')
            ->with('success', 'Old capstone successfully approved and added to the repository.');
    }

    private function hasRepositoryDuplicate(ArchivedCapstone $archivedCapstone): bool
    {
        $archivedMetadata = [
            'title' => $this->normalizeMetadataValue($archivedCapstone->title),
            'abstract' => $this->normalizeMetadataValue($archivedCapstone->abstract),
            'program' => $this->normalizeMetadataValue($archivedCapstone->program),
            'publication_date' => $this->normalizePublicationDate($archivedCapstone->publication_date),
        ];

        $approvedArchivedCapstones = ArchivedCapstone::query()
            ->where('status', 'approved')
            ->where('id', '!=', $archivedCapstone->id)
            ->get(['title', 'abstract', 'program', 'publication_date']);

        foreach ($approvedArchivedCapstones as $approvedCapstone) {
            if ($archivedMetadata === [
                'title' => $this->normalizeMetadataValue($approvedCapstone->title),
                'abstract' => $this->normalizeMetadataValue($approvedCapstone->abstract),
                'program' => $this->normalizeMetadataValue($approvedCapstone->program),
                'publication_date' => $this->normalizePublicationDate($approvedCapstone->publication_date),
            ]) {
                return true;
            }
        }

        $approvedStudentSubmissions = StudentCapstoneSubmission::query()
            ->with('submitter')
            ->where('status', 'approved')
            ->get();

        foreach ($approvedStudentSubmissions as $approvedCapstone) {
            if ($archivedMetadata === [
                'title' => $this->normalizeMetadataValue($approvedCapstone->title),
                'abstract' => $this->normalizeMetadataValue($approvedCapstone->abstract),
                'program' => $this->normalizeMetadataValue($approvedCapstone->submitter?->program),
                'publication_date' => $this->normalizePublicationDate($approvedCapstone->submitted_date),
            ]) {
                return true;
            }
        }

        return false;
    }

    private function normalizeMetadataValue(?string $value): string
    {
        return strtolower(trim(preg_replace('/\s+/', ' ', RichText::plainText($value)) ?? ''));
    }

    private function normalizePublicationDate(mixed $value): string
    {
        $normalizedValue = $this->normalizeMetadataValue((string) $value);
        $timestamp = strtotime($normalizedValue);

        return $timestamp === false
            ? $normalizedValue
            : date('Y-m-d', $timestamp);
    }
}
