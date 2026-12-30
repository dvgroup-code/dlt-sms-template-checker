<?php
/**
 * DLT SMS template checker (India) - PHP 7.4+ with mbstring, no packages needed.
 *
 * Usage:
 *   php dlt_check.php template "Your order {#var#} has shipped"
 *   php dlt_check.php match "Your order {#var#} has shipped" "Your order 1042 has shipped"
 *   php dlt_check.php parts "Your OTP is 482913"
 *   php dlt_check.php header DVCONN
 *
 * MIT License - DV Group (https://dvconnect.in)
 */

declare(strict_types=1);

const PLACEHOLDER = '{#var#}';
const MAX_INPUT = 5000;
const GSM_BASIC = "@£\$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !\"#¤%&'()*+,-./0123456789:;<=>?"
    . "¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà";
const GSM_EXT = "^{}\\[~]|€\f";

function check_len(string $text): void
{
    if (!mb_check_encoding($text, 'UTF-8')) {
        throw new InvalidArgumentException('text must be valid UTF-8');
    }
    if (mb_strlen($text, 'UTF-8') > MAX_INPUT) {
        throw new InvalidArgumentException('text is longer than ' . MAX_INPUT . ' characters');
    }
}

function check_template(string $template): array
{
    check_len($template);
    $count = substr_count($template, PLACEHOLDER);
    $warnings = [];
    if (preg_match_all('/\{\s*#?\s*var\s*#?\s*\}/iu', $template, $m)) {
        foreach ($m[0] as $found) {
            if ($found !== PLACEHOLDER) {
                $warnings[] = "'$found' is not a DLT placeholder; use " . PLACEHOLDER;
            }
        }
    }
    if ($count === 0) {
        $warnings[] = 'no ' . PLACEHOLDER . ' placeholder: the message must match the template word for word';
    }
    if ($template !== trim($template)) {
        $warnings[] = 'leading or trailing spaces: they count as part of the approved wording';
    }
    return ['placeholders' => $count, 'warnings' => $warnings];
}

function template_matches(string $template, string $message): array
{
    check_len($template);
    check_len($message);
    $parts = array_map(fn($p) => preg_quote($p, '/'), explode(PLACEHOLDER, $template));
    $pattern = '/^' . implode('(.+?)', $parts) . '$/su';
    if (preg_match($pattern, $message, $m)) {
        array_shift($m);
        return [true, $m];
    }
    return [false, []];
}

function sms_parts(string $message): array
{
    check_len($message);
    $chars = mb_str_split($message, 1, 'UTF-8');
    $basic = mb_str_split(GSM_BASIC, 1, 'UTF-8');
    $ext = mb_str_split(GSM_EXT, 1, 'UTF-8');
    $gsm = true;
    $units = 0;
    foreach ($chars as $c) {
        if (in_array($c, $ext, true)) {
            $units += 2;
        } elseif (in_array($c, $basic, true)) {
            $units += 1;
        } else {
            $gsm = false;
            break;
        }
    }
    if ($gsm) {
        [$single, $multi, $enc] = [160, 153, 'GSM-7'];
    } else {
        // UCS-2 units: characters outside the BMP take two
        $units = intdiv(strlen(mb_convert_encoding($message, 'UTF-16BE', 'UTF-8')), 2);
        [$single, $multi, $enc] = [70, 67, 'Unicode'];
    }
    $parts = $units === 0 ? 0 : ($units <= $single ? 1 : (int)ceil($units / $multi));
    return [$enc, $units, $parts];
}

function check_header(string $header): array
{
    check_len($header);
    $problems = [];
    if (strlen($header) !== 6) {
        $problems[] = 'header must be 6 characters, got ' . mb_strlen($header, 'UTF-8');
    }
    if (!preg_match('/^[A-Za-z0-9]+$/', $header)) {
        $problems[] = 'use letters or digits only';
    }
    return $problems;
}

if (PHP_SAPI === 'cli' && realpath($argv[0] ?? '') === realpath(__FILE__)) {
    $cmd = $argv[1] ?? '';
    $a = $argv[2] ?? null;
    $b = $argv[3] ?? null;
    try {
        if ($cmd === 'template' && $a !== null) {
            $r = check_template($a);
            echo 'placeholders: ', $r['placeholders'], PHP_EOL;
            foreach ($r['warnings'] as $w) {
                echo 'warning: ', $w, PHP_EOL;
            }
            exit($r['warnings'] ? 1 : 0);
        }
        if ($cmd === 'match' && $a !== null && $b !== null) {
            [$ok, $values] = template_matches($a, $b);
            echo $ok ? 'match' : 'NO MATCH - DLT will reject this message', PHP_EOL;
            foreach ($values as $i => $v) {
                echo '  var ', $i + 1, ': ', json_encode($v, JSON_UNESCAPED_UNICODE), PHP_EOL;
            }
            exit($ok ? 0 : 1);
        }
        if ($cmd === 'parts' && $a !== null) {
            [$enc, $units, $parts] = sms_parts($a);
            echo "encoding: $enc, length: $units, SMS parts: $parts", PHP_EOL;
            exit(0);
        }
        if ($cmd === 'header' && $a !== null) {
            $p = check_header($a);
            echo $p ? implode(PHP_EOL, $p) : 'ok', PHP_EOL;
            exit($p ? 1 : 0);
        }
    } catch (InvalidArgumentException $e) {
        echo 'error: ', $e->getMessage(), PHP_EOL;
        exit(2);
    }
    echo 'usage: php dlt_check.php template|match|parts|header ...', PHP_EOL;
    exit(2);
}
