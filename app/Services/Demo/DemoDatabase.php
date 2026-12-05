<?php

namespace App\Services\Demo;

use Illuminate\Support\Facades\DB;
use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * The demo baseline: a gzip'd dump of the demo database (storage/app/demo/), tied to the database
 * it was taken from so it can never be restored into another one.
 */
class DemoDatabase
{
    protected array $config;

    public function __construct()
    {
        $this->config = config('database.connections.' . config('database.default'));
    }

    public function name(): string
    {
        return (string) DB::connection()->getDatabaseName();
    }

    public function baselinePath(): string
    {
        return storage_path('app/demo/baseline-' . preg_replace('/[^A-Za-z0-9_-]/', '', $this->name()) . '.sql.gz');
    }

    protected function metaPath(): string
    {
        return $this->baselinePath() . '.json';
    }

    public function hasBaseline(): bool
    {
        if (!is_file($this->baselinePath()) || !is_file($this->metaPath())) {
            return false;
        }
        $meta = json_decode((string) file_get_contents($this->metaPath()), true);

        return ($meta['database'] ?? null) === $this->name();
    }

    public function dump(): string
    {
        @mkdir(dirname($this->baselinePath()), 0750, true);
        $tmp = $this->baselinePath() . '.tmp';
        $this->run('mysqldump --single-transaction --quick --routines --no-tablespaces -h "$DB_HOST" -P "$DB_PORT" -u "$DB_USER" "$DB_NAME" | gzip > "$OUT"', ['OUT' => $tmp]);
        rename($tmp, $this->baselinePath());
        file_put_contents($this->metaPath(), json_encode(['database' => $this->name(), 'taken_at' => now()->toIso8601String()]));

        return $this->baselinePath();
    }

    public function restore(): void
    {
        if (!$this->hasBaseline()) {
            throw new RuntimeException('No demo baseline for ' . $this->name());
        }
        $this->run('gunzip -c "$IN" | mysql -h "$DB_HOST" -P "$DB_PORT" -u "$DB_USER" "$DB_NAME"', ['IN' => $this->baselinePath()]);
    }

    /** Values reach the shell as environment variables, never spliced into the command. */
    protected function run(string $command, array $env): void
    {
        $process = new Process(['bash', '-o', 'pipefail', '-c', $command], null, array_merge([
            'DB_HOST' => (string) ($this->config['host'] ?? '127.0.0.1'),
            'DB_PORT' => (string) ($this->config['port'] ?? '3306'),
            'DB_USER' => (string) ($this->config['username'] ?? ''),
            'DB_NAME' => $this->name(),
            'MYSQL_PWD' => (string) ($this->config['password'] ?? ''),
        ], $env));
        $process->setTimeout(3600);
        $process->run();
        if (!$process->isSuccessful()) {
            throw new RuntimeException(trim($process->getErrorOutput()) ?: 'Database command failed');
        }
    }
}
