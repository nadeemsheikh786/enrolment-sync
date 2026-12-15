<?php

declare(strict_types=1);

namespace EnrolmentSync\Tests\Support;

/** Runs public/index.php in the PHP built-in server for end-to-end API tests. */
final class HttpServer
{
    /** @var resource */
    private $process;
    public readonly string $logFile;

    /** @param array<string, string> $env */
    public function __construct(public readonly int $port, array $env = [])
    {
        $db = TestDatabase::config();
        $this->logFile = (string) tempnam(sys_get_temp_dir(), 'srv');
        $root = dirname(__DIR__, 2);
        $env = array_merge([
            'PATH' => (string) getenv('PATH'),
            'DB_HOST' => $db->host, 'DB_PORT' => (string) $db->port, 'DB_NAME' => $db->database,
            'DB_APP_USER' => $db->user, 'DB_APP_PASSWORD' => $db->password,
            'UPLOAD_DIR' => sys_get_temp_dir() . '/enrolment-sync-test-uploads',
            'PREVIEW_TOKEN_SECRET' => str_repeat('s', 40),
            'CORS_ORIGIN' => 'http://localhost:5173',
            'LOG_LEVEL' => 'info',
        ], $env);
        $process = proc_open(
            [PHP_BINARY, '-d', 'upload_max_filesize=8M', '-d', 'post_max_size=9M', '-d', 'expose_php=0', '-S', '127.0.0.1:' . $port, $root . '/public/index.php'],
            [1 => ['file', $this->logFile, 'a'], 2 => ['file', $this->logFile, 'a']],
            $pipes,
            $root,
            $env,
        );
        if (!is_resource($process)) {
            throw new \RuntimeException('Cannot start the test server.');
        }
        $this->process = $process;
        for ($i = 0; $i < 50; $i++) {
            $socket = @fsockopen('127.0.0.1', $port);
            if ($socket !== false) {
                fclose($socket);

                return;
            }
            usleep(100_000);
        }
        throw new \RuntimeException('The test server did not start.');
    }

    public function stop(): void
    {
        proc_terminate($this->process);
        proc_close($this->process);
    }

    public function log(): string
    {
        return (string) file_get_contents($this->logFile);
    }

    /**
     * @param array<string, string> $headers
     *
     * @return array{status: int, headers: array<string, string>, body: string, json: array<mixed>}
     */
    public function request(string $method, string $path, string $body = '', array $headers = []): array
    {
        $lines = [];
        foreach ($headers as $name => $value) {
            $lines[] = $name . ': ' . $value;
        }
        $context = stream_context_create(['http' => [
            'method' => $method, 'header' => implode("\r\n", $lines), 'content' => $body,
            'ignore_errors' => true, 'timeout' => 60,
        ]]);
        $response = (string) file_get_contents('http://127.0.0.1:' . $this->port . $path, false, $context);
        /** @var list<string> $http_response_header */
        $status = (int) (explode(' ', $http_response_header[0] ?? '')[1] ?? 0);
        $parsed = [];
        foreach (array_slice($http_response_header, 1) as $line) {
            if (str_contains($line, ':')) {
                [$name, $value] = explode(':', $line, 2);
                $parsed[strtolower(trim($name))] = trim($value);
            }
        }
        $json = json_decode($response, true);

        return ['status' => $status, 'headers' => $parsed, 'body' => $response, 'json' => is_array($json) ? $json : []];
    }

    /**
     * @param array<string, string> $headers
     *
     * @return array{status: int, headers: array<string, string>, body: string, json: array<mixed>}
     */
    public function upload(string $content, string $fileName = 'enrolments.csv', array $headers = []): array
    {
        $boundary = 'b' . bin2hex(random_bytes(8));
        $body = "--$boundary\r\nContent-Disposition: form-data; name=\"file\"; filename=\"$fileName\"\r\n"
            . "Content-Type: text/csv\r\n\r\n$content\r\n--$boundary--\r\n";

        return $this->request('POST', '/api/imports', $body, $headers + ['Content-Type' => "multipart/form-data; boundary=$boundary"]);
    }

    /**
     * Reads a JSON field by dot path, for example "error.code" or "summary.actions.create".
     *
     * @param array{json: array<mixed>} $response
     */
    public static function field(array $response, string $path): mixed
    {
        $value = $response['json'];
        foreach (explode('.', $path) as $key) {
            if (!is_array($value) || !array_key_exists($key, $value)) {
                return null;
            }
            $value = $value[$key];
        }

        return $value;
    }

    /** @param array{json: array<mixed>} $response */
    public static function text(array $response, string $path): string
    {
        $value = self::field($response, $path);

        return is_scalar($value) ? (string) $value : '';
    }
}
