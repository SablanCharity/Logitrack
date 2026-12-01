<?php

namespace Tests\Feature;

use App\Models\ArchivedCapstone;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RichTextMetadataTest extends TestCase
{
    use RefreshDatabase;

    public function test_repository_search_uses_plain_text_and_renders_formatted_metadata_safely(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $capstone = ArchivedCapstone::create([
            'title' => '<p><strong>Library</strong> Search System</p>',
            'abstract' => '<p>A <em>digital database</em> for managing library records.</p>',
            'authors' => ['Library Researcher'],
            'program' => 'BSIT',
            'status' => 'approved',
        ]);

        $this->actingAs($admin)
            ->get(route('repository.index', ['search' => 'database']))
            ->assertOk()
            ->assertSee('<strong>Library</strong> Search System', false);

        $this->get(route('repository.show', [
            'capstoneId' => $capstone->id,
            'type' => 'old',
        ]))
            ->assertOk()
            ->assertSee('<em>digital database</em>', false);
    }
}
