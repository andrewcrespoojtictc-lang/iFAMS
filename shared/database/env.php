<?php
function fams_load_env_file(string $path): array
{
    $values = [];
    if (!is_readable($path)) {
        return $values;
    }
    foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#' || !preg_match('/^([A-Z][A-Z0-9_]*)\s*=\s*(.*)$/i', $line, $matches)) {
            continue;
        }
        $value = trim($matches[2]);
        if (strlen($value) >= 2 && (($value[0] === '"' && substr($value, -1) === '"') || ($value[0] === "'" && substr($value, -1) === "'"))) {
            $value = substr($value, 1, -1);
        } elseif (preg_match('/\s+#/', $value, $comment, PREG_OFFSET_CAPTURE)) {
            $value = rtrim(substr($value, 0, $comment[0][1]));
        }
        $values[strtoupper($matches[1])] = $value;
    }
    return $values;
}