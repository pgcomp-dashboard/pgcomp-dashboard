<?php

namespace Tests\Feature;

use App\Enums\UserType;
use App\Mail\AdminMail;
use App\Mail\RegistrationMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

test('admin registration needs only basic account details and stays pending', function () {
    Mail::fake();

    $this->postJson('/api/register', [
        'name' => 'Admin de Teste',
        'email' => 'admin-registration@example.com',
        'password' => 'password123',
        'password_confirmation' => 'password123',
        'type' => UserType::ADMIN->value,
    ])->assertCreated();

    $user = User::where('email', 'admin-registration@example.com')->firstOrFail();

    expect($user->type)->toBe(UserType::ADMIN)
        ->and($user->is_admin)->toBeFalse()
        ->and($user->is_approved)->toBeFalse()
        ->and($user->admin_status)->toBe(User::STATUS_PENDING)
        ->and($user->admin_requested_at)->not->toBeNull();

    $this->actingAs($user)
        ->getJson('/api/admin/admin-request')
        ->assertForbidden();

    Mail::assertSent(AdminMail::class, fn (AdminMail $mail) => $mail->status === 'pending'
        && $mail->hasSubject('Solicitação de acesso admin - Admin de Teste'));
    Mail::assertSent(RegistrationMail::class);
});

test('another admin approving a new admin request grants admin access', function () {
    Mail::fake();
    $reviewer = User::factory()->admin()->create(['is_approved' => true]);
    $requester = User::factory()->create([
        'type' => UserType::ADMIN,
        'is_admin' => false,
        'is_approved' => false,
        'admin_status' => User::STATUS_PENDING,
    ]);

    $this->actingAs($reviewer)
        ->postJson("/api/admin/admin-request/{$requester->id}", ['status' => User::STATUS_APPROVED])
        ->assertOk()
        ->assertJsonPath('data.is_admin', true)
        ->assertJsonPath('data.is_approved', true)
        ->assertJsonPath('data.type', UserType::ADMIN->value);

    $this->assertDatabaseHas('users', [
        'id' => $requester->id,
        'type' => UserType::ADMIN->value,
        'is_admin' => true,
        'is_approved' => true,
        'admin_status' => User::STATUS_APPROVED,
        'approved_by_id' => $reviewer->id,
    ]);
});

test('bulk approval also activates a pending admin registration', function () {
    Mail::fake();
    $reviewer = User::factory()->admin()->create(['is_approved' => true]);
    $requester = User::factory()->create([
        'type' => UserType::ADMIN,
        'is_admin' => false,
        'is_approved' => false,
        'admin_status' => User::STATUS_PENDING,
    ]);

    $this->actingAs($reviewer)
        ->postJson('/api/admin/approval-requests/approve-many', [
            'requests' => [
                ['id' => $requester->id, 'request_type' => 'admin'],
            ],
        ])
        ->assertOk()
        ->assertJsonPath('data.approved', 1);

    $this->assertDatabaseHas('users', [
        'id' => $requester->id,
        'is_admin' => true,
        'is_approved' => true,
        'admin_status' => User::STATUS_APPROVED,
        'approved_by_id' => $reviewer->id,
    ]);
});
