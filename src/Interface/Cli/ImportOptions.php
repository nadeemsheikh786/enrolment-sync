<?php

declare(strict_types=1);

namespace EnrolmentSync\Interface\Cli;

/** Parsed and validated options of "import". Strict: an unknown or repeated option is an error. */
final readonly class ImportOptions
{
    private function __construct(
        public string $file,
        public bool $dryRun,
        public string $format,
    ) {
    }

    /** @param list<string> $args the arguments after "import" */
    public static function parse(array $args): self
    {
        $file = null;
        $dryRun = false;
        $format = null;
        for ($i = 0; $i < count($args); $i++) {
            $arg = $args[$i];
            [$name, $value] = str_contains($arg, '=') ? explode('=', $arg, 2) : [$arg, null];
            switch ($name) {
                case '--file':
                    if ($file !== null) {
                        throw new UsageError('--file is given more than 1 time.');
                    }
                    $file = $value ?? ($args[++$i] ?? throw new UsageError('--file needs a path.'));
                    break;
                case '--dry-run':
                    if ($value !== null) {
                        throw new UsageError('--dry-run takes no value.');
                    }
                    $dryRun = true;
                    break;
                case '--format':
                    if ($format !== null) {
                        throw new UsageError('--format is given more than 1 time.');
                    }
                    $format = $value ?? ($args[++$i] ?? throw new UsageError('--format needs a value: json or text.'));
                    break;
                default:
                    throw new UsageError(sprintf('Unknown option "%s".', $arg));
            }
        }
        if ($file === null || $file === '') {
            throw new UsageError('--file is required.');
        }
        $format ??= 'text';
        if (!in_array($format, ['json', 'text'], true)) {
            throw new UsageError(sprintf('--format must be json or text, not "%s".', $format));
        }

        return new self($file, $dryRun, $format);
    }
}
