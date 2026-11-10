<?php

/*
 * Replacement for sendmail while the application is under test:
 * mail() writes the message here instead of sending it.
 */

$dir = getenv('BEHAVIOR_DIFF_DIR');
$message = stream_get_contents(STDIN);

if ($dir) {
    file_put_contents($dir.'/mail-'.sprintf('%.6f', microtime(true)).'-'.mt_rand().'.eml', $message);
}

exit(0);
