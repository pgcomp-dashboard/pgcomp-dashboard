<?php

namespace Tests\Feature;

use App\Enums\UserType;
use App\Mail\StudentRegistrationVerificationMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Destino preservado no link de confirmação do discente (RF-20). */
class StudentRegistrationDestinationTest extends TestCase
{
    use RefreshDatabase;

    public function test_ca99_verification_link_keeps_the_internal_destination(): void
    {
        $query = $this->requestVerificationLinkQuery(['redirect' => '/portal/awards?novo=1']);

        $this->assertSame('/portal/awards?novo=1', $query['redirect'] ?? null);
    }

    public function test_ca101_verification_link_ignores_destinations_outside_the_portal(): void
    {
        $destinations = [
            'https://evil.example.com',
            '//evil.example.com',
            '/\\evil.example.com',
            "/\t/evil.example.com",
            'portal/awards',
            ['/portal/awards'],
        ];

        foreach ($destinations as $destination) {
            $query = $this->requestVerificationLinkQuery(['redirect' => $destination]);

            $this->assertArrayNotHasKey('redirect', $query, json_encode($destination));
        }
    }

    /** Pede o cadastro de um discente da base e devolve os parâmetros do link enviado. */
    private function requestVerificationLinkQuery(array $extra): array
    {
        Mail::fake();
        $registration = random_int(100000000, 2147483647);
        User::factory()->create([
            'type' => UserType::STUDENT,
            'registration' => $registration,
            'email' => null,
        ]);

        $this->postJson('/api/student-registration/request', [
            'registration' => (string) $registration,
            'email' => 'student-'.uniqid().'@ufba.br',
            'secondary_email' => 'student-alt-'.uniqid().'@example.com',
            ...$extra,
        ])->assertOk();

        $mail = Mail::sent(StudentRegistrationVerificationMail::class)->sole();
        parse_str((string) parse_url($mail->verificationUrl, PHP_URL_QUERY), $query);

        return $query;
    }
}
