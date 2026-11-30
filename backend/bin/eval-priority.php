<?php

declare(strict_types=1);

/**
 * Scores priority suggestions against the labelled set in
 * tests/fixtures/priority-eval.json.
 *
 *   php bin/eval-priority.php            # keyword rules (offline baseline)
 *   php bin/eval-priority.php --live     # Claude, needs ANTHROPIC_API_KEY
 *
 * Exits non-zero if strict accuracy is below --min=<percent> (default 0).
 */

require __DIR__ . '/../vendor/autoload.php';

use App\Ai\PrioritySuggester;

$options = getopt('', ['live', 'min::']);
$live = isset($options['live']);
$config = App\Config::fromEnvironment(__DIR__ . '/../.env');
$suggester = new PrioritySuggester($config->get('ANTHROPIC_API_KEY'), $config->get('ANTHROPIC_MODEL', 'claude-haiku-5-5'));

if ($live && !$suggester->hasApiKey()) {
    fwrite(STDERR, "--live needs ANTHROPIC_API_KEY (environment or backend/.env)\n");
    exit(2);
}

$cases = json_decode((string) file_get_contents(__DIR__ . '/../tests/fixtures/priority-eval.json'), true, 16, JSON_THROW_ON_ERROR)['cases'];
$today = gmdate('Y-m-d');
$labels = PrioritySuggester::PRIORITIES;
$matrix = array_fill_keys($labels, array_fill_keys($labels, 0));
$strict = $lenient = 0;
$misses = [];

foreach ($cases as $case) {
    $due = $case['due_in_days'] === null ? null : gmdate('Y-m-d', strtotime("{$today} {$case['due_in_days']} days UTC"));
    $result = $live
        ? $suggester->suggest($case['title'], $case['description'], $due, $today)
        : PrioritySuggester::heuristic($case['title'], $case['description'], $due, $today) + ['source' => 'rules'];

    if ($live && $result['source'] !== 'claude') {
        fwrite(STDERR, "warning: {$case['id']} fell back to rules (see error log)\n");
    }

    $got = $result['priority'];
    $matrix[$case['expected']][$got]++;
    $acceptable = array_merge([$case['expected']], $case['accept'] ?? []);
    $strict += (int) ($got === $case['expected']);
    $lenient += (int) in_array($got, $acceptable, true);
    if ($got !== $case['expected']) {
        $misses[] = sprintf("  %-20s expected %-6s got %-6s %s  \"%s\"", $case['id'], $case['expected'], $got, in_array($got, $acceptable, true) ? '(acceptable)' : '            ', $result['reason']);
    }
    if ($live) {
        usleep(200_000); // stay well under rate limits
    }
}

$total = count($cases);
printf("Mode: %s | prompt %s | %d cases | run date %s\n\n", $live ? 'claude (' . $config->get('ANTHROPIC_MODEL', 'claude-haiku-5-5') . ')' : 'keyword rules', PrioritySuggester::PROMPT_VERSION, $total, $today);
printf("Strict accuracy:     %d/%d (%.0f%%)\n", $strict, $total, 100 * $strict / $total);
printf("Acceptable accuracy: %d/%d (%.0f%%)\n\n", $lenient, $total, 100 * $lenient / $total);

echo "Confusion matrix (rows = expected, columns = predicted)\n";
printf("%-10s%8s%8s%8s\n", '', ...$labels);
foreach ($labels as $expected) {
    printf("%-10s%8d%8d%8d\n", $expected, ...array_values($matrix[$expected]));
}
echo $misses === [] ? "\nNo misses.\n" : "\nMisses:\n" . implode("\n", $misses) . "\n";

$min = (float) ($options['min'] ?? 0);
exit(100 * $strict / $total < $min ? 1 : 0);
