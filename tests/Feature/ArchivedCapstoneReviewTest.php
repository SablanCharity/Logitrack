<?php

namespace Tests\Feature;

use App\Models\ArchivedCapstone;
use App\Models\StudentCapstoneSubmission;
use App\Models\User;
use App\Services\Ocr\MetadataExtractionService;
use App\Services\Ocr\TesseractService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ArchivedCapstoneReviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_upload_two_archived_capstone_images_for_ocr(): void
    {
        Storage::fake('public');

        $admin = User::factory()->create(['role' => 'admin']);

        $this->mock(TesseractService::class)
            ->shouldReceive('extractText')
            ->twice()
            ->andReturn('Title page text', 'Abstract page text');
        $this->mock(MetadataExtractionService::class)
            ->shouldReceive('extract')
            ->once()
            ->with("Title page text\n\nAbstract page text")
            ->andReturn([
                'title' => 'Archived Study',
                'abstract' => 'A long abstract.',
                'authors' => ['Author One'],
                'adviser' => null,
                'program' => null,
                'department' => null,
                'institution' => null,
                'publication_date' => null,
            ]);

        $response = $this->actingAs($admin)->post(route('ocr.store'), [
            'images' => [
                UploadedFile::fake()->image('title-page.jpg'),
                UploadedFile::fake()->image('abstract-page.jpg'),
            ],
        ]);

        $archivedCapstone = ArchivedCapstone::query()->latest('id')->firstOrFail();

        $response->assertRedirect(route('ocr.review', $archivedCapstone));
        $this->assertCount(2, $archivedCapstone->metadata_image_paths);
        $this->assertSame(
            "Title page text\n\nAbstract page text",
            $archivedCapstone->ocr_text
        );
    }

    public function test_admin_cannot_upload_more_than_two_archived_capstone_images(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $response = $this->actingAs($admin)->post(route('ocr.store'), [
            'images' => [
                UploadedFile::fake()->image('page-one.jpg'),
                UploadedFile::fake()->image('page-two.jpg'),
                UploadedFile::fake()->image('page-three.jpg'),
            ],
        ]);

        $response->assertSessionHasErrors('images');
        $this->assertDatabaseCount('archived_capstones', 0);
    }

    public function test_admin_can_open_archived_capstone_review(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $archivedCapstone = ArchivedCapstone::create([
            'title' => 'Archived Study',
            'authors' => ['Author One'],
            'status' => 'pending',
        ]);

        $response = $this->actingAs($admin)
            ->get(route('ocr.review', $archivedCapstone));

        $response->assertOk()
            ->assertSee('Archived Study')
            ->assertViewHas('archivedCapstone', $archivedCapstone);
    }

    public function test_ojt_cannot_open_archived_capstone_upload_form(): void
    {
        $ojt = User::factory()->create(['role' => 'ojt']);

        $this->actingAs($ojt)
            ->get(route('ocr.upload'))
            ->assertForbidden();
    }

    public function test_students_cannot_open_archived_capstone_upload_form(): void
    {
        $student = User::factory()->create(['role' => 'student']);

        $this->actingAs($student)
            ->get(route('ocr.upload'))
            ->assertForbidden();
    }

    public function test_admin_update_redirects_to_archived_capstone_review(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $archivedCapstone = ArchivedCapstone::create([
            'title' => 'Archived Study',
            'status' => 'pending',
        ]);

        $response = $this->actingAs($admin)
            ->put(route('ocr.update', $archivedCapstone), [
                'title' => 'Corrected Study',
            ]);

        $response->assertRedirect(route('ocr.review', $archivedCapstone));
        $this->assertDatabaseHas('archived_capstones', [
            'id' => $archivedCapstone->id,
            'title' => 'Corrected Study',
            'status' => 'reviewed',
        ]);
    }

    public function test_admin_can_format_archived_metadata_and_unsafe_markup_is_removed(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $archivedCapstone = ArchivedCapstone::create([
            'title' => 'OCR Title',
            'status' => 'pending',
        ]);

        $this->actingAs($admin)
            ->put(route('ocr.update', $archivedCapstone), [
                'title' => '<p><strong>Library</strong> System<script>alert(1)</script></p>',
                'abstract' => '<p>A <em>digital</em> library system.</p>',
            ])
            ->assertRedirect(route('ocr.review', $archivedCapstone));

        $saved = $archivedCapstone->fresh();

        $this->assertStringContainsString('<strong>Library</strong>', $saved->title);
        $this->assertStringNotContainsString('<script', $saved->title);
        $this->assertSame('A digital library system.', \App\Support\RichText::plainText($saved->abstract));
    }

    public function test_admin_approval_marks_archived_capstone_as_repository_approved(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $archivedCapstone = ArchivedCapstone::create([
            'title' => 'Archived Study',
            'status' => 'reviewed',
        ]);

        $response = $this->actingAs($admin)
            ->patch(route('ocr.approve', $archivedCapstone));

        $response->assertRedirect(route('repository.index'));
        $this->assertDatabaseHas('archived_capstones', [
            'id' => $archivedCapstone->id,
            'status' => 'approved',
            'approved_by' => $admin->id,
        ]);
    }

    public function test_admin_cannot_approve_an_archived_duplicate_of_a_published_study(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        ArchivedCapstone::create([
            'title' => 'Published Study',
            'abstract' => 'A study about repository duplication.',
            'program' => 'BSIT',
            'publication_date' => 'June 2022',
            'status' => 'approved',
        ]);
        $duplicate = ArchivedCapstone::create([
            'title' => ' published   study ',
            'abstract' => 'A study about repository duplication.',
            'program' => 'bsit',
            'publication_date' => '2022-06-01',
            'status' => 'reviewed',
        ]);

        $this->actingAs($admin)
            ->patch(route('ocr.approve', $duplicate))
            ->assertRedirect(route('ocr.review', $duplicate))
            ->assertSessionHas(
                'error',
                'This capstone duplicates a study already published in the repository. It cannot be approved.'
            );

        $this->assertDatabaseHas('archived_capstones', [
            'id' => $duplicate->id,
            'status' => 'reviewed',
            'approved_by' => null,
        ]);
    }

    public function test_admin_cannot_approve_an_archived_duplicate_of_a_published_student_submission(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $submitter = User::factory()->create(['program' => 'BSIT']);
        StudentCapstoneSubmission::create([
            'submitted_by' => $submitter->id,
            'title' => 'Published Student Study',
            'abstract' => 'A study about repository duplication.',
            'submitted_date' => '2022-06-01',
            'study_path' => 'student/study.pdf',
            'manual_path' => 'student/manual.pdf',
            'system_path' => 'student/system.zip',
            'mentee_form_path' => 'student/mentee.pdf',
            'status' => 'approved',
        ]);
        $duplicate = ArchivedCapstone::create([
            'title' => ' published   student study ',
            'abstract' => 'A study about repository duplication.',
            'program' => 'bsit',
            'publication_date' => 'June 2022',
            'status' => 'reviewed',
        ]);

        $this->actingAs($admin)
            ->patch(route('ocr.approve', $duplicate))
            ->assertRedirect(route('ocr.review', $duplicate))
            ->assertSessionHas(
                'error',
                'This capstone duplicates a study already published in the repository. It cannot be approved.'
            );

        $this->assertDatabaseHas('archived_capstones', [
            'id' => $duplicate->id,
            'status' => 'reviewed',
            'approved_by' => null,
        ]);
    }

    public function test_only_approved_archived_capstones_are_visible_in_repository(): void
    {
        $student = User::factory()->create(['role' => 'student']);
        $approvedCapstone = ArchivedCapstone::create([
            'title' => 'Approved Archived Study',
            'status' => 'approved',
        ]);
        $pendingCapstone = ArchivedCapstone::create([
            'title' => 'Pending Archived Study',
            'status' => 'pending',
        ]);

        $response = $this->actingAs($student)
            ->get(route('repository.index'));

        $response->assertOk()
            ->assertSee('Approved Archived Study')
            ->assertDontSee('Pending Archived Study');

        $this->actingAs($student)
            ->get(route('repository.show', [
                'capstoneId' => $approvedCapstone->id,
                'type' => 'old',
            ]))
            ->assertOk();

        $this->actingAs($student)
            ->get(route('repository.show', [
                'capstoneId' => $pendingCapstone->id,
                'type' => 'old',
            ]))
            ->assertNotFound();
    }

    public function test_repository_search_does_not_bypass_archived_approval_filter(): void
    {
        $student = User::factory()->create(['role' => 'student']);
        ArchivedCapstone::create([
            'title' => 'Unrelated Pending Title',
            'abstract' => 'Contains searchable OCR phrase.',
            'status' => 'pending',
        ]);

        $response = $this->actingAs($student)
            ->get(route('repository.index', ['search' => 'searchable OCR phrase']));

        $response->assertOk()
            ->assertDontSee('Unrelated Pending Title');
        $this->assertSame(0, $response->viewData('totalCapstoneStudies'));
    }

    public function test_only_admin_can_edit_approved_archived_repository_metadata(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $student = User::factory()->create(['role' => 'student']);
        $archivedCapstone = ArchivedCapstone::create([
            'title' => 'Approved Archived Study',
            'abstract' => 'Original abstract',
            'authors' => ['Original Author'],
            'status' => 'approved',
        ]);

        $this->actingAs($admin)
            ->get(route('repository.show', [
                'capstoneId' => $archivedCapstone->id,
                'type' => 'old',
            ]))
            ->assertOk()
            ->assertSee('Edit Metadata');

        $this->actingAs($student)
            ->get(route('repository.show', [
                'capstoneId' => $archivedCapstone->id,
                'type' => 'old',
            ]))
            ->assertOk()
            ->assertDontSee('Edit Metadata');

        $this->actingAs($student)
            ->get(route('admin.repository.edit', [
                'capstoneId' => $archivedCapstone->id,
                'type' => 'old',
            ]))
            ->assertForbidden();

        $this->actingAs($admin)
            ->put(route('admin.repository.update', $archivedCapstone->id), [
                'type' => 'old',
                'title' => 'Corrected Archived Study',
                'abstract' => 'Corrected abstract',
                'authors' => 'Author One, Author Two',
            ])
            ->assertRedirect(route('repository.show', [
                'capstoneId' => $archivedCapstone->id,
                'type' => 'old',
            ]));

        $this->assertDatabaseHas('archived_capstones', [
            'id' => $archivedCapstone->id,
            'title' => 'Corrected Archived Study',
            'abstract' => 'Corrected abstract',
        ]);
    }
}
