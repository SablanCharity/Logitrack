<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\AdminCapstoneActivity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminNotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_notification_page_displays_actions_and_unread_badge(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->createNotification($admin, [
            'title' => 'Submission ready for review',
            'action_url' => route('admin.group-submissions.index'),
        ]);
        $this->createNotification($admin, [
            'title' => 'New file access request',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.notifications.index'))
            ->assertOk()
            ->assertSee('aria-label="Notifications, 2 unread"', false)
            ->assertSee('<span class="lt-notification-badge" aria-hidden="true">2</span>', false)
            ->assertSee('Mark all as read')
            ->assertSee('Mark read')
            ->assertSee('Review')
            ->assertSee('Submission ready for review')
            ->assertSee('lt-notification-card is-unread', false);
    }

    public function test_admin_can_mark_a_notification_as_read(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->createNotification($admin);
        $this->createNotification($admin, ['title' => 'Another notification']);
        $notificationId = $admin->notifications()->value('id');

        $this->actingAs($admin)
            ->patch(route('admin.notifications.read', $notificationId))
            ->assertRedirect();

        $this->assertDatabaseMissing('notifications', [
            'id' => $notificationId,
            'read_at' => null,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.notifications.index'))
            ->assertOk()
            ->assertSee('aria-label="Notifications, 1 unread"', false)
            ->assertSee('<span class="lt-notification-badge" aria-hidden="true">1</span>', false);
    }

    public function test_admin_can_mark_all_notifications_as_read_and_badge_disappears(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->createNotification($admin);
        $this->createNotification($admin, ['title' => 'Another notification']);

        $this->actingAs($admin)
            ->patch(route('admin.notifications.read-all'))
            ->assertRedirect()
            ->assertSessionHas('success', 'All notifications marked as read.');

        $this->assertDatabaseMissing('notifications', [
            'notifiable_id' => $admin->id,
            'notifiable_type' => User::class,
            'read_at' => null,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.notifications.index'))
            ->assertOk()
            ->assertDontSee('lt-notification-badge', false);
    }

    private function createNotification(User $user, array $activity = []): void
    {
        $user->notify(new AdminCapstoneActivity($activity + [
            'title' => 'Capstone activity',
            'message' => 'A capstone submission needs review.',
            'action_url' => route('admin.group-submissions.index'),
        ]));
    }
}
