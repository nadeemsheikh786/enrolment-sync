<?php

declare(strict_types=1);

namespace EnrolmentSync\Interface\Http;

final readonly class Request
{
    /**
     * @param array<string, string>                                                    $query
     * @param array<string, string>                                                    $headers lower-case names
     * @param array<string, array{tmp_name: string, size: int, error: int, name: string}> $files
     */
    public function __construct(
        public string $method,
        public string $path,
        public array $query = [],
        public array $headers = [],
        public string $body = '',
        public array $files = [],
        public int $contentLength = 0,
    ) {
    }

    public static function fromGlobals(): self
    {
        $headers = [];
        foreach ($_SERVER as $key => $value) {
            if (is_string($key) && str_starts_with($key, 'HTTP_') && is_string($value)) {
                $headers[strtolower(str_replace('_', '-', substr($key, 5)))] = $value;
            }
        }
        if (isset($_SERVER['CONTENT_TYPE']) && is_string($_SERVER['CONTENT_TYPE'])) {
            $headers['content-type'] = $_SERVER['CONTENT_TYPE'];
        }
        $query = [];
        foreach ($_GET as $key => $value) {
            if (is_string($value)) {
                $query[(string) $key] = $value;
            }
        }
        $files = [];
        foreach ($_FILES as $name => $file) {
            if (is_array($file) && is_string($file['tmp_name'] ?? null) && is_int($file['error'] ?? null)) {
                $files[(string) $name] = [
                    'tmp_name' => $file['tmp_name'],
                    'size' => is_int($file['size'] ?? null) ? $file['size'] : 0,
                    'error' => $file['error'],
                    'name' => is_string($file['name'] ?? null) ? $file['name'] : '',
                ];
            }
        }
        $uri = is_string($_SERVER['REQUEST_URI'] ?? null) ? $_SERVER['REQUEST_URI'] : '/';
        $method = is_string($_SERVER['REQUEST_METHOD'] ?? null) ? $_SERVER['REQUEST_METHOD'] : 'GET';
        $length = is_numeric($_SERVER['CONTENT_LENGTH'] ?? null) ? (int) $_SERVER['CONTENT_LENGTH'] : 0;
        // Read the body only for JSON requests; uploads arrive in $_FILES.
        $body = str_starts_with($headers['content-type'] ?? '', 'application/json') ? (string) file_get_contents('php://input', length: 65_536) : '';

        return new self(strtoupper($method), (string) parse_url($uri, PHP_URL_PATH), $query, $headers, $body, $files, $length);
    }

    public function header(string $name): string
    {
        return $this->headers[strtolower($name)] ?? '';
    }
}
