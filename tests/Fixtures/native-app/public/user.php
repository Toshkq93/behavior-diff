<?php
$users = [1 => 'Anna', 2 => 'Boris'];
$id = isset($_GET['id']) ? $_GET['id'] : '';

// "abc" == 0 is true on PHP 7 and false on PHP 8.
if ($id == 0) {
    echo 'Guest';
} elseif (isset($users[$id])) {
    echo 'User: '.$users[$id];
} else {
    http_response_code(404);
    echo 'Not found';
}
