<?php
$q = isset($_GET['q']) ? $_GET['q'] : '';

// An array here: a warning on PHP 7, a TypeError on PHP 8.
if (strlen($q) < 2) {
    echo 'Query too short';
    return;
}

echo 'Results for '.htmlspecialchars($q);
