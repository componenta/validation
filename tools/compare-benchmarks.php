<?php

declare(strict_types=1);

/**
 * Compare two source checkouts using this checkout's dependencies.
 * Each sample is a fresh PHP process, and the ABBA order limits host drift.
 */
$baseline = realpath($argv[1] ?? '');
$candidate = realpath(dirname(__DIR__));
if ($baseline === false || $candidate === false || $baseline === $candidate
    || !is_dir($baseline . '/src') || !is_dir($candidate . '/src')) {
    throw new InvalidArgumentException('Usage: php tools/compare-benchmarks.php <baseline checkout>');
}

$results = ['baseline' => [], 'candidate' => []];
foreach (['baseline', 'candidate', 'candidate', 'baseline'] as $label) {
    $root = $label === 'baseline' ? $baseline : $candidate;
    $command = escapeshellarg(PHP_BINARY) . ' -d pcov.enabled=0 '
        . escapeshellarg(__DIR__ . '/benchmark.php') . ' ' . escapeshellarg($root);
    $lines = [];
    exec($command, $lines, $status);
    if ($status !== 0) {
        throw new RuntimeException('Benchmark process failed: ' . $label);
    }

    $sample = [];
    echo "\n", $label, ":\n", implode("\n", $lines), "\n";
    foreach ($lines as $line) {
        if (preg_match('/\A(.+?)\s+(\d+)\s+([\d.]+) ms\s+([\d.]+) KiB\z/', $line, $match) !== 1) {
            continue;
        }
        $key = trim($match[1]) . ' / ' . $match[2];
        if (isset($sample[$key])) {
            throw new RuntimeException('Duplicate workload: ' . $key);
        }
        $sample[$key] = [(float) $match[3], (float) $match[4]];
    }
    if ($sample === []) {
        throw new RuntimeException('No benchmark samples.');
    }
    $results[$label][] = $sample;
}

$keys = array_keys($results['baseline'][0]);
foreach ($results as $samples) {
    foreach ($samples as $sample) {
        if (array_keys($sample) !== $keys) {
            throw new RuntimeException('Different benchmark workloads between revisions.');
        }
    }
}

echo "\nSame-runner comparison (mean of two independent process medians; lower is faster)\n";
printf("%-35s %12s %12s %10s %12s %12s\n", 'Workload', 'Base ms', 'Head ms', 'Delta', 'Base KiB', 'Head KiB');
foreach ($keys as $key) {
    $base = ($results['baseline'][0][$key][0] + $results['baseline'][1][$key][0]) / 2;
    $head = ($results['candidate'][0][$key][0] + $results['candidate'][1][$key][0]) / 2;
    $baseMemory = max($results['baseline'][0][$key][1], $results['baseline'][1][$key][1]);
    $headMemory = max($results['candidate'][0][$key][1], $results['candidate'][1][$key][1]);
    printf("%-35s %12.3f %12.3f %+9.2f%% %12.1f %12.1f\n",
        $key, $base, $head, $base === 0.0 ? 0.0 : 100 * ($head / $base - 1), $baseMemory, $headMemory);
}
