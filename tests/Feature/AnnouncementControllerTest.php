<?php

namespace Tests\Feature;

use App\Mail\AnnouncementPublished;
use App\Models\Announcement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AnnouncementControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_create_form_offers_cs_and_it_student_audiences(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->get(route('admin.announcements.create'))
            ->assertOk()
            ->assertSee('value="cs_students"', false)
            ->assertSee('CS Students')
            ->assertSee('value="it_students"', false)
            ->assertSee('IT Students');
    }

    public function test_admin_can_publish_cs_student_announcement_only_to_cs_students(): void
    {
        Mail::fake();

        $this->publishProgramAnnouncement('cs_students', 'BSCS', 'BSIT');
    }

    public function test_admin_can_publish_it_student_announcement_only_to_it_students(): void
    {
        Mail::fake();

        $this->publishProgramAnnouncement('it_students', 'BSIT', 'BSCS');
    }

    public function test_edit_form_preserves_and_updates_a_program_specific_audience(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $announcement = Announcement::create([
            'user_id' => $admin->id,
            'title' => 'Program update',
            'message' => 'A program-specific update.',
            'audience' => 'students',
            'audience_program' => 'BSCS',
            'is_published' => true,
            'published_at' => now(),
        ]);

        $this->actingAs($admin)
            ->get(route('admin.announcements.edit', $announcement))
            ->assertOk()
            ->assertSee('<option value="cs_students" selected>', false);

        $this->put(route('admin.announcements.update', $announcement), [
            'title' => 'Program update',
            'message' => 'An updated program-specific update.',
            'audience' => 'it_students',
        ])->assertRedirect(route('admin.announcements.index'));

        $this->assertDatabaseHas('announcements', [
            'id' => $announcement->id,
            'audience' => 'students',
            'audience_program' => 'BSIT',
        ]);
    }

    public function test_invalid_audience_is_rejected_without_publishing_or_sending_mail(): void
    {
        Mail::fake();
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->from(route('admin.announcements.create'))
            ->post(route('admin.announcements.store'), [
                'title' => 'Invalid audience',
                'message' => 'This should not be published.',
                'audience' => 'unsupported',
            ])
            ->assertRedirect(route('admin.announcements.create'))
            ->assertSessionHasErrors('audience');

        $this->assertDatabaseMissing('announcements', ['title' => 'Invalid audience']);
        Mail::assertNothingSent();
    }

    private function publishProgramAnnouncement(string $audience, string $program, string $otherProgram): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $targetStudent = User::factory()->create([
            'role' => 'student',
            'program' => $program,
        ]);
        User::factory()->create([
            'role' => 'student',
            'program' => $otherProgram,
        ]);
        User::factory()->create(['role' => 'instructor']);

        $this->actingAs($admin)
            ->post(route('admin.announcements.store'), [
                'title' => 'Program-specific announcement',
                'message' => 'For one student program only.',
                'audience' => $audience,
            ])
            ->assertRedirect(route('admin.announcements.index'))
            ->assertSessionHas('success', 'Announcement published and emailed to 1 recipient(s).');

        $this->assertDatabaseHas('announcements', [
            'title' => 'Program-specific announcement',
            'audience' => 'students',
            'audience_program' => $program,
        ]);

        Mail::assertSent(AnnouncementPublished::class, [$targetStudent->email]);
        Mail::assertSentTimes(AnnouncementPublished::class, 1);
    }
}
