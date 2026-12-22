<?php

namespace App\Domain\Lattes;

use App\Domain\Lattes\Exceptions\UnreadableLattesFile;
use App\Exceptions\UserFacingException;
use Closure;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * O que quem enviou o currículo lê quando o envio falha. Nunca repasse a mensagem da exceção:
 * ela traz SQL, caminhos e nomes de tabela.
 */
final class LattesUploadErrors
{
    public const UNREADABLE_FILE = 'Não foi possível ler o currículo. Envie o XML exportado do Lattes ou o ZIP dessa exportação.';

    public const IMPORT_FAILED = 'Não foi possível importar o currículo agora, e nada foi alterado. Tente de novo mais tarde; se o erro continuar, avise a secretaria do PGCOMP.';

    public const AWARDS_FAILED = 'Os prêmios do currículo não puderam ser importados agora. Envie o currículo de novo mais tarde para importá-los.';

    public const INTERNATIONALIZATION_FAILED = 'As ações de internacionalização do currículo não puderam ser importadas agora. Envie o currículo de novo mais tarde para importá-las.';

    /**
     * Roda a importação e troca a falha pela mensagem certa: arquivo ilegível vira erro de
     * validação no campo do arquivo; qualquer outra falha vai para o log e vira IMPORT_FAILED.
     *
     * @template T
     * @param Closure(): T $import
     * @return T
     */
    public static function guard(string $field, Closure $import): mixed
    {
        try {
            return $import();
        } catch (ValidationException|UserFacingException $e) {
            throw $e;
        } catch (UnreadableLattesFile) {
            throw ValidationException::withMessages([$field => self::UNREADABLE_FILE]);
        } catch (Throwable $e) {
            report($e);

            throw new UserFacingException(self::IMPORT_FAILED, 500, $e);
        }
    }
}
