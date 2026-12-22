<?php

namespace Tests\Feature;

use App\Enums\UserType;
use App\Mail\StudentRegistrationVerificationMail;
use App\Models\Area;
use App\Models\Course;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

uses(TestCase::class);

dataset('nationality user types', [
    'discente' => UserType::STUDENT,
    'docente' => UserType::PROFESSOR,
    'gestor' => UserType::MANAGER,
    'admin' => UserType::ADMIN,
]);

test('the public nationality catalog starts with Brazil and sorts the other countries in Portuguese', function () {
    $countries = $this->getJson('/api/public/nationalities')
        ->assertOk()
        ->assertJsonPath('data.0', 'Brasil')
        ->json('data');

    $remaining = array_slice($countries, 1);
    $sorted = $remaining;
    (new \Collator('pt_BR'))->sort($sorted);

    expect($remaining)->toContain('Japão', 'Moçambique', 'Portugal')
        ->and($remaining)->toBe($sorted)
        ->and($countries)->toBe(array_unique($countries));
});

test('Fortify returns the saved nationality when registering a user', function (UserType $type, array $nationality, string $expected) {
    Mail::fake();

    $this->postJson('/api/register', [
        'name' => 'Cadastro de Nacionalidade',
        'email' => 'nationality-fortify@example.com',
        'password' => 'password123',
        'password_confirmation' => 'password123',
        'type' => $type->value,
        ...$nationality,
    ])->assertCreated()->assertJsonPath('nationality', $expected);

    $this->assertDatabaseHas('users', [
        'email' => 'nationality-fortify@example.com',
        'type' => $type->value,
        'nationality' => $expected,
    ]);
})->with([
    'docente' => [UserType::PROFESSOR, ['nationality' => 'Moçambique'], 'Moçambique'],
    'admin' => [UserType::ADMIN, ['nationality' => 'Portugal'], 'Portugal'],
    'cliente legado' => [UserType::PROFESSOR, [], 'Brasil'],
]);

test('student self-registration returns the saved nationality', function () {
    Mail::fake();
    Course::firstOrCreate(['name' => 'Mestrado']);
    $advisor = User::factory()->create(['type' => UserType::PROFESSOR]);

    $this->postJson('/api/student-registration', [
        'name' => 'Discente Internacional',
        'registration' => 20261222001,
        'email' => 'nationality-student@ufba.br',
        'secondary_email' => 'nationality-student@example.com',
        'password' => 'password123',
        'password_confirmation' => 'password123',
        'degree' => 'mestrado',
        'advisor_id' => $advisor->id,
        'nationality' => 'Chile',
    ])->assertCreated()->assertJsonPath('nationality', 'Chile');

    $this->assertDatabaseHas('users', [
        'registration' => 20261222001,
        'nationality' => 'Chile',
    ]);
});

test('student registration confirmation preserves nationality unless a new country is submitted', function (array $nationality, string $expected) {
    Mail::fake();
    $student = User::factory()->create([
        'registration' => 20261222002,
        'email' => null,
        'nationality' => 'Portugal',
    ]);
    $details = [
        'registration' => (string) $student->registration,
        'email' => 'nationality-confirm@ufba.br',
        'secondary_email' => 'nationality-confirm@example.com',
    ];

    $this->postJson('/api/student-registration/request', [
        ...$details,
        ...$nationality,
    ])->assertOk();

    $mail = Mail::sent(StudentRegistrationVerificationMail::class)->sole();
    parse_str(parse_url($mail->verificationUrl, PHP_URL_QUERY), $query);
    $this->assertSame($nationality['nationality'] ?? null, $query['nationality'] ?? null);
    $this->assertSame('Portugal', $student->fresh()->nationality);

    $this->postJson('/api/student-registration/confirm', [
        ...$details,
        ...array_intersect_key($query, ['nationality' => true]),
        'token' => $query['token'],
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ])->assertOk()->assertJsonPath('nationality', $expected);

    $this->assertSame($expected, $student->fresh()->nationality);
})->with([
    'novo país' => [['nationality' => 'Japão'], 'Japão'],
    'cliente legado' => [[], 'Portugal'],
]);

test('the admin API creates and updates nationality and exposes it in the user listing', function (UserType $type) {
    $admin = User::factory()->admin()->create(['type' => UserType::ADMIN, 'is_approved' => true]);
    $this->actingAs($admin);

    $email = 'nationality-admin@ufba.br';
    $userId = $this->postJson('/api/admin/users', [
        'name' => 'Usuário Internacional',
        'email' => $email,
        'type' => $type->value,
        'password' => 'password123',
        'nationality' => 'Chile',
    ])->assertCreated()
        ->assertJsonPath('data.type', $type->value)
        ->assertJsonPath('data.nationality', 'Chile')
        ->json('data.id');

    $this->patchJson("/api/admin/users/{$userId}", [
        'email' => $email,
        'secondary_email' => 'nationality-admin@example.com',
        'nationality' => 'Argentina',
    ])->assertOk()->assertJsonPath('data.nationality', 'Argentina');

    $nationalities = $this->getJson('/api/admin/users')->assertOk()
        ->collect('data')->pluck('nationality', 'id');
    $this->assertSame('Brasil', $nationalities[$admin->id]);
    $this->assertSame('Argentina', $nationalities[$userId]);
    $this->getJson("/api/admin/users/{$userId}")
        ->assertOk()
        ->assertJsonPath('data.nationality', 'Argentina');
})->with('nationality user types');

