<?php

namespace Tests\Feature;

use App\Models\CapstoneSubmissionWindow;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CapstoneSubmissionWindowTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_set_due_date_and_open_group_submissions(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $deadline = now()->addDays(3);

        $this->actingAs($admin)
            ->from(route('admin.group-submissions.index'))
            ->patch(route('admin.group-submissions.submission-window'), [
                'deadline_on' => $deadline->toDateString(),
            ])
            ->assertRedirect(route('admin.group-submissions.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('capstone_submission_windows', [
            'id' => 1,
            'is_open' => false,
        ]);
        $this->assertSame($deadline->toDateString(), CapstoneSubmissionWindow::current()->deadline_on->toDateString());

        $this->actingAs($admin)
            ->from(route('admin.group-submissions.index'))
            ->patch(route('admin.group-submissions.toggle-submission-window'))
            ->assertRedirect(route('admin.group-submissions.index'))
            ->assertSessionHas('success', 'Capstone submissions are now open until '.$deadline->format('M d, Y').'.');

        $this->assertDatabaseHas('capstone_submission_windows', [
            'id' => 1,
            'is_open' => true,
        ]);
    }

    public function test_admin_cannot_open_group_submissions_after_the_deadline(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        CapstoneSubmissionWindow::current()->update([
            'deadline_on' => now()->subDay()->toDateString(),
            'is_open' => false,
        ]);

        $this->actingAs($admin)
            ->from(route('admin.group-submissions.index'))
            ->patch(route('admin.group-submissions.toggle-submission-window'))
            ->assertRedirect(route('admin.group-submissions.index'))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('capstone_submission_windows', [
            'id' => 1,
            'is_open' => false,
        ]);
    }

    public function test_student_submission_is_rejected_when_group_submissions_are_closed(): void
    {
        $student = User::factory()->create(['role' => 'student']);
        CapstoneSubmissionWindow::current()->update([
            'deadline_on' => now()->addDay()->toDateString(),
            'is_open' => false,
        ]);

        $this->actingAs($student)
            ->from(route('student.group-submissions.create'))
            ->post(route('student.group-submissions.store'))
            ->assertRedirect(route('student.group-submissions.create'))
            ->assertSessionHas(
                'error',
                'Capstone submissions are currently closed. Please check the submission dates on the dashboard or contact the administrator.'
            );
    }
}
