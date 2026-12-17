<?php
// mbstring extension band ho tab bhi code chale, isliye simple fallbacks
if (!function_exists('mb_strlen')) {
    function mb_strlen($s, $encoding = null) {
        $n = preg_match_all('/./us', (string)$s);
        return $n === false ? strlen((string)$s) : $n;
    }
}
if (!function_exists('mb_substr')) {
    function mb_substr($s, $start, $length = null, $encoding = null) {
        if (preg_match_all('/./us', (string)$s, $m) === false) return substr((string)$s, $start, $length);
        return implode('', array_slice($m[0], $start, $length));
    }
}
