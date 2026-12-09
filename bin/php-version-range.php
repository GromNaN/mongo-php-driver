#!/usr/bin/env php
<?php

/**
 * Converts the "php" requirement of composer.json into the version range used
 * by the PECL package.xml <php> element.
 *
 * Composer constraints use an inclusive lower bound and an exclusive upper
 * bound, whereas the PECL package uses inclusive bounds on both ends. The
 * upper bound is therefore converted into the highest version that the
 * constraint still allows.
 *
 * Only the constraint formats used by the driver are supported:
 *
 *   >=X.Y,<Z      PHP >= X.Y.0 and PHP < Z.0.0
 *   >=X.Y,<Z.W    PHP >= X.Y.0 and PHP < Z.W.0
 */

/**
 * Reads the "php" requirement from a composer.json file.
 */
function read_php_constraint(string $filename): string
{
    if (! is_file($filename)) {
        throw new Exception(sprintf('File not found: "%s"', $filename));
    }

    $contents = file_get_contents($filename);

    $composer = json_decode($contents, true);

    if (! is_array($composer) || ! isset($composer['require']['php'])) {
        throw new Exception(sprintf('No "php" requirement found in "%s"', $filename));
    }

    return $composer['require']['php'];
}

/**
 * Converts a Composer PHP version constraint into an inclusive version range.
 *
 * @return array{min: string, max: string}
 */
function get_php_version_range(string $constraint): array
{
    $pattern = '/^>=\s*(\d+)(?:\.(\d+))?(?:\.(\d+))?\s*[\s,]\s*<\s*(\d+)(?:\.(\d+))?(?:\.(\d+))?$/';

    if (! preg_match($pattern, trim($constraint), $matches)) {
        throw new Exception(sprintf(
            'Unsupported PHP version constraint "%s". Expected a constraint of the form ">=X.Y,<Z" or ">=X.Y,<Z.W"',
            $constraint
        ));
    }

    $min = sprintf(
        '%d.%d.%d',
        $matches[1],
        ($matches[2] ?? '') === '' ? 0 : $matches[2],
        ($matches[3] ?? '') === '' ? 0 : $matches[3]
    );

    $upperMajor = (int) $matches[4];
    $upperMinor = ($matches[5] ?? '') === '' ? 0 : (int) $matches[5];
    $upperPatch = ($matches[6] ?? '') === '' ? 0 : (int) $matches[6];

    if ($upperPatch > 0) {
        // The exact version is excluded, so the previous patch is allowed
        $max = sprintf('%d.%d.%d', $upperMajor, $upperMinor, $upperPatch - 1);
    } elseif ($upperMinor > 0) {
        // The whole minor release is excluded, so the last patch of the
        // previous minor release is allowed
        $max = sprintf('%d.%d.99', $upperMajor, $upperMinor - 1);
    } else {
        // The whole major release is excluded, so the last patch of the
        // previous major release is allowed
        $max = sprintf('%d.99.99', $upperMajor - 1);
    }

    return ['min' => $min, 'max' => $max];
}
