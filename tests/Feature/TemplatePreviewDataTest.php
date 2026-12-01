<?php

namespace Tests\Feature;

use App\Models\DocumentTemplate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TemplatePreviewDataTest extends TestCase
{
    use RefreshDatabase;

    public function test_template_preview_data_returns_json(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $template = DocumentTemplate::create([
            'name' => 'FAT Pakem',
            'document_type' => 'FAT',
            'template_content' => [],
            'is_active' => true,
            'created_by' => $admin->id,
        ]);

        $this->actingAs($admin)
            ->getJson(route('templates.preview.data', $template))
            ->assertOk();
    }
}
