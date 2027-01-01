<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Http\Requests\User\UpdateSelfRequest;
use App\Mail\StudentRegistrationVerificationMail;
use App\Enums\UserRelationType;
use App\Enums\UserType;
use App\Mail\RegistrationMail;
use App\Models\Course;
use App\Models\User;
use App\Rules\Nationality;
use App\Rules\UniqueUserEmail;
use App\Services\ProductionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    protected ProductionService $productionService;

    public function __construct(ProductionService $productionService)
    {
        $this->productionService = $productionService;
    }

    public function userInfo(Request $request)
    {
        $user = auth()->user();
        $user->loadCount('writerOf')->load('secondaryEmail');

        return response()->json([
            'data' => [
                ...$user->toArray(),
                'secondary_email' => $user->secondaryEmail?->email,
                'ano_ingresso' => $user->ano_ingresso,
                'ano_limite' => $user->ano_limite,
                'status_prazo' => $user->status_prazo?->value,
                'is_atrasado' => $user->is_atrasado,
            ],
        ]);
    }

    public function updateUserInfo(UpdateSelfRequest $request)
    {
        $user = auth()->user();
        $validated = $request->validated();
        $secondaryEmail = $validated['secondary_email'] ?? null;
        unset($validated['secondary_email']);

        DB::transaction(function () use ($user, $validated, $secondaryEmail) {
            $user->update($validated);
            if ($user->type === UserType::STUDENT) {
                $user->secondaryEmail()->updateOrCreate(
                    [],
                    ['email' => strtolower(trim($secondaryEmail))],
                );
            }
        });
        $user->load('secondaryEmail');

        return response()->json([
            'message' => 'Usuário atualizado com sucesso!',
            'data' => [
                ...$user->toArray(),
                'secondary_email' => $user->secondaryEmail?->email,
                'ano_ingresso' => $user->ano_ingresso,
                'ano_limite' => $user->ano_limite,
                'status_prazo' => $user->status_prazo?->value,
                'is_atrasado' => $user->is_atrasado,
            ],
        ], 200);
    }

    public function changePassword(Request $request)
    {
        $validated = $request->validate([
            'password' => 'required|string|min:8|confirmed'
        ]);

        $user = $request->user();

        $user->update([
            'password' => Hash::make($validated['password'])
            ]);

        return response()->json([
            'message' => 'Senha alterada com sucesso',
            ], 200);
    }

    public function requestStudentRegistration(Request $request)
    {
        $request->validate([
            'registration' => ['required', 'string', 'max:255'],
        ]);
        $user = User::where('registration', trim((string) $request->input('registration')))
            ->where('type', UserType::STUDENT)
            ->first();

        if (! $user) {
            return response()->json([
                'message' => 'Matrícula não encontrada no sistema.',
            ], 404);
        }

        $request->merge([
            'email' => strtolower(trim((string) $request->input('email'))),
            'secondary_email' => strtolower(trim((string) $request->input('secondary_email'))),
        ]);
        $validated = $request->validate([
            'is_external' => ['sometimes', 'boolean'],
            'orcid' => ['sometimes', 'nullable', 'string', 'max:255'],
            'nationality' => Nationality::rules(),
            'email' => [
                'required',
                'email:rfc',
                'max:255',
                'regex:/^[^@\s]+@ufba\.br$/i',
                new UniqueUserEmail($user->id),
            ],
            'secondary_email' => [
                'required',
                'email:rfc',
                'max:255',
                'different:email',
                new UniqueUserEmail($user->id),
            ],
        ]);

        $email = strtolower(trim($validated['email']));

        $existingUser = User::whereRaw('LOWER(email) = ?', [$email])
            ->whereKeyNot($user->getKey())
            ->first();

        if ($existingUser) {
            return response()->json([
                'message' => 'Este e-mail já está cadastrado para outra matrícula.',
            ], 422);
        }
        $originalEmail = $user->email;

        $user->email = $email;
        Password::broker()->deleteToken($user);
        $token = Password::broker()->createToken($user);
        $user->email = $originalEmail;

        $verificationParams = [
            'token' => $token,
            'email' => $email,
            'secondary_email' => $validated['secondary_email'],
            'registration' => $user->registration,
        ];
        if (array_key_exists('is_external', $validated)) {
            $verificationParams['is_external'] = $validated['is_external'];
        }
        if (array_key_exists('orcid', $validated)) {
            $verificationParams['orcid'] = $validated['orcid'];
        }
        if (isset($validated['nationality'])) {
            $verificationParams['nationality'] = $validated['nationality'];
        }
        // Só caminho interno do portal (mesma regra do front); o resto é ignorado, sem erro.
        $redirect = $request->input('redirect');
        if (is_string($redirect) && preg_match('#^/(?![/\\\\])[^\t\r\n]*$#D', $redirect)) {
            $verificationParams['redirect'] = $redirect;
        }
        $verificationUrl = config('app.front_url') . '/student-set-password?' . http_build_query($verificationParams);

        Mail::to($email)->send(new StudentRegistrationVerificationMail($user, $verificationUrl));

        return response()->json([
            'message' => 'E-mail de confirmação enviado com sucesso.',
        ], 200);
    }

    public function studentRegistrationOptions()
    {
        return response()->json([
            'advisors' => User::query()
                ->where('type', UserType::PROFESSOR)
                ->orderBy('name')
                ->get(['id', 'name']),
        ]);
    }

    public function registerStudent(Request $request)
    {
        $request->merge([
            'email' => strtolower(trim((string) $request->input('email'))),
            'secondary_email' => strtolower(trim((string) $request->input('secondary_email'))),
        ]);
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'nationality' => Nationality::rules(),
            'registration' => ['required', 'integer', 'min:1', Rule::unique('users', 'registration')],
            'email' => [
                'required',
                'string',
                'email:rfc',
                'max:255',
                'regex:/^[^@\s]+@ufba\.br$/i',
                new UniqueUserEmail(),
            ],
            'secondary_email' => [
                'required',
                'string',
                'email:rfc',
                'max:255',
                'different:email',
                new UniqueUserEmail(),
            ],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'degree' => ['required', Rule::in(['mestrado', 'doutorado'])],
            'advisor_id' => ['required', Rule::exists('users', 'id')->where('type', UserType::PROFESSOR->value)],
            'is_external' => ['sometimes', 'boolean'],
            'orcid' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);

        $email = strtolower(trim($validated['email']));

        $courseName = $validated['degree'] === 'mestrado' ? 'Mestrado' : 'Doutorado';
        $course = Course::where('name', $courseName)->first();
        if (! $course) {
            return response()->json([
                'message' => "O curso de {$courseName} não está configurado no sistema.",
            ], 422);
        }

        $user = DB::transaction(function () use ($validated, $email, $course) {
            $user = User::create([
                'name' => $validated['name'],
                'nationality' => $validated['nationality'] ?? User::DEFAULT_NATIONALITY,
                'registration' => $validated['registration'],
                'email' => $email,
                'password' => Hash::make($validated['password']),
                'type' => UserType::STUDENT,
                'course_id' => $course->id,
                'is_external' => $validated['is_external'] ?? false,
                'orcid' => $validated['orcid'] ?? null,
            ]);
            $user->is_approved = true;
            $user->save();
            $user->advisors()->attach($validated['advisor_id'], [
                'relation_type' => UserRelationType::ADVISOR->value,
            ]);
            $user->secondaryEmail()->updateOrCreate(
                [],
                ['email' => strtolower(trim($validated['secondary_email']))],
            );

            return $user->load('secondaryEmail');
        });

        Mail::to($user->email)->send(new RegistrationMail($user, 'self_registered'));

        return $this->studentRegistrationResponse(
            $user,
            'Cadastro realizado com sucesso. Você já pode acessar o sistema.',
            201,
        );
    }

    public function confirmStudentRegistration(Request $request)
    {
        $request->validate([
            'registration' => ['required', 'string', 'max:255'],
        ]);
        $user = User::where('registration', trim((string) $request->input('registration')))->first();
        if (! $user) {
            return response()->json([
                'message' => 'Matrícula não encontrada no sistema.',
            ], 404);
        }

        $request->merge([
            'email' => strtolower(trim((string) $request->input('email'))),
            'secondary_email' => strtolower(trim((string) $request->input('secondary_email'))),
        ]);
        $validated = $request->validate([
            'email' => [
                'required',
                'email:rfc',
                'max:255',
                'regex:/^[^@\s]+@ufba\.br$/i',
                new UniqueUserEmail($user->id),
            ],
            'secondary_email' => [
                'required',
                'email:rfc',
                'max:255',
                'different:email',
                new UniqueUserEmail($user->id),
            ],
            'token' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'nationality' => Nationality::rules(),
            'is_external' => ['sometimes', 'boolean'],
            'orcid' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);

        $email = strtolower(trim($validated['email']));
        $originalEmail = $user->email;

        $emailAlreadyUsedByAnotherUser = User::whereRaw('LOWER(email) = ?', [$email])
            ->whereKeyNot($user->getKey())
            ->exists();

        if ($emailAlreadyUsedByAnotherUser) {
            return response()->json([
                'message' => 'Este e-mail já está cadastrado para outra matrícula.',
            ], 422);
        }

        $user->email = $email;

        if (strtolower((string) $originalEmail) !== '' && strtolower((string) $originalEmail) !== $email) {
            $user->email = $originalEmail;
            return response()->json([
                'message' => 'Este e-mail não está associado a essa matrícula.',
            ], 422);
        }

        if (! Password::broker()->tokenExists($user, $validated['token'])) {
            $user->email = $originalEmail;
            return response()->json([
                'message' => 'Link de confirmação inválido ou expirado.',
            ], 422);
        }

        DB::transaction(function () use ($user, $email, $validated) {
            $userData = [
                'email' => $email,
                'password' => Hash::make($validated['password']),
                'email_verified_at' => now(),
                'is_approved' => true,
            ];
            if (array_key_exists('is_external', $validated)) {
                $userData['is_external'] = $validated['is_external'];
            }
            if (array_key_exists('orcid', $validated)) {
                $userData['orcid'] = $validated['orcid'];
            }
            if (isset($validated['nationality'])) {
                $userData['nationality'] = $validated['nationality'];
            }
            $user->forceFill($userData)->save();
            $user->secondaryEmail()->create([
                'email' => strtolower(trim($validated['secondary_email'])),
            ]);
        });

        Password::broker()->deleteToken($user);

        return $this->studentRegistrationResponse(
            $user,
            'Cadastro confirmado com sucesso.',
        );
    }

    private function studentRegistrationResponse(User $user, string $message, int $status = 200)
    {
        return response()->json([
            'message' => $message,
            'token' => $user->createToken('login')->plainTextToken,
            'name' => $user->name,
            'nationality' => $user->nationality,
            'role' => $user->is_admin ? 'admin' : 'basic',
            'type' => $user->type->value,
            'is_approved' => $user->is_approved,
        ], $status);
    }
}
