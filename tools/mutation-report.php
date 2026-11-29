<?php

declare(strict_types=1);

// Compact audit index for the complete Infection JSON report. The unmodified
// report is preserved separately; neither this script nor the report changes
// which mutations run or how Infection calculates MSI.
if ($argc !== 2 || !is_readable($argv[1])) {
    fwrite(STDERR, "Usage: php tools/mutation-report.php infection-report.json\n");
    exit(2);
}

$report = json_decode(file_get_contents($argv[1]), true, 512, JSON_THROW_ON_ERROR);
if (!is_array($report) || !isset($report['stats']) || !is_array($report['stats'])) {
    throw new UnexpectedValueException('Expected an Infection JSON report.');
}

echo json_encode($report['stats'], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), PHP_EOL;

$root = dirname(__DIR__) . DIRECTORY_SEPARATOR;
foreach (['escaped', 'uncovered', 'timeouted', 'errored', 'syntaxErrors'] as $category) {
    if (!isset($report[$category]) || !is_array($report[$category])) {
        throw new UnexpectedValueException('Missing mutation result category: ' . $category);
    }
    $groups = [];
    foreach ($report[$category] as $result) {
        $mutation = $result['mutator'];
        $file = $mutation['originalFilePath'];
        if (str_starts_with($file, $root)) {
            $file = substr($file, strlen($root));
        }
        $groups[$file][] = sprintf('%d:%s', $mutation['originalStartLine'], $mutation['mutatorName']);
    }
    uksort($groups, static fn (string $a, string $b): int => count($groups[$b]) <=> count($groups[$a]) ?: strcmp($a, $b));
    printf("\n%s (%d)\n", $category, count($report[$category]));
    foreach ($groups as $file => $locations) {
        natsort($locations);
        printf("%s (%d): %s\n", $file, count($locations), implode(', ', $locations));
    }
}
