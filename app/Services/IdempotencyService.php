<?php

namespace App\Services;

use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class IdempotencyService
{
    public const TTL_HOURS = 24;

    /**
     * Build a deterministic SHA-256 request fingerprint covering both scalar inputs
     * and multipart uploaded files (hashing actual file contents, ignoring temp paths).
     */
    public function buildRequestHash(Request $request): string
    {
        $scalars = $request->except(['_token', '_method']);
        // Strip UploadedFile instances from scalar copy to avoid temp-path drift
        $normalizedScalars = $this->normalizeValue($scalars);
        $files = $this->normalizeFiles($request->allFiles());

        $payload = [
            'method' => strtoupper($request->method()),
            'inputs' => $normalizedScalars,
            'files'  => $files,
        ];

        return hash('sha256', json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }

    /**
     * Execute a mutating API callback with idempotency protection when `Idempotency-Key` header is present.
     *
     * States:
     * - processing: concurrent duplicate returns 409 Conflict
     * - completed (2xx): replays exact response JSON & HTTP status with `Idempotency-Replayed: true`
     * - failed (422/4xx/5xx/exception): allows client retry with the same key
     */
    public function execute(Request $request, string $endpoint, callable $callback): JsonResponse
    {
        $key = trim((string) $request->header('Idempotency-Key', ''));
        if ($key === '') {
            return $callback();
        }

        if (strlen($key) > 128 || !preg_match('/^[A-Za-z0-9\-_:.]+$/', $key)) {
            return response()->json([
                'success' => false,
                'status'  => false,
                'message' => 'Invalid Idempotency-Key format. Use 1-128 alphanumeric, dash, underscore, colon, or dot characters.',
            ], 422);
        }

        $userId = (int) auth()->id();
        if (!$userId || !Schema::hasTable('api_idempotency_keys')) {
            return $callback();
        }

        $requestHash = $this->buildRequestHash($request);
        $recordId = null;

        $acquisition = $this->acquireSlot($userId, $key, $endpoint, $requestHash, $recordId);
        if ($acquisition instanceof JsonResponse) {
            return $acquisition;
        }

        try {
            /** @var JsonResponse $response */
            $response = $callback();
        } catch (\Throwable $e) {
            DB::table('api_idempotency_keys')
                ->where('id', $recordId)
                ->update([
                    'status'     => 'failed',
                    'updated_at' => now(),
                ]);
            throw $e;
        }

        $statusCode = $response->getStatusCode();
        $isSuccess = $statusCode >= 200 && $statusCode < 300;

        DB::table('api_idempotency_keys')
            ->where('id', $recordId)
            ->update([
                'status'        => $isSuccess ? 'completed' : 'failed',
                'status_code'   => $statusCode,
                'response_json' => $isSuccess ? $response->getContent() : null,
                'expires_at'    => now()->addHours(self::TTL_HOURS),
                'updated_at'    => now(),
            ]);

        return $response;
    }

    /**
     * Atomically reserve an idempotency slot or return a replay/conflict response.
     */
    protected function acquireSlot(int $userId, string $key, string $endpoint, string $requestHash, ?int &$recordId): ?JsonResponse
    {
        try {
            $recordId = DB::table('api_idempotency_keys')->insertGetId([
                'user_id'         => $userId,
                'idempotency_key' => $key,
                'endpoint'        => $endpoint,
                'request_hash'    => $requestHash,
                'status'          => 'processing',
                'status_code'     => null,
                'response_json'   => null,
                'expires_at'      => now()->addHours(self::TTL_HOURS),
                'created_at'      => now(),
                'updated_at'      => now(),
            ]);

            return null;
        } catch (QueryException $e) {
            if (!$this->isUniqueViolation($e)) {
                throw $e;
            }
        }

        return DB::transaction(function () use ($userId, $key, $endpoint, $requestHash, &$recordId) {
            $row = DB::table('api_idempotency_keys')
                ->where('user_id', $userId)
                ->where('idempotency_key', $key)
                ->where('endpoint', $endpoint)
                ->lockForUpdate()
                ->first();

            if (!$row) {
                $recordId = DB::table('api_idempotency_keys')->insertGetId([
                    'user_id'         => $userId,
                    'idempotency_key' => $key,
                    'endpoint'        => $endpoint,
                    'request_hash'    => $requestHash,
                    'status'          => 'processing',
                    'expires_at'      => now()->addHours(self::TTL_HOURS),
                    'created_at'      => now(),
                    'updated_at'      => now(),
                ]);

                return null;
            }

            $recordId = (int) $row->id;
            $isExpired = $row->expires_at && now()->greaterThan($row->expires_at);

            if ($isExpired) {
                DB::table('api_idempotency_keys')
                    ->where('id', $recordId)
                    ->update([
                        'request_hash'  => $requestHash,
                        'status'        => 'processing',
                        'status_code'   => null,
                        'response_json' => null,
                        'expires_at'    => now()->addHours(self::TTL_HOURS),
                        'updated_at'    => now(),
                    ]);

                return null;
            }

            if ($row->request_hash !== $requestHash) {
                return response()->json([
                    'success' => false,
                    'status'  => false,
                    'message' => 'Idempotency-Key has already been used with a different request payload.',
                ], 409);
            }

            if ($row->status === 'completed') {
                $decoded = json_decode((string) $row->response_json, true);
                return response()->json(
                    is_array($decoded) ? $decoded : ['success' => true, 'status' => true],
                    (int) ($row->status_code ?: 200)
                )->header('Idempotency-Replayed', 'true');
            }

            if ($row->status === 'processing') {
                return response()->json([
                    'success' => false,
                    'status'  => false,
                    'message' => 'A duplicate request with this Idempotency-Key is currently processing.',
                ], 409);
            }

            // Failed state is retryable with matching payload hash
            DB::table('api_idempotency_keys')
                ->where('id', $recordId)
                ->update([
                    'status'        => 'processing',
                    'status_code'   => null,
                    'response_json' => null,
                    'expires_at'    => now()->addHours(self::TTL_HOURS),
                    'updated_at'    => now(),
                ]);

            return null;
        });
    }

    protected function normalizeValue(mixed $value): mixed
    {
        if ($value instanceof UploadedFile) {
            return null;
        }
        if (is_array($value)) {
            $out = [];
            foreach ($value as $k => $v) {
                if ($v instanceof UploadedFile) {
                    continue;
                }
                $out[$k] = $this->normalizeValue($v);
            }
            if (!$this->isList($out)) {
                ksort($out);
            }
            return $out;
        }
        if (is_bool($value) || is_null($value)) {
            return $value;
        }
        return (string) $value;
    }

    protected function normalizeFiles(array $files, string $prefix = ''): array
    {
        $entries = [];
        ksort($files);

        foreach ($files as $key => $fileOrArray) {
            $fullKey = $prefix === '' ? (string) $key : "{$prefix}.{$key}";
            if ($fileOrArray instanceof UploadedFile) {
                $realPath = $fileOrArray->getRealPath();
                $entries[] = [
                    'field'  => $fullKey,
                    'mime'   => (string) $fileOrArray->getClientMimeType(),
                    'size'   => (int) $fileOrArray->getSize(),
                    'sha256' => ($realPath && is_file($realPath)) ? hash_file('sha256', $realPath) : null,
                ];
            } elseif (is_array($fileOrArray)) {
                $entries = array_merge($entries, $this->normalizeFiles($fileOrArray, $fullKey));
            }
        }

        return $entries;
    }

    protected function isList(array $arr): bool
    {
        return array_keys($arr) === range(0, count($arr) - 1);
    }

    protected function isUniqueViolation(QueryException $e): bool
    {
        $sqlState = (string) ($e->errorInfo[0] ?? $e->getCode());
        $driverCode = (int) ($e->errorInfo[1] ?? 0);

        return in_array($sqlState, ['23000', '23505'], true) || in_array($driverCode, [19, 1062], true);
    }
}
