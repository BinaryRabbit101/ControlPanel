<?php

namespace App\Support\ControlPanel;

/**
 * The Claude projects in config/control_panel.php `projects`: key => ['label' => …, 'dir' => …].
 * A bare string value is a label with no folder (older shape, still accepted).
 *
 * The folder mirrors the `-Dir` of the project's LaunchClaudeSession_<key> Scheduled Task on
 * Gemini. ControlPanel never sends it anywhere: a launch still passes only the key, and Windows
 * starts the session in the task's own folder. It is here so a caller that knows a folder
 * (Gerald) can be told which project that folder belongs to.
 */
class Projects
{
    /**
     * key => label, in config order.
     *
     * @return array<string, string>
     */
    public static function labels(): array
    {
        $labels = [];
        foreach (config('control_panel.projects', []) as $key => $value) {
            $labels[(string) $key] = (string) (is_array($value) ? ($value['label'] ?? $key) : $value);
        }

        return $labels;
    }

    /**
     * key => folder, only for projects that have one.
     *
     * @return array<string, string>
     */
    public static function dirs(): array
    {
        $dirs = [];
        foreach (config('control_panel.projects', []) as $key => $value) {
            $dir = is_array($value) ? trim((string) ($value['dir'] ?? '')) : '';
            if ($dir !== '') {
                $dirs[(string) $key] = $dir;
            }
        }

        return $dirs;
    }

    /**
     * The key of the project whose folder is `$dir` or its nearest parent; null when none is.
     * Case and slash style don't count; a sibling that only shares a prefix
     * ("ControlPanel-wt" next to "ControlPanel") is not inside it.
     */
    public static function keyForDir(string $dir): ?string
    {
        $wanted = self::normaliseDir($dir);
        if ($wanted === null) {
            return null;
        }

        $best = null;
        $bestLength = -1;
        foreach (self::dirs() as $key => $projectDir) {
            $root = self::normaliseDir($projectDir);
            if ($root === null) {
                continue;
            }
            if (($wanted === $root || str_starts_with($wanted, $root.'\\')) && strlen($root) > $bestLength) {
                $best = $key;
                $bestLength = strlen($root);
            }
        }

        return $best;
    }

    /**
     * An absolute Windows folder ("C:\a\b" or "c:/a/b/"), lower-cased with single backslashes and
     * no trailing one; null for anything else, including "." / ".." segments.
     */
    public static function normaliseDir(string $dir): ?string
    {
        $dir = trim($dir);
        if ($dir === '' || mb_strlen($dir) > 400 || preg_match('/[\x00-\x1f]/', $dir) === 1) {
            return null;
        }

        $dir = mb_strtolower(rtrim((string) preg_replace('#[\\\\/]+#', '\\', $dir), '\\'));
        if (preg_match('/^[a-z]:\\\\./', $dir) !== 1) {
            return null;
        }

        foreach (explode('\\', $dir) as $segment) {
            if ($segment === '.' || $segment === '..') {
                return null;
            }
        }

        return $dir;
    }
}
