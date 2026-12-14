<?php

namespace App\Services;

use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use JsonException;
use RuntimeException;
use Throwable;

class EmployeeImportLogFileService
{
    private const DIRECTORY = 'employee-import-logs';

    /**
     * @param  array<string, mixed>  $log
     *
     * @throws JsonException
     */
    public function write(string $batchId, array $log): void
    {
        $written = Storage::disk('local')->put(
            $this->path($batchId),
            json_encode($log, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
        );

        if (! $written) {
            throw new RuntimeException('Could not write the employee import log file.');
        }
    }

    /**
     * @param  array<string, mixed>  $initialLog
     */
    public function recordFailure(string $batchId, array $initialLog, Throwable $exception): void
    {
        $path = $this->path($batchId);
        $disk = Storage::disk('local');
        $log = $disk->exists($path) ? $this->read($batchId) : $initialLog;
        $errors = $log['errors'] ?? [];

        if ($exception instanceof ValidationException) {
            foreach ($exception->errors() as $field => $messages) {
                foreach ($messages as $message) {
                    $errors[] = [
                        'field' => $field,
                        'row' => null,
                        'number' => null,
                        'message' => $message,
                    ];
                }
            }
        } else {
            $errors[] = [
                'field' => 'import',
                'row' => null,
                'number' => null,
                'exception' => class_basename($exception),
                'message' => $exception instanceof LockTimeoutException
                    ? 'Another employee import is in progress. Try again shortly.'
                    : 'The import failed due to a system error. Check the Laravel application log for details.',
            ];
        }

        $log['status'] = 'failed';
        $log['completed_at'] = now()->toIso8601String();
        $log['errors'] = $errors;
        $log['summary'] = [
            ...(is_array($log['summary'] ?? null) ? $log['summary'] : []),
            'error_count' => count($errors),
        ];

        $this->write($batchId, $log);
    }

    public function recordDiscard(string $batchId): void
    {
        $log = $this->read($batchId);
        $log['status'] = 'discarded';
        $log['completed_at'] = now()->toIso8601String();

        $this->write($batchId, $log);
    }

    /**
     * @param  array{created: int, updated: int, total: int, records: list<array<string, mixed>>}  $result
     */
    public function recordCompletion(string $batchId, array $result): void
    {
        $log = $this->read($batchId);
        $log['status'] = ($log['errors'] ?? []) === [] ? 'completed' : 'completed_with_errors';
        $log['completed_at'] = now()->toIso8601String();
        $log['records'] = $result['records'];
        $log['summary'] = [
            ...($log['summary'] ?? []),
            'created' => $result['created'],
            'updated' => $result['updated'],
            'processed' => $result['total'],
            'error_count' => count($log['errors'] ?? []),
        ];

        $this->write($batchId, $log);
    }

    /**
     * @return list<array{
     *     batch_id: string,
     *     batch_label: string,
     *     status: string,
     *     file_name: string|null,
     *     actor_name: string|null,
     *     started_at: string,
     *     completed_at: string|null,
     *     summary: array<string, int>,
     *     record_count: int,
     *     error_count: int
     * }>
     *
     * @throws JsonException
     */
    public function all(?string $search = null): array
    {
        $disk = Storage::disk('local');
        $logs = [];
        $matchesSearchByBatch = [];

        foreach ($disk->files(self::DIRECTORY) as $path) {
            $batchId = pathinfo($path, PATHINFO_FILENAME);
            if (! Str::isUuid($batchId)) {
                continue;
            }

            $log = $this->read($batchId);
            $matchesSearchByBatch[$batchId] = $search === '' || $search === null || $this->matchesSearch($log, $search);

            $logs[] = [
                'batch_id' => $batchId,
                'status' => (string) ($log['status'] ?? 'unknown'),
                'file_name' => is_string($log['file_name'] ?? null) ? $log['file_name'] : null,
                'actor_name' => is_string($log['actor']['name'] ?? null) ? $log['actor']['name'] : null,
                'started_at' => (string) ($log['started_at'] ?? ''),
                'completed_at' => is_string($log['completed_at'] ?? null) ? $log['completed_at'] : null,
                'summary' => is_array($log['summary'] ?? null) ? $log['summary'] : [],
                'record_count' => count($log['records'] ?? []),
                'error_count' => count($log['errors'] ?? []),
            ];
        }

        usort($logs, function (array $first, array $second): int {
            $startedAtOrder = strcmp($first['started_at'], $second['started_at']);

            return $startedAtOrder !== 0 ? $startedAtOrder : strcmp($first['batch_id'], $second['batch_id']);
        });

        $sequenceByDate = [];
        foreach ($logs as &$log) {
            $date = substr($log['started_at'], 0, 10);
            if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $date, $dateParts)
                || ! checkdate((int) $dateParts[2], (int) $dateParts[3], (int) $dateParts[1])) {
                throw new RuntimeException('The employee import log has an invalid start date.');
            }

            $sequenceByDate[$date] = ($sequenceByDate[$date] ?? 0) + 1;
            $log['batch_label'] = $date.'_'.str_pad((string) $sequenceByDate[$date], 2, '0', STR_PAD_LEFT);
        }
        unset($log);

        if ($search !== '' && $search !== null) {
            $logs = array_values(array_filter(
                $logs,
                fn (array $log): bool => $matchesSearchByBatch[$log['batch_id']],
            ));
        }

        usort($logs, function (array $first, array $second): int {
            $startedAtOrder = strcmp($second['started_at'], $first['started_at']);

            return $startedAtOrder !== 0 ? $startedAtOrder : strcmp($second['batch_id'], $first['batch_id']);
        });

        return $logs;
    }

    /**
     * @return array<string, mixed>
     *
     * @throws JsonException
     */
    public function read(string $batchId): array
    {
        $path = $this->path($batchId);
        $disk = Storage::disk('local');
        if (! $disk->exists($path)) {
            throw new RuntimeException('The requested employee import log does not exist.');
        }

        $log = json_decode($disk->get($path), true, flags: JSON_THROW_ON_ERROR);
        if (! is_array($log)) {
            throw new RuntimeException('The employee import log file is invalid.');
        }

        return $log;
    }

    public function path(string $batchId): string
    {
        if (! Str::isUuid($batchId)) {
            throw new RuntimeException('The employee import log identifier is invalid.');
        }

        return self::DIRECTORY.'/'.$batchId.'.json';
    }

    /**
     * @param  array<string, mixed>  $log
     */
    private function matchesSearch(array $log, string $search): bool
    {
        $search = Str::lower($search);

        foreach ([...($log['records'] ?? []), ...($log['errors'] ?? [])] as $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $number = (string) ($entry['employee_number'] ?? $entry['number'] ?? '');
            $name = (string) ($entry['employee_name'] ?? $entry['name'] ?? '');
            if (Str::contains(Str::lower($number.' '.$name), $search)) {
                return true;
            }
        }

        return false;
    }
}