test('each user type can correct its nationality on the portal', function (UserType $type) {
    $user = User::factory()->create([
        'email' => 'nationality-portal@ufba.br',
        'type' => $type,
        'is_approved' => true,
    ]);
    $details = [
        'email' => $user->email,
        'secondary_email' => 'nationality-portal@example.com',
    ];

    $this->actingAs($user)
        ->putJson('/api/portal/user', [...$details, 'nationality' => 'Espanha'])
        ->assertOk()
        ->assertJsonPath('data.nationality', 'Espanha');
    $this->putJson('/api/portal/user', $details)
        ->assertOk()
        ->assertJsonPath('data.nationality', 'Espanha');
    $this->getJson('/api/portal/user')->assertOk()->assertJsonPath('data.nationality', 'Espanha');
})->with('nationality user types');

test('the dedicated admin student routes validate and persist nationality', function () {
    $admin = User::factory()->admin()->create(['type' => UserType::ADMIN, 'is_approved' => true]);
    $course = Course::firstOrCreate(['name' => 'Mestrado']);
    $area = Area::create(['area' => 'Área do teste de nacionalidade']);
    $emails = [
        'email' => 'nationality-admin-student@ufba.br',
        'secondary_email' => 'nationality-admin-student@example.com',
    ];
    $registration = [
        ...$emails,
        'name' => 'Discente internacional',
        'registration' => 20261222003,
        'course_id' => $course->id,
        'area_id' => $area->id,
    ];

    $this->actingAs($admin)->postJson('/api/admin/students', [...$registration, 'nationality' => 'Inválida'])
        ->assertUnprocessable()
        ->assertJsonPath('errors.0.field', 'nationality');

    $id = $this->postJson('/api/admin/students', [...$registration, 'nationality' => 'Angola'])
        ->assertCreated()
        ->assertJsonPath('data.nationality', 'Angola')
        ->json('data.id');

    $this->patchJson("/api/admin/students/{$id}", [...$emails, 'nationality' => 'Portugal'])
        ->assertOk()
        ->assertJsonPath('data.nationality', 'Portugal');
    $this->patchJson("/api/admin/students/{$id}", [...$emails, 'nationality' => 'Inválida'])
        ->assertUnprocessable()
        ->assertJsonPath('errors.0.field', 'nationality');
    $this->patchJson("/api/admin/students/{$id}", $emails)
        ->assertOk()
        ->assertJsonPath('data.nationality', 'Portugal');
});

test('the dedicated admin professor routes validate and persist nationality', function () {
    $admin = User::factory()->admin()->create(['type' => UserType::ADMIN, 'is_approved' => true]);
    $registration = [
        'name' => 'Docente internacional',
        'email' => 'nationality-admin-professor@example.com',
    ];

    $this->actingAs($admin)->postJson('/api/admin/professors', [...$registration, 'nationality' => 'Inválida'])
        ->assertUnprocessable()
        ->assertJsonPath('errors.0.field', 'nationality');
    $this->postJson('/api/admin/professors', [...$registration, 'nationality' => ''])
        ->assertUnprocessable()
        ->assertJsonPath('errors.0.field', 'nationality');

    $id = $this->postJson('/api/admin/professors', [...$registration, 'nationality' => 'Colômbia'])
        ->assertCreated()
        ->assertJsonPath('data.nationality', 'Colômbia')
        ->json('data.id');

    $this->patchJson("/api/admin/professors/{$id}", ['nationality' => 'Uruguai'])
        ->assertOk()
        ->assertJsonPath('data.nationality', 'Uruguai');
    $this->patchJson("/api/admin/professors/{$id}", ['nationality' => 'Inválida'])
        ->assertUnprocessable()
        ->assertJsonPath('errors.0.field', 'nationality');
    $this->patchJson("/api/admin/professors/{$id}", ['name' => 'Docente internacional atualizado'])
        ->assertOk()
        ->assertJsonPath('data.nationality', 'Uruguai');
});

test('generic admin registration rejects a missing or invalid user type', function (array $type) {
    $admin = User::factory()->admin()->create(['type' => UserType::ADMIN, 'is_approved' => true]);

    $this->actingAs($admin)->postJson('/api/admin/users', [
        'name' => 'Cadastro administrativo',
        'email' => 'nationality-invalid-type@example.com',
        'password' => 'password123',
        'nationality' => 'Brasil',
        ...$type,
    ])->assertUnprocessable()->assertJsonPath('errors.0.field', 'type');
})->with([
    'ausente' => [[]],
    'inválido' => [['type' => 'invalid']],
]);

test('invalid nationality is rejected without changing the saved profile', function (mixed $invalid) {
    $user = User::factory()->create([
        'type' => UserType::PROFESSOR,
        'is_approved' => true,
        'nationality' => 'Chile',
    ]);

    $this->actingAs($user)->putJson('/api/portal/user', ['nationality' => $invalid])
        ->assertUnprocessable()
        ->assertJsonPath('errors.0.field', 'nationality');

    $this->assertSame('Chile', $user->fresh()->nationality);
})->with([
    'país inexistente' => ['País inexistente'],
    'vazio' => [''],
    'nulo' => [null],
    'lista' => [['Chile']],
]);

test('Fortify returns the nationality after editing a profile', function () {
    $user = User::factory()->create();
    $details = ['name' => $user->name, 'email' => $user->email];

    $this->actingAs($user)
        ->putJson('/api/user/profile-information', [...$details, 'nationality' => 'Canadá'])
        ->assertOk()
        ->assertJsonPath('nationality', 'Canadá');
    $this->putJson('/api/user/profile-information', $details)
        ->assertOk()
        ->assertJsonPath('nationality', 'Canadá');

    $this->assertSame('Canadá', $user->fresh()->nationality);
});
