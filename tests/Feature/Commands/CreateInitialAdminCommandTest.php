<?php

namespace Tests\Feature\Commands;

use App\Models\DocumentTemplate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CreateInitialAdminCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_creates_initial_admin_and_seeds_document_templates(): void
    {
        $this->artisan('tracker:admin:create')
            ->expectsQuestion('Administrator name', 'Example Admin')
            ->expectsQuestion('Administrator email', 'example-admin@example.test')
            ->expectsQuestion('Administrator password (12+ characters)', 'Example-pass-123')
            ->expectsQuestion('Confirm password', 'Example-pass-123')
            ->expectsOutputToContain('Initial administrator created.')
            ->assertExitCode(0);

        $admin = User::query()->where('email', 'example-admin@example.test')->firstOrFail();

        $this->assertSame('admin', $admin->role);
        $this->assertTrue(Hash::check('Example-pass-123', $admin->password));
        $this->assertDatabaseHas('document_templates', [
            'name' => 'FAT Pakem — Form Transfer Fixed Asset IT v1',
            'created_by' => $admin->id,
        ]);
        $this->assertSame(4, DocumentTemplate::query()->count());
    }
}
