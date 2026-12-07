<?php

declare(strict_types=1);

/**
 * Flags printf-family calls whose literal format string contains an invalid % sequence, e.g. an unescaped CSS
 * `border-radius:50%;` inside sprintf(), which throws ValueError at runtime (only on the code path that runs it).
 *
 * Also flags a doubled escape (`%%%%`): it is a valid format string but prints a literal `%%`, which is never what
 * the markup meant (v1.5.4: the Settings > Kesehatan card printed "100%% Parameter Aman").
 *
 * Usage: php scripts/lint-format-strings.php [dir ...]   (default: app)
 */

const FORMAT_FUNCTIONS = ['sprintf', 'printf', 'vsprintf', 'vprintf'];
const VALID_SPEC = '/%(?:%|(?:\d+\$)?[-+ 0]*(?:\'.)?\d*(?:\.\d+)?[bcdeEfFgGosuxX])/';

/** @param list<array{int, string, int}|string> $tokens */
function skipTrivia(array $tokens, int $i): int
{
    $n = count($tokens);
    while ($i < $n && is_array($tokens[$i]) && in_array($tokens[$i][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
        $i++;
    }
    return $i;
}

function decodeLiteral(string $literal): string
{
    $body = substr($literal, 1, -1);
    return $literal[0] === "'"
        ? str_replace(["\\\\", "\\'"], ["\\", "'"], $body)
        : stripcslashes($body);
}

$violations = 0;
$dirs = array_slice($argv, 1) ?: ['app'];

foreach ($dirs as $dir) {
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        if ($file->getExtension() !== 'php') {
            continue;
        }
        $tokens = token_get_all((string) file_get_contents($file->getPathname()));
        $count = count($tokens);
        for ($i = 0; $i < $count; $i++) {
            $tok = $tokens[$i];
            if (!is_array($tok) || $tok[0] !== T_STRING || !in_array(strtolower($tok[1]), FORMAT_FUNCTIONS, true)) {
                continue;
            }
            $j = skipTrivia($tokens, $i + 1);
            if (($tokens[$j] ?? null) !== '(') {
                continue;
            }
            $j = skipTrivia($tokens, $j + 1);
            // Named argument `format: '...'`
            if (is_array($tokens[$j] ?? null) && $tokens[$j][0] === T_STRING && ($tokens[$j + 1] ?? null) === ':') {
                $j = skipTrivia($tokens, $j + 2);
            }
            $arg = $tokens[$j] ?? null;
            if (!is_array($arg) || $arg[0] !== T_CONSTANT_ENCAPSED_STRING) {
                continue;
            }
            $decoded = decodeLiteral($arg[1]);
            if (str_contains($decoded, '%%%%')) {
                $violations++;
                $at = (int) strpos($decoded, '%%%%');
                printf("%s:%d  doubled escape %%%%%%%% prints a literal %%%% near %s\n", $file->getPathname(), $arg[2], json_encode(substr($decoded, max(0, $at - 25), 55)));
            }
            $rest = preg_replace(VALID_SPEC, '', $decoded) ?? '';
            $pos = strpos($rest, '%');
            if ($pos !== false) {
                $violations++;
                printf("%s:%d  invalid %% sequence near %s\n", $file->getPathname(), $arg[2], json_encode(substr($rest, max(0, $pos - 25), 55)));
            }
        }
    }
}

echo "invalid format strings: {$violations}\n";
exit($violations === 0 ? 0 : 1);
