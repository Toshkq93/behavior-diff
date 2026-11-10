<?php

/*
 * Loaded before every request of the application under test
 * (auto_prepend_file of the built-in server started by behavior-diff).
 *
 * Records PHP errors of the request, fixes the random seed and exposes the
 * user the case is sent as. Written for PHP 7.0+ and kept free of globals.
 */

call_user_func(function () {
    $dir = getenv('BEHAVIOR_DIFF_DIR');

    if (! $dir || ! isset($_SERVER['HTTP_X_BEHAVIOR_DIFF_CASE'])) {
        return;
    }

    $log = $dir.'/errors.jsonl';
    $root = isset($_SERVER['DOCUMENT_ROOT']) ? rtrim(str_replace('\\', '/', $_SERVER['DOCUMENT_ROOT']), '/').'/' : '';

    $relative = function ($text) use ($root) {
        $text = str_replace('\\', '/', (string) $text);

        return $root !== '/' ? str_replace($root, '', $text) : $text;
    };

    $write = function ($type, $message, $file, $line) use ($log, $relative) {
        file_put_contents($log, json_encode([
            'type' => $type,
            'message' => $relative($message),
            'file' => $relative($file),
            'line' => (int) $line,
        ])."\n", FILE_APPEND | LOCK_EX);
    };

    // E_STRICT (2048) is written as a number: the constant is deprecated in PHP 8.4.
    $names = [
        E_WARNING => 'warning',
        E_NOTICE => 'notice',
        E_USER_ERROR => 'user_error',
        E_USER_WARNING => 'user_warning',
        E_USER_NOTICE => 'user_notice',
        E_RECOVERABLE_ERROR => 'recoverable_error',
        E_DEPRECATED => 'deprecated',
        E_USER_DEPRECATED => 'user_deprecated',
        2048 => 'strict',
    ];

    // Returning false lets the application's own handling (or PHP's) continue.
    // If the application installs its own handler, it replaces this one.
    set_error_handler(function ($no, $message, $file = '', $line = 0) use ($write, $names) {
        $write(isset($names[$no]) ? $names[$no] : 'error_'.$no, $message, $file, $line);

        return false;
    });

    register_shutdown_function(function () use ($write) {
        $error = error_get_last();

        if ($error !== null && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
            // "Uncaught TypeError: ... Stack trace: ..." -> first line only.
            $message = strtok($error['message'], "\n");
            $write('fatal', $message, $error['file'], $error['line']);
        }
    });

    $seed = (int) getenv('BEHAVIOR_DIFF_SEED');
    mt_srand($seed);
    srand($seed);

    if (isset($_SERVER['HTTP_X_BEHAVIOR_DIFF_USER'])) {
        $_SERVER['BEHAVIOR_DIFF_USER'] = $_SERVER['HTTP_X_BEHAVIOR_DIFF_USER'];
    }
});

// The project's own prepend file: logs the case user in, stubs integrations, ...
if (getenv('BEHAVIOR_DIFF_PREPEND') && isset($_SERVER['HTTP_X_BEHAVIOR_DIFF_CASE'])) {
    $behaviorDiffUser = isset($_SERVER['BEHAVIOR_DIFF_USER']) ? $_SERVER['BEHAVIOR_DIFF_USER'] : null;
    require getenv('BEHAVIOR_DIFF_PREPEND');
    unset($behaviorDiffUser);
}
