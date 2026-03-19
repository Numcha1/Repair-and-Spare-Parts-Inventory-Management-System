<?php
if (!function_exists('formatAppDate')) {
    function formatAppDate($dateValue)
    {
        if (empty($dateValue) || $dateValue === '0000-00-00' || $dateValue === '0000-00-00 00:00:00') {
            return '-';
        }

        $timestamp = strtotime((string) $dateValue);
        if ($timestamp === false) {
            return '-';
        }

        return date('d/m/y', $timestamp);
    }
}

if (!function_exists('formatAppDateTime')) {
    function formatAppDateTime($dateValue)
    {
        if (empty($dateValue) || $dateValue === '0000-00-00' || $dateValue === '0000-00-00 00:00:00') {
            return '-';
        }

        $timestamp = strtotime((string) $dateValue);
        if ($timestamp === false) {
            return '-';
        }

        return date('d/m/y H:i', $timestamp);
    }
}
