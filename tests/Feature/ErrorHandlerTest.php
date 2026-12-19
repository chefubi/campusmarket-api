<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ErrorHandlerTest extends TestCase
{
    use RefreshDatabase;

    public function test_unexpected_error_returns_a_generic_message_with_a_reference(): void
    {
        Route::get('/api/boom', fn () => throw new \RuntimeException('SECRET-DB-PASSWORD-123 at C:\\xampp\\htdocs'));

        $response = $this->getJson('/api/boom');

        $response->assertStatus(500)->assertJsonStructure(['message', 'error_id']);
        $response->assertDontSee('SECRET-DB-PASSWORD-123');
        $response->assertDontSee('xampp');
        $response->assertJsonMissingPath('trace');
        $response->assertJsonMissingPath('exception');
    }

    public function test_expected_errors_keep_their_normal_status(): void
    {
        $this->getJson('/api/does-not-exist')->assertStatus(404);
        $this->getJson('/api/orders')->assertStatus(401);
        $this->postJson('/login', [])->assertStatus(422);
    }
}
