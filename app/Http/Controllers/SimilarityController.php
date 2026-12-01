<?php

namespace App\Http\Controllers;

use App\Models\ArchivedCapstone;
use App\Models\StudentCapstoneSubmission;
use App\Services\CapstoneRecommendationService;
use App\Services\SimilarityService;
use App\Support\RichText;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;

class SimilarityController extends Controller
{
    public function __construct(
        protected SimilarityService $similarityService,
        protected CapstoneRecommendationService $recommendationService
    ) {}

    /**
     * Display the Similarity Checker form.
     */
    public function index(Request $request): View
    {
        $user = $request->user();
        abort_if($user->role === 'admin', 403, 'Similarity checking is not available to administrators.');

        return view('similarity.index');
    }

    /**
     * Analyze the proposed study against approved studies
     * in the repository and generate alternative project ideas.
     */
    public function check(Request $request): View|RedirectResponse
    {
        abort_if($request->user()->role === 'admin', 403, 'Similarity checking is not available to administrators.');
        /*
         * Validate the proposed study.
         */
        $validated = $request->validate([
            'title' => [
                'required',
                'string',
                'max:255',
            ],

            'abstract' => [
                'required',
                'string',
                'min:'.config(
                    'similarity.minimum_text_length',
                    20
                ),
            ],
        ]);

        /*
         * Combine the title and abstract for analysis.
         */
        $title = RichText::plainText($validated['title']);
        $abstract = RichText::plainText($validated['abstract']);
        $proposedText = trim($title.' '.$abstract);

        $studentStudies = StudentCapstoneSubmission::query()
            ->where('status', 'approved')
            ->get()
            ->map(function (StudentCapstoneSubmission $study): array {
                return [
                    'id' => $study->id,
                    'title' => RichText::plainText($study->title ?? ''),
                    'abstract' => RichText::plainText($study->abstract ?? ''),
                    'type' => 'student',
                    'study' => $study,
                ];
            });

        /*
         * Retrieve approved OCR/old repository studies.
         */
        $oldStudies = ArchivedCapstone::query()
            ->where('status', 'approved')
            ->get()
            ->map(function (ArchivedCapstone $study): array {
                return [
                    'id' => $study->id,
                    'title' => RichText::plainText($study->title ?? ''),
                    'abstract' => RichText::plainText($study->abstract ?? ''),
                    'type' => 'old',
                    'study' => $study,
                ];
            });

        /*
         * Merge approved student submissions and archived studies.
         */
        $existingStudies = $studentStudies->concat($oldStudies)->values()->all();

        /*
         * Compare the proposed study against all approved studies.
         * The service ranks the results by hybrid similarity.
         */
        $results = $this->similarityService->rank(
            $proposedText,
            $existingStudies
        );

        /*
         * Keep the highest-ranked result for display.
         * The full ranked results remain available for internal processing.
         */
        $displayResults = $results;

        /*
         * Generate three alternative capstone recommendations.
         */
        $recommendationError = null;

        try {
            $recommendations = $this->recommendationService->recommend(
                $title,
                $abstract,
                array_slice($results, 0, 5)
            );
        } catch (RuntimeException $exception) {
            $recommendations = [];
            $recommendationError = $exception->getMessage();
        }

        /*
         * Display only the most similar capstone project.
         * The study count still reflects ALL approved studies compared.
         */
        return view(
            'similarity.results',
            [
                'title' => $title,
                'abstract' => $abstract,

                'proposedTitle' => $title,
                'proposedAbstract' => $abstract,

                'results' => $results,
                'studyCount' => count($existingStudies),

                'recommendations' => $recommendations,
                'recommendationError' => $recommendationError,
            ]
        );
    }
}
