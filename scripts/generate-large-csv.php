<?php

declare(strict_types=1);

/**
 * Writes a messy test file: php scripts/generate-large-csv.php <path> [rows=200000] [seed=42]
 * About 3% of rows have a problem: bad email, empty field, bad date, end before start,
 * duplicate, older duplicate, role conflict, upper-case email, DST gap time.
 */
$path = $argv[1] ?? null;
if ($path === null) {
    fwrite(STDERR, "Usage: php scripts/generate-large-csv.php <path> [rows] [seed]\n");
    exit(2);
}
$rows = (int) ($argv[2] ?? 200_000);
mt_srand((int) ($argv[3] ?? 42));

$first = ['Linh', 'Omar', 'Minh', 'Mei', 'Aroha', 'Jane', 'Wiremu', 'Sofia', 'Priya', 'John', 'RENÉ', "o'brien"];
$last = ['Nakamura', 'Doe', 'Smith', 'Kowalski', 'Tran', 'Patel', 'Garcia', 'Williams', "O'Brien", 'van der Berg'];
$courses = ['CS101', 'MATH200', 'PHY210', 'BIO150', 'ENG120', 'HIST310', 'cs102', ' ART100 '];
$roles = ['student', 'student', 'student', 'teacher', 'assistant'];

$out = fopen($path, 'wb');
if ($out === false) {
    fwrite(STDERR, "Cannot write $path\n");
    exit(2);
}
fwrite($out, "\xEF\xBB\xBFemail,first_name,last_name,course_code,role,starts_at,ends_at,status,source_updated_at,notes\r\n");

$previous = null;
for ($i = 1; $i <= $rows; $i++) {
    $day = sprintf('%02d', 1 + $i % 28);
    $row = [
        "user$i@example.com",
        $first[$i % count($first)],
        $last[$i % count($last)],
        $courses[$i % count($courses)],
        $roles[$i % count($roles)],
        "2026-03-{$day}T09:00:00",
        $i % 10 === 0 ? '' : "2026-11-{$day}T17:00:00",
        $i % 4 === 0 ? 'suspended' : 'active',
        "2026-02-{$day}T08:00:00",
        $i % 50 === 0 ? 'Note with a comma, and "quotes"' : '',
    ];
    $problem = mt_rand(1, 300);
    match (true) {
        $problem === 1 => $row[0] = "user$i@@example.com",
        $problem === 2 => $row[2] = '',
        $problem === 3 => $row[5] = '2026-02-30T09:00:00',
        $problem === 4 => $row[6] = '2026-01-01T09:00:00',
        $problem === 5 && $previous !== null => $row = $previous,
        $problem === 6 && $previous !== null => $row = array_replace($previous, [8 => '2026-01-01T08:00:00']),
        $problem === 7 && $previous !== null => $row = array_replace($previous, [4 => $previous[4] === 'teacher' ? 'student' : 'teacher']),
        $problem === 8 => $row[0] = strtoupper($row[0]),
        $problem === 9 => $row[5] = '2026-09-27T02:30:00',
        default => null,
    };
    fputcsv($out, $row, ',', '"', '', "\r\n");
    $previous = $row;
}
fclose($out);
fwrite(STDERR, sprintf("Wrote %d rows to %s (%.1f MB)\n", $rows, $path, filesize($path) / 1048576));
