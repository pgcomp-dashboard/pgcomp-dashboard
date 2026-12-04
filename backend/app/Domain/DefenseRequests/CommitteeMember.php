<?php

namespace App\Domain\DefenseRequests;

use App\Models\User;
use App\Support\Orcid;
use Closure;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use RuntimeException;

/**
 * Pessoa numa vaga da banca: {user_id?, name, affiliation, lattes, email, orcid, document}.
 *
 * `document` (CPF/Passaporte) é gravado cifrado dentro do JSON: assim não aparece em SQL
 * logado, e só sai pela API nos endpoints de edição (DefenseRequestPolicy::viewDocuments).
 */
class CommitteeMember
{
    public const INTERNAL_AFFILIATION = 'PGCOMP/UFBA';

    public const MISSING_PROFILE = 'Informe o link do Lattes (para estrangeiros ou sem Lattes, o ORCID ou o perfil institucional).';

    /** Mesma regra do wizard (types.ts): algo@dominio.tld. */
    public const EMAIL_PATTERN = '/^[^\s@]+@[^\s@]+\.[^\s@]+$/u';

    /** Regras dos campos de pessoa, usadas na banca e no cadastro de externos. */
    public static function personRules(bool $required, string $prefix = ''): array
    {
        $base = $required ? 'required' : 'nullable';
        $with = $prefix === '' ? 'required' : "required_with:{$prefix}name";

        return [
            "{$prefix}name" => [$base, 'string', 'max:255'],
            "{$prefix}affiliation" => [$base, $with, 'string', 'max:255'],
            // Art. 1º: Lattes; para estrangeiros ou sem Lattes, ORCID ou perfil institucional.
            "{$prefix}lattes" => ['nullable', 'url:http,https', 'max:500'],
            "{$prefix}email" => ['bail', $base, $with, 'string', 'email', 'regex:'.self::EMAIL_PATTERN, 'max:255'],
            "{$prefix}orcid" => ['nullable', self::orcidRule()],
        ];
    }

    public static function orcidRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            if (Orcid::parse($value) === false) {
                $fail('ORCID inválido: informe os 16 dígitos (0000-0000-0000-0000) ou o link orcid.org.');
            }
        };
    }

    public static function isFilled(mixed $value): bool
    {
        return is_array($value) && is_string($value['name'] ?? null) && trim($value['name']) !== '';
    }

    /** Forma gravada (só as chaves conhecidas, normalizadas; documento cifrado). */
    public static function toStore(mixed $value): ?array
    {
        if (! self::isFilled($value)) {
            return null;
        }

        return [
            'user_id' => isset($value['user_id']) ? (int) $value['user_id'] : null,
            'name' => trim($value['name']),
            'affiliation' => trim((string) ($value['affiliation'] ?? '')),
            'lattes' => ($value['lattes'] ?? null) ?: null,
            'email' => self::email($value['email'] ?? null),
            'orcid' => Orcid::normalize($value['orcid'] ?? null),
            'document' => self::encrypt($value['document'] ?? null),
        ];
    }

    /** Forma gravada no rascunho: como foi digitado, mesmo incompleto ou inválido (documento cifrado). */
    public static function toDraft(mixed $value): ?array
    {
        if (! is_array($value)) {
            return null;
        }
        $member = ['user_id' => isset($value['user_id']) ? (int) $value['user_id'] : null];
        foreach (['name', 'affiliation'] as $key) {
            $member[$key] = (string) ($value[$key] ?? '');
        }
        foreach (['lattes', 'email', 'orcid'] as $key) {
            $member[$key] = ($value[$key] ?? null) ?: null;
        }
        $member['external_member_id'] = isset($value['external_member_id']) ? (int) $value['external_member_id'] : null;
        $member['document'] = self::encrypt($value['document'] ?? null);

        return array_filter($member) === [] ? null : $member;
    }

    private static function encrypt(mixed $document): ?string
    {
        $document = trim((string) $document);
        if ($document === '') {
            return null;
        }
        try {
            return Crypt::encryptString($document);
        } catch (RuntimeException $e) {
            // Sem APP_KEY (ou inválida): nada pode ser gravado em claro.
            report($e);
            throw new DefenseRequestUnavailable('O servidor não está configurado para guardar CPF/Passaporte com segurança, e nada foi salvo. Apague o CPF/Passaporte para continuar ou avise a secretaria do PGCOMP.');
        }
    }

    /** Forma devolvida pela API: sem documento, ou com ele decifrado para quem edita. */
    public static function toShow(mixed $value, bool $withDocument): mixed
    {
        if (! is_array($value) || ! array_key_exists('document', $value)) {
            return $value;
        }
        if (! $withDocument) {
            unset($value['document']);

            return $value;
        }
        try {
            $value['document'] = $value['document'] ? Crypt::decryptString($value['document']) : null;
        } catch (DecryptException) {
            $value['document'] = null;
        } catch (RuntimeException $e) {
            report($e);
            throw new DefenseRequestUnavailable('O servidor não está configurado para ler os CPF/Passaporte desta solicitação. Avise a secretaria do PGCOMP.');
        }

        return $value;
    }

    /** Docente do cadastro, como entra numa vaga (o ORCID de enfeite 0000-… vira vazio). */
    public static function fromUser(User $user): array
    {
        return [
            'user_id' => $user->id,
            'name' => $user->name,
            'affiliation' => self::INTERNAL_AFFILIATION,
            'lattes' => $user->lattes_url ?: null,
            'email' => self::email($user->email),
            'orcid' => Orcid::normalize($user->orcid),
        ];
    }

    /** Externo ao PGCOMP: não é docente do portal e a afiliação não é o PGCOMP. */
    public static function isExternal(array $member): bool
    {
        return empty($member['user_id']) && ! preg_match('/pgcomp/i', (string) ($member['affiliation'] ?? ''));
    }

    /** ORCID do campo próprio ou, em registros antigos, o link posto no lugar do Lattes. */
    public static function orcid(array $member): ?string
    {
        return Orcid::normalize($member['orcid'] ?? null) ?? Orcid::normalize($member['lattes'] ?? null);
    }

    /** Marcas que identificam a pessoa; duas vagas com uma marca em comum são a mesma pessoa. */
    public static function identities(array $member): array
    {
        $orcid = self::orcid($member);
        $email = self::email($member['email'] ?? null);

        return array_values(array_filter([
            empty($member['user_id']) ? null : 'id:'.(int) $member['user_id'],
            'nome:'.self::normalizeName((string) ($member['name'] ?? '')),
            $email ? "email:{$email}" : null,
            $orcid ? "orcid:{$orcid}" : null,
        ]));
    }

    /** A vaga é de um destes docentes? Com user_id vale o cadastro; digitado à mão, qualquer marca em comum. */
    public static function isOneOf(array $member, Collection $users): bool
    {
        if (! empty($member['user_id'])) {
            return $users->contains('id', (int) $member['user_id']);
        }
        $mine = self::identities($member);

        return $users->contains(fn (User $u) => array_intersect($mine, self::identities(self::fromUser($u))) !== []);
    }

    public static function email(mixed $value): ?string
    {
        $email = is_string($value) ? mb_strtolower(trim($value)) : '';

        return $email === '' ? null : $email;
    }

    public static function normalizeName(string $name): string
    {
        return mb_strtolower(preg_replace('/\s+/u', ' ', trim($name)));
    }
}
