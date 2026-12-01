<?php

namespace Tests\Feature;

use App\Models\Announcement;
use App\Models\ArchivedCapstone;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class RepositoryDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_shows_metrics_and_featured_studies(): void
    {
        $user = User::factory()->create(['role' => 'student']);
        $bestStudy = $this->createStudy('Best Study', isBest: true);
        $mostViewedStudy = $this->createStudy('Most Viewed Study', viewsCount: 12);
        $this->createStudy('Unapproved Study', viewsCount: 50, status: 'pending');

        $response = $this->actingAs($user)->get(route('dashboard'));

        $response->assertOk()
            ->assertSee('LogiTrack Capstone Repository')
            ->assertSee('Total Number of Capstone Studies')
            ->assertSee('2')
            ->assertSee('Best Study')
            ->assertSee('Most Viewed Study')
            ->assertSee('12 views')
            ->assertDontSee('Unapproved Study');

        $dashboardStats = Str::between(
            $response->getContent(),
            '<section class="lt-dashboard-stats" aria-label="Repository metrics">',
            '</section>',
        );

        $this->assertStringContainsString('href="'.e(route('repository.show', [
            'capstoneId' => $bestStudy->id,
            'type' => 'old',
            'return_to' => 'dashboard',
        ])).'"', $dashboardStats);
        $this->assertStringContainsString('href="'.e(route('repository.show', [
            'capstoneId' => $mostViewedStudy->id,
            'type' => 'old',
            'return_to' => 'dashboard',
        ])).'"', $dashboardStats);
    }

    public function test_student_dashboards_only_show_announcements_for_their_program(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $computerScienceStudent = User::factory()->create([
            'role' => 'student',
            'program' => 'BSCS',
        ]);
        $informationTechnologyStudent = User::factory()->create([
            'role' => 'student',
            'program' => 'BSIT',
        ]);

        foreach ([
            ['Everyone announcement', 'all', null],
            ['All students announcement', 'students', null],
            ['CS students announcement', 'students', 'BSCS'],
            ['IT students announcement', 'students', 'BSIT'],
            ['Instructor announcement', 'instructors', null],
        ] as [$title, $audience, $audienceProgram]) {
            Announcement::create([
                'user_id' => $admin->id,
                'title' => $title,
                'message' => 'Dashboard audience test.',
                'audience' => $audience,
                'audience_program' => $audienceProgram,
                'is_published' => true,
                'published_at' => now(),
            ]);
        }

        $computerScienceDashboard = $this->actingAs($computerScienceStudent)->get(route('dashboard'));

        $computerScienceDashboard->assertOk()
            ->assertSee('Everyone announcement')
            ->assertSee('All students announcement')
            ->assertSee('CS students announcement')
            ->assertDontSee('IT students announcement')
            ->assertDontSee('Instructor announcement');

        $informationTechnologyDashboard = $this->actingAs($informationTechnologyStudent)->get(route('dashboard'));

        $informationTechnologyDashboard->assertOk()
            ->assertSee('Everyone announcement')
            ->assertSee('All students announcement')
            ->assertSee('IT students announcement')
            ->assertDontSee('CS students announcement')
            ->assertDontSee('Instructor announcement');
    }

    public function test_dashboard_shows_the_four_most_recent_approved_uploads_between_metrics_and_featured_content(): void
    {
        $user = User::factory()->create(['role' => 'student']);
        $oldestStudy = $this->createStudy('Oldest Recent Study');
        $olderStudy = $this->createStudy('Older Recent Study');
        $middleStudy = $this->createStudy('Middle Recent Study');
        $newerStudy = $this->createStudy('Newer Recent Study');
        $newestStudy = $this->createStudy('Newest Recent Study');
        $unapprovedStudy = $this->createStudy('Unapproved Recent Study', status: 'pending');

        foreach ([
            [$oldestStudy, 5],
            [$olderStudy, 4],
            [$middleStudy, 3],
            [$newerStudy, 2],
            [$newestStudy, 1],
            [$unapprovedStudy, 0],
        ] as [$study, $daysAgo]) {
            $study->forceFill(['created_at' => now()->subDays($daysAgo)])->save();
        }

        $response = $this->actingAs($user)->get(route('dashboard'));

        $response->assertOk()
            ->assertSee('Recently Uploaded Capstones & Theses')
            ->assertSee('Newest Recent Study')
            ->assertSee('Newer Recent Study')
            ->assertSee('Middle Recent Study')
            ->assertSee('Older Recent Study');

        $this->assertSame(
            [
                'Newest Recent Study',
                'Newer Recent Study',
                'Middle Recent Study',
                'Older Recent Study',
            ],
            $response->viewData('recentUploads')->pluck('title')->all(),
        );

        $pageContent = $response->getContent();
        $recentSectionStart = strpos($pageContent, '<section class="lt-card lt-dashboard-recent"');
        $featuredSectionStart = strpos($pageContent, '<section class="lt-dashboard-featured"');

        $this->assertLessThan($featuredSectionStart, $recentSectionStart);
        $recentSection = substr(
            $pageContent,
            $recentSectionStart,
            $featuredSectionStart - $recentSectionStart,
        );
        $this->assertStringContainsString('Newest Recent Study', $recentSection);
        $this->assertStringContainsString('Older Recent Study', $recentSection);
        $this->assertStringNotContainsString('Oldest Recent Study', $recentSection);
        $this->assertStringNotContainsString('Unapproved Recent Study', $recentSection);
        $this->assertStringContainsString(
            'href="'.e(route('repository.show', [
                'capstoneId' => $newestStudy->id,
                'type' => 'old',
                'return_to' => 'dashboard',
            ])).'"',
            $recentSection,
        );
    }

    public function test_ojt_can_access_repository_but_legacy_capstone_review_routes_are_removed(): void
    {
        $ojt = User::factory()->create(['role' => 'ojt']);

        $this->actingAs($ojt)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Dashboard')
            ->assertSee('Repository');

        $this->actingAs($ojt)
            ->get(route('repository.index'))
            ->assertOk();

        $this->actingAs($ojt)
            ->get('/admin/capstones')
            ->assertNotFound();
    }

    public function test_dashboard_search_hides_overview_and_shows_five_results_per_page(): void
    {
        $user = User::factory()->create(['role' => 'student']);

        foreach (range(1, 7) as $number) {
            $this->createStudy("Searchable Study {$number}");
        }

        $response = $this->actingAs($user)
            ->get(route('dashboard', ['search' => 'Searchable']));

        $response->assertOk()
            ->assertSee('Search Results')
            ->assertDontSee('Best Capstone Study')
            ->assertDontSee('Total Number of Capstone Studies')
            ->assertDontSee('Most Viewed Capstone Study')
            ->assertDontSee('Featured study 1 of 2')
            ->assertSee('page=2');

        $this->assertSame(5, $response->viewData('capstones')->perPage());
        $this->assertCount(5, $response->viewData('capstones')->items());

        $secondPage = $this->get(route('dashboard', ['search' => 'Searchable', 'page' => 2]));

        $secondPage->assertOk();
        $this->assertSame(2, $secondPage->viewData('capstones')->currentPage());
        $this->assertCount(2, $secondPage->viewData('capstones')->items());
    }

    public function test_admin_can_set_one_approved_study_as_best(): void
    {
        Storage::fake('private');

        $admin = User::factory()->create(['role' => 'admin']);
        $previousBest = $this->createStudy('Previous Best', isBest: true);
        $newBest = $this->createStudy('New Best');

        $response = $this->actingAs($admin)
            ->from(route('repository.index'))
            ->patch(route('admin.repository.set-best', ['capstoneId' => $newBest->id]), [
                'total_score' => '91.25',
                'panelist_forms' => [
                    UploadedFile::fake()->create('panelist-one.pdf', 10, 'application/pdf'),
                    UploadedFile::fake()->create('panelist-two.pdf', 10, 'application/pdf'),
                ],
            ]);

        $response->assertRedirect(route('repository.index'))
            ->assertSessionHas('success', 'Best capstone study updated.');
        $this->assertDatabaseHas('archived_capstones', [
            'id' => $previousBest->id,
            'is_best' => false,
        ]);
        $this->assertDatabaseHas('archived_capstones', [
            'id' => $newBest->id,
            'is_best' => true,
            'total_score' => '91.25',
        ]);

        $storedPaths = $newBest->fresh()->panelist_evaluation_paths;
        $this->assertCount(2, $storedPaths);

        foreach ($storedPaths as $path) {
            Storage::disk('private')->assertExists($path);
        }

        $downloadResponse = $this->actingAs($admin)
            ->get(route('admin.repository.best-evidence', [
                'capstoneId' => $newBest->id,
                'fileIndex' => 0,
            ]));

        $downloadResponse->assertOk()->assertHeader('content-disposition');
        $this->assertStringContainsString(
            'panelist-evaluation-form-1.pdf',
            $downloadResponse->headers->get('content-disposition'),
        );

        $previewResponse = $this->actingAs($admin)
            ->get(route('admin.repository.best-evidence.preview', [
                'capstoneId' => $newBest->id,
                'fileIndex' => 0,
            ]));

        $previewResponse->assertOk()->assertHeader('content-disposition');
        $this->assertStringContainsString(
            'inline; filename="panelist-evaluation-form-1.pdf"',
            $previewResponse->headers->get('content-disposition'),
        );

        $this->actingAs($admin)
            ->get(route('repository.index'))
            ->assertOk()
            ->assertSee('Selected as Best')
            ->assertSee('Preview form 1')
            ->assertSee('Preview form 2');

        $student = User::factory()->create(['role' => 'student']);
        $this->actingAs($student)
            ->get(route('admin.repository.best-evidence', [
                'capstoneId' => $newBest->id,
                'fileIndex' => 0,
            ]))
            ->assertForbidden();
        $this->get(route('admin.repository.best-evidence.preview', [
            'capstoneId' => $newBest->id,
            'fileIndex' => 0,
        ]))
            ->assertForbidden();

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('Download form 1');
    }

    public function test_admin_must_provide_a_score_and_panelist_form_before_replacing_the_best_study(): void
    {
        Storage::fake('private');

        $admin = User::factory()->create(['role' => 'admin']);
        $previousBest = $this->createStudy('Previous Best', isBest: true);
        $candidate = $this->createStudy('Candidate Best');

        $this->actingAs($admin)
            ->from(route('repository.index'))
            ->patch(route('admin.repository.set-best', ['capstoneId' => $candidate->id]))
            ->assertRedirect(route('repository.index'))
            ->assertSessionHasErrors([
                'total_score' => 'Enter the total score before selecting this study.',
                'panelist_forms' => 'Upload at least one panelist final-defense evaluation form.',
            ]);

        $this->assertDatabaseHas('archived_capstones', [
            'id' => $previousBest->id,
            'is_best' => true,
        ]);
        $this->assertDatabaseHas('archived_capstones', [
            'id' => $candidate->id,
            'is_best' => false,
        ]);
        $this->assertSame([], Storage::disk('private')->allFiles());
    }

    public function test_admin_cannot_select_a_best_study_with_an_invalid_panelist_form(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $candidate = $this->createStudy('Candidate Best');

        $this->actingAs($admin)
            ->from(route('repository.index'))
            ->patch(route('admin.repository.set-best', ['capstoneId' => $candidate->id]), [
                'total_score' => '88',
                'panelist_forms' => [
                    UploadedFile::fake()->create('malware.exe', 10, 'application/x-msdownload'),
                ],
            ])
            ->assertRedirect(route('repository.index'))
            ->assertSessionHasErrors([
                'panelist_forms.0' => 'Each evaluation form must be a PDF, Word document, or image.',
            ]);

        $this->assertDatabaseHas('archived_capstones', [
            'id' => $candidate->id,
            'is_best' => false,
        ]);
    }

    public function test_admin_cannot_select_a_best_study_with_a_negative_total_score(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $candidate = $this->createStudy('Candidate Best');

        $this->actingAs($admin)
            ->from(route('repository.index'))
            ->patch(route('admin.repository.set-best', ['capstoneId' => $candidate->id]), [
                'total_score' => '-1',
                'panelist_forms' => [
                    UploadedFile::fake()->create('panelist-final-defense.pdf', 10, 'application/pdf'),
                ],
            ])
            ->assertRedirect(route('repository.index'))
            ->assertSessionHasErrors([
                'total_score' => 'The total score must be zero or greater.',
            ]);

        $this->assertDatabaseHas('archived_capstones', [
            'id' => $candidate->id,
            'is_best' => false,
        ]);
    }

    public function test_admin_cannot_select_a_best_study_with_a_score_above_100(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $candidate = $this->createStudy('Candidate Best');

        $this->actingAs($admin)
            ->from(route('repository.index'))
            ->patch(route('admin.repository.set-best', ['capstoneId' => $candidate->id]), [
                'total_score' => '100.01',
                'panelist_forms' => [
                    UploadedFile::fake()->create('panelist-final-defense.pdf', 10, 'application/pdf'),
                ],
            ])
            ->assertRedirect(route('repository.index'))
            ->assertSessionHasErrors([
                'total_score' => 'The total score may not exceed 100.',
            ]);

        $this->assertDatabaseHas('archived_capstones', [
            'id' => $candidate->id,
            'is_best' => false,
        ]);
    }

    public function test_admin_can_set_an_archived_study_as_best_and_dashboard_detects_most_viewed_study(): void
    {
        Storage::fake('private');

        $admin = User::factory()->create(['role' => 'admin']);
        $bestStudy = ArchivedCapstone::create([
            'title' => 'Best Archived Study',
            'status' => 'approved',
        ]);
        ArchivedCapstone::create([
            'title' => 'Most Viewed Archived Study',
            'status' => 'approved',
            'views_count' => 15,
        ]);

        $this->actingAs($admin)
            ->from(route('repository.index'))
            ->patch(route('admin.repository.set-best', [
                'capstoneId' => $bestStudy->id,
                'type' => 'old',
            ]), [
                'total_score' => '87.5',
                'panelist_forms' => [
                    UploadedFile::fake()->create('panelist-final-defense.pdf', 10, 'application/pdf'),
                ],
            ])
            ->assertRedirect(route('repository.index'))
            ->assertSessionHas('success', 'Best capstone study updated.');

        $this->assertDatabaseHas('archived_capstones', [
            'id' => $bestStudy->id,
            'is_best' => true,
            'total_score' => '87.50',
        ]);

        $this->actingAs($admin)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Best Archived Study')
            ->assertSee('Most Viewed Archived Study')
            ->assertSee('87.50')
            ->assertSee('Download form 1')
            ->assertSee('15 views');
    }

    public function test_non_admin_cannot_set_best_study(): void
    {
        $student = User::factory()->create(['role' => 'student']);
        $study = $this->createStudy('Approved Study');

        $this->actingAs($student)
            ->patch(route('admin.repository.set-best', ['capstoneId' => $study->id]))
            ->assertForbidden();
    }

    public function test_legacy_capstone_approval_route_is_removed(): void
    {
        $ojt = User::factory()->create(['role' => 'ojt']);

        $this->actingAs($ojt)
            ->patch('/admin/capstones/1/approve')
            ->assertNotFound();
    }

    public function test_opening_approved_study_increments_its_view_count(): void
    {
        $user = User::factory()->create(['role' => 'student']);
        $study = $this->createStudy('Study to View');

        $response = $this->actingAs($user)->get(route('repository.show', $study));

        $response->assertOk()
            ->assertViewHas('backUrl', route('repository.index'));
        $this->assertDatabaseHas('archived_capstones', [
            'id' => $study->id,
            'views_count' => 1,
        ]);
    }

    public function test_opening_an_approved_archived_study_increments_its_view_count(): void
    {
        $user = User::factory()->create(['role' => 'student']);
        $study = ArchivedCapstone::create([
            'title' => 'Archived Study to View',
            'status' => 'approved',
        ]);

        $this->actingAs($user)
            ->get(route('repository.show', [
                'capstoneId' => $study->id,
                'type' => 'old',
            ]))
            ->assertOk();

        $this->assertDatabaseHas('archived_capstones', [
            'id' => $study->id,
            'views_count' => 1,
        ]);
    }

    public function test_study_detail_returns_to_dashboard_search_results(): void
    {
        $user = User::factory()->create(['role' => 'student']);
        $study = $this->createStudy('Search Result Study');

        $response = $this->actingAs($user)->get(route('repository.show', [
            'capstoneId' => $study->id,
            'return_to' => 'dashboard',
            'search' => 'Search Result',
            'year' => now()->year,
            'page' => 2,
        ]));

        $response->assertOk()
            ->assertViewHas('backUrl', route('dashboard', [
                'search' => 'Search Result',
                'year' => now()->year,
                'page' => 2,
            ]));
    }

    public function test_instructor_study_detail_returns_to_instructor_repository_search_results(): void
    {
        $instructor = User::factory()->create([
            'role' => 'instructor',
            'is_approved' => true,
        ]);
        $study = $this->createStudy('Instructor Search Result Study');

        $response = $this->actingAs($instructor)->get(route('instructor.repository.show', [
            'capstoneId' => $study->id,
            'type' => 'old',
            'return_to' => 'instructor_repository',
            'search' => 'Instructor Search',
            'year' => now()->year,
            'page' => 2,
        ]));

        $response->assertOk()
            ->assertViewHas('backUrl', route('instructor.repository.index', [
                'search' => 'Instructor Search',
                'year' => now()->year,
                'page' => 2,
            ]));
    }

    private function createStudy(
        string $title,
        bool $isBest = false,
        int $viewsCount = 0,
        string $status = 'approved'
    ): ArchivedCapstone {
        return ArchivedCapstone::create([
            'title' => $title,
            'abstract' => 'An approved capstone study abstract.',
            'authors' => ['Test Student'],
            'adviser' => 'Test Instructor',
            'program' => 'BSIT',
            'status' => in_array($status, ['approved', 'admin_approved'], true) ? 'approved' : 'pending',
            'approved_at' => now(),
            'publication_date' => now()->toDateString(),
            'is_best' => $isBest,
            'views_count' => $viewsCount,
        ]);
    }
}
