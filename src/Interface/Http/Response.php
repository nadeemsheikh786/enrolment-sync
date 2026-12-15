<?php

declare(strict_types=1);

namespace EnrolmentSync\Interface\Http;

use Closure;

final readonly class Response
{
    /**
     * @param array<string, string>         $headers
     * @param (Closure(resource): void)|null $stream  writes a large body without holding it in memory
     */
    public function __construct(
        public int $status,
        public array $headers = [],
        public string $body = '',
        public ?Closure $stream = null,
    ) {
    }

    /** @param array<mixed> $data */
    public static function json(int $status, array $data): self
    {
        return new self($status, ['Content-Type' => 'application/json'], json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    public static function error(int $status, string $code, string $message): self
    {
        return self::json($status, ['error' => ['code' => $code, 'message' => $message]]);
    }

    /** @param array<string, string> $headers */
    public function withHeaders(array $headers): self
    {
        return new self($this->status, $headers + $this->headers, $this->body, $this->stream);
    }

    public function send(): void
    {
        http_response_code($this->status);
        foreach ($this->headers as $name => $value) {
            header($name . ': ' . $value);
        }
        if ($this->stream !== null) {
            $output = fopen('php://output', 'wb');
            if ($output !== false) {
                ($this->stream)($output);
                fclose($output);
            }

            return;
        }
        echo $this->body;
    }
}
