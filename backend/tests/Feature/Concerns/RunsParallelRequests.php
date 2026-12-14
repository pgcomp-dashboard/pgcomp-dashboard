<?php

namespace Tests\Feature\Concerns;

use Closure;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Requisições realmente simultâneas, cada uma num processo (e numa conexão) própria, para os
 * testes de concorrência. Os dados precisam estar commitados para os processos se verem:
 * o teste NÃO usa RefreshDatabase; o banco é recriado antes e invalidado depois.
 */
trait RunsParallelRequests
{
    protected function setUpRunsParallelRequests(): void
    {
        if (! function_exists('pcntl_fork') || ! function_exists('posix_kill')) {
            $this->markTestSkipped('Requer as extensões pcntl e posix.');
        }

        $this->artisan('migrate:fresh');
        // Trava compartilhada entre os processos (o "array" dos testes é de um processo só). Fica no
        // /tmp: numa pasta montada do Windows (WSL), a trava em arquivo falha sob disputa.
        $locks = sys_get_temp_dir() . '/parallel-requests-cache';
        config([
            'cache.default' => 'file',
            'cache.stores.file.path' => $locks,
            'cache.stores.file.lock_path' => $locks,
        ]);
        Cache::forgetDriver('file');
        $this->beforeApplicationDestroyed(fn () => RefreshDatabaseState::$migrated = false);
    }

    /**
     * @param array<string, array{send: Closure, pauseAfter: string, pause: float, delay?: float}> $requests
     *        pauseAfter: regex da primeira consulta depois da qual o processo para por `pause` segundos,
     *        abrindo a janela da corrida; delay: espera antes de começar.
     * @return array<string, int> status HTTP por requisição
     */
    protected function inParallel(array $requests): array
    {
        // Os processos filhos não podem herdar o socket da conexão do pai.
        DB::purge();
        $results = tempnam(sys_get_temp_dir(), 'parallel');
        $children = [];

        foreach ($requests as $name => $request) {
            $pid = pcntl_fork();
            if ($pid === 0) {
                $this->runChild($name, $request, $results);
            }
            $children[] = $pid;
        }

        foreach ($children as $pid) {
            pcntl_waitpid($pid, $status);
        }

        $statuses = [];
        foreach (file($results, FILE_IGNORE_NEW_LINES) as $line) {
            [$name, $code] = explode(' ', $line);
            $statuses[$name] = (int) $code;
        }
        unlink($results);

        return $statuses;
    }

    private function runChild(string $name, array $request, string $results): never
    {
        $code = 0;
        try {
            usleep((int) (($request['delay'] ?? 0) * 1_000_000));
            $paused = false;
            DB::listen(function (QueryExecuted $query) use ($request, &$paused) {
                if (! $paused && preg_match($request['pauseAfter'], $query->sql)) {
                    $paused = true;
                    usleep((int) ($request['pause'] * 1_000_000));
                }
            });
            $code = $request['send']()->getStatusCode();
        } finally {
            file_put_contents($results, "{$name} {$code}\n", FILE_APPEND | LOCK_EX);
            // Encerra sem passar pelos finalizadores do PHPUnit herdados do pai.
            posix_kill(getmypid(), SIGKILL);
        }
    }
}
