<?php

namespace Tests\Feature;

use App\Models\GroupCapstoneMember;
use App\Models\GroupCapstoneSubmission;
use App\Models\StudentCapstoneAuthor;
use App\Models\StudentCapstoneSubmission;
use App\Models\StudentMasterlistRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class StudentMasterlistControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_masterlist_renders_after_missing_submission_tables_are_restored(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        StudentMasterlistRecord::create([
            'student_number' => '202600901',
            'name' => 'Masterlist Student',
            'program' => 'BSCS',
            'status' => 'listed',
        ]);

        Schema::dropIfExists('group_capstone_members');
        Schema::dropIfExists('group_capstone_submissions');

        $migration = require database_path('migrations/2026_11_11_071308_restore_missing_group_capstone_tables.php');
        $migration->up();

        $this->assertTrue(Schema::hasTable('group_capstone_submissions'));
        $this->assertTrue(Schema::hasTable('group_capstone_members'));

        Schema::dropIfExists('student_capstone_authors');

        $authorsMigration = require database_path('migrations/2026_11_11_072831_repair_missing_student_capstone_authors_table.php');
        $authorsMigration->up();

        $this->assertTrue(Schema::hasTable('student_capstone_authors'));

        $this->actingAs($admin)
            ->get(route('admin.student-masterlist.index'))
            ->assertOk()
            ->assertSee('href="'.route('admin.accounts.index').'"', false)
            ->assertSee('href="'.route('admin.student-masterlist.index').'"', false)
            ->assertSee('202600901')
            ->assertSee('Masterlist Student');
    }

    public function test_masterlist_upload_uses_the_program_column_in_the_csv_template(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->get(route('admin.student-masterlist.index'))
            ->assertOk()
            ->assertDontSee('name="program"', false)
            ->assertSee('student_number, name, and program columns')
            ->assertSee('href="'.route('admin.student-masterlist.template').'"', false)
            ->assertSee('Download CSV template')
            ->assertSee('accept=".csv,.txt"', false);
    }

    public function test_masterlist_template_download_is_a_plain_csv_file(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $response = $this->actingAs($admin)->get(route('admin.student-masterlist.template'));

        $response->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8')
            ->assertHeader('content-disposition', 'attachment; filename=student-masterlist-template.csv');

        $this->assertSame(
            "student_number,name,program\n",
            file_get_contents($response->baseResponse->getFile()->getPathname()),
        );
    }

    public function test_masterlist_paginates_twenty_records_and_preserves_search(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        for ($index = 1; $index <= 22; $index++) {
            $dateAdded = sprintf('2026-01-%02d 00:00:00', $index);

            $record = StudentMasterlistRecord::create([
                'student_number' => sprintf('202601%03d', $index),
                'name' => sprintf('Pagination Student %02d', $index),
                'program' => 'BSCS',
                'status' => 'listed',
            ]);
            $record->forceFill(['created_at' => $dateAdded, 'updated_at' => $dateAdded])->save();
        }

        $this->actingAs($admin)
            ->get(route('admin.student-masterlist.index', ['search' => 'Pagination']))
            ->assertOk()
            ->assertSee('Date Added')
            ->assertSee('Jan 22, 2026')
            ->assertSee('Pagination Student 22')
            ->assertSee('Pagination Student 03')
            ->assertDontSee('Pagination Student 02')
            ->assertSee('page=2')
            ->assertSee('search=Pagination');

        $this->get(route('admin.student-masterlist.index', ['search' => 'Pagination', 'page' => 2]))
            ->assertOk()
            ->assertSee('Pagination Student 02')
            ->assertSee('Pagination Student 01')
            ->assertSee('Jan 01, 2026')
            ->assertDontSee('Pagination Student 03');
    }

    public function test_masterlist_shows_returned_status_for_individual_and_group_authors(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $individualStudent = User::factory()->create([
            'student_number' => '202600902',
            'program' => 'BSCS',
        ]);
        $individualRecord = StudentMasterlistRecord::create([
            'student_number' => '202600902',
            'name' => 'Returned Individual',
            'program' => 'BSCS',
            'status' => 'listed',
        ]);
        $individualSubmission = StudentCapstoneSubmission::create([
            'submitted_by' => $individualStudent->id,
            'title' => 'Returned Individual Capstone',
            'abstract' => 'An individual abstract.',
            'submitted_date' => '2026-11-11',
            'study_path' => 'individual/study.pdf',
            'manual_path' => 'individual/manual.pdf',
            'system_path' => 'individual/system.zip',
            'mentee_form_path' => 'individual/mentee.pdf',
            'status' => 'returned',
        ]);
        StudentCapstoneAuthor::create([
            'student_capstone_submission_id' => $individualSubmission->id,
            'student_masterlist_record_id' => $individualRecord->id,
            'user_id' => $individualStudent->id,
            'is_leader' => true,
        ]);

        $groupStudent = User::factory()->create([
            'student_number' => '202600903',
            'program' => 'BSIT',
        ]);
        $groupRecord = StudentMasterlistRecord::create([
            'student_number' => '202600903',
            'name' => 'Returned Group Member',
            'program' => 'BSIT',
            'status' => 'listed',
        ]);
        $groupSubmission = GroupCapstoneSubmission::create([
            'submitted_by' => $groupStudent->id,
            'program' => 'BSIT',
            'title' => 'Returned Group Capstone',
            'abstract' => 'A group abstract.',
            'adviser' => 'Group Adviser',
            'submitted_date' => '2026-11-11',
            'study_path' => 'group/study.pdf',
            'system_path' => 'group/system.zip',
            'document_path' => 'group/document.docx',
            'mentee_form_path' => 'group/mentee.pdf',
            'content_hash' => hash('sha256', 'returned-group-capstone'),
            'status' => 'returned',
        ]);
        GroupCapstoneMember::create([
            'group_capstone_submission_id' => $groupSubmission->id,
            'student_id' => $groupStudent->id,
            'student_masterlist_record_id' => $groupRecord->id,
            'is_leader' => true,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.student-masterlist.index', ['search' => '202600902']))
            ->assertOk()
            ->assertSee('Returned Individual')
            ->assertSee('Returned Capstone')
            ->assertDontSee('Submitted Capstone');

        $this->get(route('admin.student-masterlist.index', ['search' => '202600903']))
            ->assertOk()
            ->assertSee('Returned Group Member')
            ->assertSee('Returned Capstone')
            ->assertDontSee('Submitted Capstone');
    }

    public function test_duplicate_masterlist_records_display_a_warning(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        StudentMasterlistRecord::create([
            'student_number' => '202600904',
            'name' => 'Existing Student',
            'program' => 'BSCS',
            'status' => 'listed',
        ]);

        $response = $this->actingAs($admin)->post(route('admin.student-masterlist.upload'), [
            'masterlist' => $this->createMasterlistUpload([
                ['202600904', 'Changed Existing Student', 'BSCS'],
                ['202600905', 'New Student', 'BSCS'],
                ['202600905', 'New Student Duplicate', 'BSCS'],
            ]),
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('warning', 'Duplicate student records cannot be added. 2 duplicate rows were skipped; existing records were left unchanged.');
        $this->assertDatabaseCount('student_masterlist_records', 2);
        $this->assertDatabaseHas('student_masterlist_records', [
            'student_number' => '202600904',
            'name' => 'Existing Student',
        ]);
        $this->assertDatabaseHas('student_masterlist_records', [
            'student_number' => '202600905',
            'name' => 'New Student',
        ]);

        $this->get(route('admin.student-masterlist.index'))
            ->assertOk()
            ->assertSee('Duplicate student records cannot be added. 2 duplicate rows were skipped; existing records were left unchanged.');
    }

    public function test_reupload_skips_existing_records_and_preserves_their_data(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $masterlist = [
            ['202600911', 'First Student', 'BSCS'],
            ['202600912', 'Second Student', 'BSIT'],
        ];

        $this->actingAs($admin)
            ->post(route('admin.student-masterlist.upload'), [
                'masterlist' => $this->createMasterlistUpload($masterlist),
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        StudentMasterlistRecord::where('student_number', '202600911')
            ->firstOrFail()
            ->update(['name' => 'Manually Updated Student']);

        $this->post(route('admin.student-masterlist.upload'), [
            'masterlist' => $this->createMasterlistUpload($masterlist),
        ])
            ->assertRedirect()
            ->assertSessionHas('warning', 'Duplicate student records cannot be added. 2 duplicate rows were skipped; existing records were left unchanged.')
            ->assertSessionMissing('success');

        $this->assertDatabaseCount('student_masterlist_records', 2);
        $this->assertDatabaseHas('student_masterlist_records', [
            'student_number' => '202600911',
            'name' => 'Manually Updated Student',
        ]);
    }

    public function test_masterlist_upload_assigns_each_program_from_its_csv_row(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->post(route('admin.student-masterlist.upload'), [
                'masterlist' => $this->createMasterlistUpload([
                    ['202600906', 'Computer Science Student', 'Bachelor of Science in Computer Science'],
                    ['202600907', 'Information Technology Student', 'Bachelor of Science in Information Technology'],
                ]),
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('student_masterlist_records', [
            'student_number' => '202600906',
            'program' => 'BSCS',
        ]);
        $this->assertDatabaseHas('student_masterlist_records', [
            'student_number' => '202600907',
            'program' => 'BSIT',
        ]);
    }

    public function test_masterlist_upload_rejects_missing_program_column(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->post(route('admin.student-masterlist.upload'), [
                'masterlist' => $this->createMasterlistUpload(
                    [['202600908', 'Student Without Program']],
                    ['student_number', 'name'],
                ),
            ])
            ->assertRedirect()
            ->assertSessionHasErrors([
                'masterlist' => 'The CSV must include student_number, name, and program columns.',
            ]);

        $this->assertDatabaseMissing('student_masterlist_records', [
            'student_number' => '202600908',
        ]);
    }

    public function test_masterlist_upload_rejects_invalid_program_without_partial_enrollment(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->post(route('admin.student-masterlist.upload'), [
                'masterlist' => $this->createMasterlistUpload([
                    ['202600909', 'Valid Student', 'BSCS'],
                    ['202600910', 'Invalid Student', 'Unknown'],
                ]),
            ])
            ->assertRedirect()
            ->assertSessionHasErrors([
                'masterlist' => 'Every student row must have BSCS or BSIT in the program column.',
            ]);

        $this->assertDatabaseMissing('student_masterlist_records', [
            'student_number' => '202600909',
        ]);
        $this->assertDatabaseMissing('student_masterlist_records', [
            'student_number' => '202600910',
        ]);
    }

    /**
     * @param  array<int, array<int, string>>  $students
     * @param  array<int, string>  $headers
     */
    private function createMasterlistUpload(
        array $students,
        array $headers = ['student_number', 'name', 'program'],
    ): UploadedFile {
        $handle = fopen('php://temp', 'r+');
        fputcsv($handle, $headers);

        foreach ($students as $student) {
            fputcsv($handle, $student);
        }

        rewind($handle);
        $content = stream_get_contents($handle);
        fclose($handle);

        return UploadedFile::fake()->createWithContent('students.csv', $content);
    }
}
